<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

/**
 * Registro das adoções missionárias, que são doações mensais, e contas da barra (Spec 29).
 *
 * O arquivo guarda só identificadores do Asaas, valores e datas. Nome, e-mail e CPF/CNPJ ficam no Asaas.
 */
final class AdocaoService
{
    public const CARTAO = 'cartao';
    public const PIX_AUTOMATICO = 'pix_automatico';
    public const MENSAL = 'mensal';
    public const FORMAS = [self::CARTAO, self::PIX_AUTOMATICO, self::MENSAL];

    /** Um mês e uma folga para atraso. Depois disso, sem novo pagamento, a adoção sai da barra */
    public const DIAS_ATIVA = 40;

    private ArquivoTravado $arquivo;

    /** @var array<string, mixed> */
    private array $campanha;

    /** @var callable(): DateTimeImmutable */
    private $relogio;

    /**
     * @param array<string, mixed>|null $campanha conteúdo de data/adocao-missionaria/campanha.json
     * @param (callable(): DateTimeImmutable)|null $relogio
     */
    public function __construct(?string $arquivo = null, ?array $campanha = null, ?callable $relogio = null)
    {
        $raiz = dirname(__DIR__, 2);
        $this->arquivo = new ArquivoTravado(
            $arquivo ?? $raiz . '/storage/data/adocoes_missionarias.json',
            ['adocoes' => [], 'eventos' => []]
        );
        $campanha ??= json_decode((string) @file_get_contents($raiz . '/data/adocao-missionaria/campanha.json'), true);
        if (!is_array($campanha) || !is_int($campanha['parcelaCentavos'] ?? null)) {
            throw new RuntimeException('Dados da adoção missionária ilegíveis.');
        }
        $this->campanha = $campanha;
        $this->relogio = $relogio ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    }

    /**
     * Formas de pagamento oferecidas. O Pix Automático só entra depois de liberado na conta do Asaas.
     *
     * @return list<string>
     */
    public function formas(): array
    {
        return array_values(array_filter(
            self::FORMAS,
            fn (string $forma): bool => $forma !== self::PIX_AUTOMATICO || $this->campanha['pixAutomatico'] === true
        ));
    }

    /**
     * Grava a adoção antes de pedir a cobrança ao Asaas. Sem pagamento, ela não conta na barra.
     */
    public function registrar(string $id, string $forma, int $valorCentavos, string $asaasCustomerId): void
    {
        if (!in_array($forma, $this->formas(), true) || $valorCentavos <= 0) {
            throw new InvalidArgumentException('Adoção com forma ou valor inválido.');
        }

        $this->arquivo->alterar(function (array &$dados) use ($id, $forma, $valorCentavos, $asaasCustomerId): bool {
            foreach ($dados['adocoes'] as $adocao) {
                if ($adocao['id'] === $id || $adocao['asaas_customer_id'] === $asaasCustomerId) {
                    throw new InvalidArgumentException('Adoção já registrada.');
                }
            }
            $dados['adocoes'][] = [
                'id' => $id,
                'forma' => $forma,
                'valor_centavos' => $valorCentavos,
                'asaas_customer_id' => $asaasCustomerId,
                'asaas_ref' => null,
                'asaas_subscription_id' => null,
                'criado_em' => ($this->relogio)()->format('c'),
                'pagamentos' => [],
            ];

            return true;
        });
    }

    /**
     * Guarda o identificador do Checkout, da autorização de Pix Automático ou da assinatura.
     */
    public function vincular(string $id, string $asaasRef): void
    {
        $this->arquivo->alterar(function (array &$dados) use ($id, $asaasRef): ?bool {
            foreach ($dados['adocoes'] as &$adocao) {
                if ($adocao['id'] === $id) {
                    $adocao['asaas_ref'] = $asaasRef;

                    return true;
                }
            }

            return null;
        });
    }

    /**
     * Conta um mês aprovado (PAYMENT_CONFIRMED ou PAYMENT_RECEIVED). No cartão os dois eventos chegam
     * para a mesma cobrança, com semanas de diferença: a data que vale é sempre a do primeiro.
     *
     * @param array<string, mixed> $payment
     * @return bool false se o evento é repetido, não é de uma adoção ou não muda nada
     */
    public function aprovar(string $eventoId, array $payment, int $liquidoCentavos): bool
    {
        $hoje = ($this->relogio)()->format('Y-m-d');

        return $this->processar($eventoId, $payment, static function (?array &$pagamento) use ($payment, $liquidoCentavos, $hoje): bool {
            if ($pagamento === null) {
                $data = $payment['confirmedDate'] ?? $payment['paymentDate'] ?? null;
                $valida = is_string($data) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1 && $data <= $hoje;
                $pagamento = ['liquido_centavos' => $liquidoCentavos, 'estornado_centavos' => 0, 'em' => $valida ? $data : $hoje, 'situacao' => 'aprovado'];

                return true;
            }
            // Contestação vencida pela igreja volta a contar. Estorno é definitivo
            if ($pagamento['situacao'] === 'estornado'
                || ($pagamento['situacao'] === 'aprovado' && $pagamento['liquido_centavos'] === $liquidoCentavos)) {
                return false;
            }
            $pagamento['liquido_centavos'] = $liquidoCentavos;
            $pagamento['situacao'] = 'aprovado';

            return true;
        });
    }

