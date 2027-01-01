<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Env;
use JsonException;
use RuntimeException;

/**
 * Processa eventos recebidos no webhook da API Asaas (Spec 27, seções 4 e 5.5).
 *
 * Somente PAYMENT_RECEIVED credita as barras (pelo netValue).
 * PAYMENT_CONFIRMED só conta nas adoções missionárias, por causa do cartão (Spec 29).
 * PAYMENT_REFUNDED e PAYMENT_PARTIALLY_REFUNDED desfazem o crédito correspondente.
 */
final class AsaasWebhookService
{
    public const EVENTO_RECEBIDO = 'PAYMENT_RECEIVED';
    public const EVENTO_CONFIRMADO = 'PAYMENT_CONFIRMED';
    public const EVENTO_ESTORNADO = 'PAYMENT_REFUNDED';
    public const EVENTO_ESTORNADO_PARCIAL = 'PAYMENT_PARTIALLY_REFUNDED';
    public const EVENTO_CONTESTADO = 'PAYMENT_CHARGEBACK_REQUESTED';

    /** @var list<DoacaoCampanhaService> */
    private array $campanhas;
    private ?AdocaoService $adocoes;
    private string $webhookToken;

    public function __construct(
        ?DoacaoCampanhaService $doacoes = null,
        ?string $webhookToken = null,
        ?DoacaoCampanhaService $cestas = null,
        ?AdocaoService $adocoes = null,
        ?DoacaoCampanhaService $missoes = null,
        ?DoacaoCampanhaService $mundiais = null
    ) {
        $padrao = $doacoes === null && $cestas === null && $adocoes === null && $missoes === null && $mundiais === null;
        $this->adocoes = $padrao ? new AdocaoService() : $adocoes;
        $this->campanhas = $padrao
            ? [
                new DoacaoCampanhaService(),
                DoacaoCampanhaService::cestasBasicas(),
                ...DoacaoCampanhaService::todasAsMissoes(),
            ]
            : array_values(array_filter([$doacoes, $cestas, $missoes, $mundiais]));
        $this->webhookToken = trim($webhookToken ?? (string) Env::get('ASAAS_WEBHOOK_TOKEN', ''));
    }

