<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\AsaasWebhookService;
use App\Services\DoacaoCampanhaService;
use PHPUnit\Framework\TestCase;

/** Spec 27, seções 4, 5.5, 9 e 10 (Issue #23). */
final class AsaasWebhookServiceTest extends TestCase
{
    private const TOKEN = 'whsec_token_exclusivo_ibnp_123';

    private string $arquivo;
    private DoacaoCampanhaService $doacoes;
    private AsaasWebhookService $webhook;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/webhook_asaas_test_' . uniqid('', true) . '.json';
        $this->doacoes = new DoacaoCampanhaService($this->arquivo);
        $this->webhook = new AsaasWebhookService($this->doacoes, self::TOKEN);
    }

    protected function tearDown(): void
    {
        foreach (['', '.lock', '.tmp'] as $sufixo) {
            if (file_exists($this->arquivo . $sufixo)) {
                unlink($this->arquivo . $sufixo);
            }
        }
    }

    public function testTokenAusenteOuInvalidoResponde401ENaoGravaNada(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 5000);
        $payload = $this->eventoJson('evt_1', 'PAYMENT_RECEIVED', 'pay_a', 50.0, 48.01);

        $semToken = $this->webhook->processar(null, $payload);
        $tokenErrado = $this->webhook->processar('token_errado', $payload);

        $this->assertSame(401, $semToken['status']);
        $this->assertSame(401, $tokenErrado['status']);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($tokenErrado['body']) ?: '');
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);
    }

    public function testVariavelWebhookTokenVaziaResponde401ENaoGravaNada(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 5000);
        $webhookSemConfig = new AsaasWebhookService($this->doacoes, '');
        $payload = $this->eventoJson('evt_1', 'PAYMENT_RECEIVED', 'pay_a', 50.0, 48.01);

        $resposta = $webhookSemConfig->processar('', $payload);

        $this->assertSame(401, $resposta['status']);
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);
    }

    public function testPaymentConfirmedResponde200ENaoSobeBarras(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 5000);
        $payload = $this->eventoJson('evt_conf', 'PAYMENT_CONFIRMED', 'pay_a', 50.0, 48.01);

        $resposta = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(200, $resposta['status']);
        $this->assertFalse($resposta['body']['aplicado']);
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);
        $this->assertSame(0, $this->doacoes->progresso()['salas']['hall']['creditado']);
        $this->assertSame(0, $this->doacoes->progresso()['materiais']['tinta']['creditado']);
    }

    public function testPaymentReceivedCreditaNetValueESobeBarrasDaSalaEDoMaterial(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 5000);
        $payload = $this->eventoJson('evt_rec', 'PAYMENT_RECEIVED', 'pay_a', 50.0, 48.01);

        $resposta = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(200, $resposta['status']);
        $this->assertTrue($resposta['body']['aplicado']);

        $progresso = $this->doacoes->progresso();
        $this->assertSame(4801, $progresso['total']['creditado']);
        $this->assertSame(4801, $progresso['salas']['hall']['creditado']);
        $this->assertSame(4801, $progresso['materiais']['tinta']['creditado']);
    }

    public function testMesmoEventoEnviadoDuasVezesCreditaApenasUmaVez(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 5000);
        $payload = $this->eventoJson('evt_dup', 'PAYMENT_RECEIVED', 'pay_a', 50.0, 48.01);

        $primeira = $this->webhook->processar(self::TOKEN, $payload);
        $segunda = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(200, $primeira['status']);
        $this->assertTrue($primeira['body']['aplicado']);
        $this->assertSame(200, $segunda['status']);
        $this->assertFalse($segunda['body']['aplicado']);
        $this->assertSame(4801, $this->doacoes->progresso()['total']['creditado']);
    }

    public function testPaymentRefundedDesfazTodoOCreditoDaDoacao(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 5000);
        $this->webhook->processar(self::TOKEN, $this->eventoJson('evt_1', 'PAYMENT_RECEIVED', 'pay_a', 50.0, 48.01));
        $this->assertSame(4801, $this->doacoes->progresso()['total']['creditado']);

        $estorno = $this->webhook->processar(self::TOKEN, $this->eventoJson('evt_2', 'PAYMENT_REFUNDED', 'pay_a', 50.0, 48.01));

        $this->assertSame(200, $estorno['status']);
        $this->assertTrue($estorno['body']['aplicado']);
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);
        $this->assertSame(0, $this->doacoes->progresso()['salas']['hall']['creditado']);
        $this->assertSame(0, $this->doacoes->progresso()['materiais']['tinta']['creditado']);
    }

    public function testPaymentPartiallyRefundedComRefundedValueDesfazDoFimDaAlocacao(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 50200);
        $this->webhook->processar(self::TOKEN, $this->eventoJson('evt_1', 'PAYMENT_RECEIVED', 'pay_a', 502.0, 500.0));

        // 500,00 em tinta: 383,52 no Hall + 116,48 na Recepção. Estorno de 120,00 retira 116,48 da Recepção e 3,52 do Hall.
        $payload = json_encode([
            'id' => 'evt_estorno_parcial',
            'event' => 'PAYMENT_PARTIALLY_REFUNDED',
            'payment' => [
                'id' => 'pay_a',
                'value' => 502.0,
                'netValue' => 500.0,
                'refundedValue' => 120.0,
            ],
        ], JSON_THROW_ON_ERROR);

        $resposta = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(200, $resposta['status']);
        $this->assertTrue($resposta['body']['aplicado']);
        $this->assertSame(38000, $this->doacoes->progresso()['total']['creditado']);
        $this->assertSame(38000, $this->doacoes->progresso()['salas']['hall']['creditado']);
        $this->assertSame(0, $this->doacoes->progresso()['salas']['recepcao']['creditado']);
    }

    public function testPaymentPartiallyRefundedComListaDeRefundsSomaEstornosAtivos(): void
    {
        $this->registrarDoacaoPendente('a', 'pay_a', 50200);
        $this->webhook->processar(self::TOKEN, $this->eventoJson('evt_1', 'PAYMENT_RECEIVED', 'pay_a', 502.0, 500.0));

        $payload = json_encode([
            'id' => 'evt_estorno_lista',
            'event' => 'PAYMENT_PARTIALLY_REFUNDED',
            'payment' => [
                'id' => 'pay_a',
                'value' => 502.0,
                'netValue' => 500.0,
                'refunds' => [
                    ['value' => 100.0, 'status' => 'DONE'],
                    ['value' => 20.0, 'status' => 'PENDING'],
                    ['value' => 50.0, 'status' => 'CANCELLED'],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $resposta = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(200, $resposta['status']);
        $this->assertTrue($resposta['body']['aplicado']);
        $this->assertSame(38000, $this->doacoes->progresso()['total']['creditado']);
    }

    public function testCobrancaDeForaDaCampanhaResponde200EIgnora(): void
    {
        $payload = $this->eventoJson('evt_ext', 'PAYMENT_RECEIVED', 'pay_outra_coisa', 100.0, 98.01);

        $resposta = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(200, $resposta['status']);
        $this->assertFalse($resposta['body']['aplicado']);
        $this->assertFileDoesNotExist($this->arquivo);
    }

    public function testFalhaDePersistenciaResponde500ParaAsaasReenviar(): void
    {
        file_put_contents($this->arquivo, '{"doacoes": [');
        $payload = $this->eventoJson('evt_fail', 'PAYMENT_RECEIVED', 'pay_a', 50.0, 48.01);

        $resposta = $this->webhook->processar(self::TOKEN, $payload);

        $this->assertSame(500, $resposta['status']);
        $this->assertSame('{"doacoes": [', file_get_contents($this->arquivo));
    }

    public function testPayloadInvalidoResponde400(): void
    {
        $jsonQuebrado = $this->webhook->processar(self::TOKEN, '{invalido');
        $semCampos = $this->webhook->processar(self::TOKEN, json_encode(['event' => 'PAYMENT_RECEIVED'], JSON_THROW_ON_ERROR));

        $this->assertSame(400, $jsonQuebrado['status']);
        $this->assertSame(400, $semCampos['status']);
    }

    private function registrarDoacaoPendente(string $id, string $paymentId, int $valorCentavos): void
    {
        $this->doacoes->registrarPendente($id, 'material', 'tinta', $valorCentavos, 'cus_1', $paymentId);
    }

    private function eventoJson(
        string $eventoId,
        string $evento,
        string $paymentId,
        float $value,
        float $netValue
    ): string {
        return json_encode([
            'id' => $eventoId,
            'event' => $evento,
            'payment' => [
                'id' => $paymentId,
                'value' => $value,
                'netValue' => $netValue,
                'externalReference' => 'centro-a',
            ],
        ], JSON_THROW_ON_ERROR);
    }
}