    /**
     * Retira um mês devolvido (PAYMENT_REFUNDED) ou contestado no cartão (PAYMENT_CHARGEBACK_REQUESTED).
     *
     * @param array<string, mixed> $payment
     */
    public function retirar(string $eventoId, array $payment, bool $contestado = false): bool
    {
        $hoje = ($this->relogio)()->format('Y-m-d');

        return $this->processar($eventoId, $payment, static function (?array &$pagamento) use ($contestado, $hoje): bool {
            $pagamento ??= ['liquido_centavos' => 0, 'estornado_centavos' => 0, 'em' => $hoje, 'situacao' => ''];
            if ($pagamento['situacao'] === 'estornado') {
                return false;
            }
            $pagamento['situacao'] = $contestado ? 'contestado' : 'estornado';

            return true;
        });
    }

    /**
     * Desconta uma devolução parcial (PAYMENT_PARTIALLY_REFUNDED).
     *
     * @param array<string, mixed> $payment
     */
    public function retirarParte(string $eventoId, array $payment, int $totalEstornadoCentavos): bool
    {
        return $this->processar($eventoId, $payment, static function (?array &$pagamento) use ($totalEstornadoCentavos): bool {
            if ($pagamento === null || $totalEstornadoCentavos <= $pagamento['estornado_centavos']) {
                return false;
            }
            $pagamento['estornado_centavos'] = $totalEstornadoCentavos;

            return true;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscar(string $id): ?array
    {
        foreach ($this->arquivo->ler()['adocoes'] as $adocao) {
            if ($adocao['id'] === $id) {
                return $adocao;
            }
        }

        return null;
    }

    /**
     * 'pendente' até o primeiro mês ser aprovado; 'aprovada' com algum mês válido; 'devolvida' se todos voltaram.
     *
     * @param array<string, mixed> $adocao
     */
    public static function situacao(array $adocao): string
    {
        return match (true) {
            $adocao['pagamentos'] === [] => 'pendente',
            in_array('aprovado', array_column($adocao['pagamentos'], 'situacao'), true) => 'aprovada',
            default => 'devolvida',
        };
    }

    /**
     * Barra do mês: soma do último pagamento de cada adoção ativa. Não expõe adoções individuais.
     *
     * @return array<string, mixed>
     */
    public function progresso(): array
    {
        $limite = ($this->relogio)()->modify('-' . self::DIAS_ATIVA . ' days')->format('Y-m-d');
        $ativas = 0;
        $mensal = 0;

        foreach ($this->arquivo->ler()['adocoes'] as $adocao) {
            $ultimo = null;
            foreach ($adocao['pagamentos'] as $pagamento) {
                $vale = $pagamento['situacao'] === 'aprovado' && $pagamento['em'] >= $limite;
                if ($vale && ($ultimo === null || $pagamento['em'] >= $ultimo['em'])) {
                    $ultimo = $pagamento;
                }
            }
            $valor = $ultimo === null ? 0 : $ultimo['liquido_centavos'] - $ultimo['estornado_centavos'];
            if ($valor > 0) {
                $ativas++;
                $mensal += $valor;
            }
        }

        $meta = intdiv($this->campanha['parcelaCentavos'] * $this->campanha['metaPercentual'], 100);

        return [
            'mensal' => $mensal,
            'meta' => $meta,
            'falta' => max(0, $meta - $mensal),
            'percentual' => min(100, intdiv($mensal * 100, $meta)),
            'ativas' => $ativas,
            'parcela' => $this->campanha['parcelaCentavos'],
            'termino' => $this->campanha['terminoPrevisto'],
            'igrejas' => $this->campanha['igrejas'],
        ];
    }

    /**
     * Aplica um evento do Asaas uma única vez, no pagamento da adoção dona da cobrança.
     *
     * @param array<string, mixed> $payment
     * @param callable $aplicar recebe o pagamento por referência (null se ainda não existe)
     */
    private function processar(string $eventoId, array $payment, callable $aplicar): bool
    {
        return $this->arquivo->alterar(function (array &$dados) use ($eventoId, $payment, $aplicar): ?bool {
            if (in_array($eventoId, $dados['eventos'], true)) {
                return null;
            }

            foreach ($dados['adocoes'] as &$adocao) {
                if (!self::pertence($adocao, $payment)) {
                    continue;
                }
                $pagamento = $adocao['pagamentos'][$payment['id']] ?? null;
                $aplicado = $aplicar($pagamento);
                if ($pagamento !== null) {
                    $adocao['pagamentos'][$payment['id']] = $pagamento;
                }
                // Reconhece os próximos meses mesmo que o Checkout tenha usado outro cadastro de cliente
                $adocao['asaas_subscription_id'] ??= is_string($payment['subscription'] ?? null) ? $payment['subscription'] : null;
                $dados['eventos'][] = $eventoId;

                return $aplicado;
            }

            return null;
        }) ?? false;
    }

    /**
     * Cada adoção tem um cliente próprio no Asaas. Os outros campos são reforço.
     *
     * @param array<string, mixed> $adocao
     * @param array<string, mixed> $payment
     */
    private static function pertence(array $adocao, array $payment): bool
    {
        $assinatura = $payment['subscription'] ?? null;

        return ($payment['customer'] ?? null) === $adocao['asaas_customer_id']
            || ($payment['externalReference'] ?? null) === self::referencia($adocao['id'])
            || ($adocao['asaas_ref'] !== null && ($payment['checkoutSession'] ?? null) === $adocao['asaas_ref'])
            || ($assinatura !== null && in_array($assinatura, [$adocao['asaas_ref'], $adocao['asaas_subscription_id']], true));
    }

    public static function referencia(string $id): string
    {
        return 'adocao-' . $id;
    }
}