    /**
     * Valida autenticação, processa o evento e retorna o status HTTP e corpo JSON de resposta.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function processar(?string $tokenRecebido, string $corpoBruto): array
    {
        if (!$this->tokenValido($tokenRecebido)) {
            return [
                'status' => 401,
                'body' => ['erro' => 'Token de webhook inválido.'],
            ];
        }

        try {
            $payload = json_decode($corpoBruto, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [
                'status' => 400,
                'body' => ['erro' => 'Payload JSON inválido.'],
            ];
        }

        if (!is_array($payload)) {
            return [
                'status' => 400,
                'body' => ['erro' => 'Payload JSON inválido.'],
            ];
        }

        $eventoId = is_string($payload['id'] ?? null) ? trim($payload['id']) : '';
        $evento = is_string($payload['event'] ?? null) ? trim($payload['event']) : '';
        $payment = is_array($payload['payment'] ?? null) ? $payload['payment'] : null;
        $paymentId = is_string($payment['id'] ?? null) ? trim($payment['id']) : '';

        // Eventos de Checkout, assinatura e Pix Automático não trazem cobrança e não mudam as barras
        if ($eventoId !== '' && $evento !== '' && $payment === null && !str_starts_with($evento, 'PAYMENT_')) {
            return ['status' => 200, 'body' => ['ok' => true, 'aplicado' => false]];
        }

        if ($eventoId === '' || $evento === '' || $payment === null || $paymentId === '') {
            return [
                'status' => 400,
                'body' => ['erro' => 'Evento sem campos obrigatórios.'],
            ];
        }

        try {
            return $this->aplicarEvento($eventoId, $evento, $paymentId, $payment);
        } catch (RuntimeException) {
            // Spec 27, seção 5.5: se a gravação falhar, responde 500 para o Asaas reenviar
            return [
                'status' => 500,
                'body' => ['erro' => 'Falha ao persistir o evento do webhook.'],
            ];
        }
    }

    private function tokenValido(?string $tokenRecebido): bool
    {
        if ($this->webhookToken === '' || $tokenRecebido === null) {
            return false;
        }

        return hash_equals($this->webhookToken, $tokenRecebido);
    }

    /**
     * @param array<string, mixed> $payment
     * @return array{status: int, body: array<string, mixed>}
     */
    private function aplicarEvento(string $eventoId, string $evento, string $paymentId, array $payment): array
    {
        if ($evento === self::EVENTO_RECEBIDO) {
            if (!isset($payment['netValue']) || !is_numeric($payment['netValue']) || (float) $payment['netValue'] < 0) {
                return [
                    'status' => 400,
                    'body' => ['erro' => 'Campo netValue ausente ou inválido.'],
                ];
            }

            $liquidoCentavos = (int) round((float) $payment['netValue'] * 100);
            $aplicado = $this->aplicarNaCampanha(
                static fn (DoacaoCampanhaService $d): bool => $d->creditar($eventoId, $paymentId, $liquidoCentavos),
                static fn (AdocaoService $a): bool => $a->aprovar($eventoId, $payment, $liquidoCentavos)
            );

            return [
                'status' => 200,
                'body' => ['ok' => true, 'aplicado' => $aplicado],
            ];
        }

        if ($evento === self::EVENTO_ESTORNADO) {
            $aplicado = $this->aplicarNaCampanha(
                static fn (DoacaoCampanhaService $d): bool => $d->estornar($eventoId, $paymentId),
                static fn (AdocaoService $a): bool => $a->retirar($eventoId, $payment)
            );

            return [
                'status' => 200,
                'body' => ['ok' => true, 'aplicado' => $aplicado],
            ];
        }

        if ($evento === self::EVENTO_ESTORNADO_PARCIAL) {
            $estornadoCentavos = $this->extrairEstornoParcialCentavos($payment);
            if ($estornadoCentavos === null || $estornadoCentavos < 0) {
                return [
                    'status' => 400,
                    'body' => ['erro' => 'Valor de estorno parcial ausente ou inválido.'],
                ];
            }

            $aplicado = $this->aplicarNaCampanha(
                static fn (DoacaoCampanhaService $d): bool => $d->estornarParcial($eventoId, $paymentId, $estornadoCentavos),
                static fn (AdocaoService $a): bool => $a->retirarParte($eventoId, $payment, $estornadoCentavos)
            );

            return [
                'status' => 200,
                'body' => ['ok' => true, 'aplicado' => $aplicado],
            ];
        }

        // No cartão, o dinheiro só cai semanas depois da aprovação, então a adoção conta já no PAYMENT_CONFIRMED
        if ($evento === self::EVENTO_CONFIRMADO && is_numeric($payment['netValue'] ?? null) && (float) $payment['netValue'] >= 0) {
            $aplicado = $this->adocoes?->aprovar($eventoId, $payment, (int) round((float) $payment['netValue'] * 100)) ?? false;

            return ['status' => 200, 'body' => ['ok' => true, 'aplicado' => $aplicado]];
        }

        if ($evento === self::EVENTO_CONTESTADO) {
            $aplicado = $this->adocoes?->retirar($eventoId, $payment, true) ?? false;

            return ['status' => 200, 'body' => ['ok' => true, 'aplicado' => $aplicado]];
        }

        // Demais eventos: responde 200 sem alterar barras
        return [
            'status' => 200,
            'body' => ['ok' => true, 'aplicado' => false],
        ];
    }

    /**
     * Oferece o evento a cada campanha: só a dona da cobrança o aplica. Um arquivo ilegível em uma
     * campanha não impede a outra, mas, se nenhuma aplicar, o erro volta para o Asaas reenviar.
     *
     * @param callable(DoacaoCampanhaService): bool $aplicar
     * @param callable(AdocaoService): bool $aplicarNaAdocao
     */
    private function aplicarNaCampanha(callable $aplicar, callable $aplicarNaAdocao): bool
    {
        $falha = null;
        try {
            if ($this->adocoes !== null && $aplicarNaAdocao($this->adocoes)) {
                return true;
            }
        } catch (RuntimeException $e) {
            $falha = $e;
        }
        foreach ($this->campanhas as $campanha) {
            try {
                if ($aplicar($campanha)) {
                    return true;
                }
            } catch (RuntimeException $e) {
                $falha = $e;
            }
        }

        return $falha === null ? false : throw $falha;
    }

    /**
     * Extrai o total estornado acumulado em centavos de payment.refundedValue ou payment.refunds.
     *
     * @param array<string, mixed> $payment
     */
    private function extrairEstornoParcialCentavos(array $payment): ?int
    {
        if (isset($payment['refundedValue']) && is_numeric($payment['refundedValue'])) {
            return (int) round((float) $payment['refundedValue'] * 100);
        }

        if (isset($payment['refunds']) && is_array($payment['refunds']) && $payment['refunds'] !== []) {
            $total = 0;
            $encontrou = false;

            foreach ($payment['refunds'] as $estorno) {
                if (!is_array($estorno) || !isset($estorno['value']) || !is_numeric($estorno['value'])) {
                    continue;
                }

                $status = strtoupper((string) ($estorno['status'] ?? ''));
                if ($status === 'CANCELLED') {
                    continue;
                }

                $total += (int) round((float) $estorno['value'] * 100);
                $encontrou = true;
            }

            return $encontrou ? $total : null;
        }

        return null;
    }
}
