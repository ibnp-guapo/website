<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Controllers\AsaasWebhookController;
use App\Services\AsaasWebhookService;
use App\Services\DoacaoCampanhaService;
use PHPUnit\Framework\TestCase;

/** Spec 27, seções 5.5 e 6.1 (Issue #23). */
final class AsaasWebhookRouteTest extends TestCase
{
    private const TOKEN = 'whsec_rota_teste_456';

    private string $arquivo;
    private DoacaoCampanhaService $doacoes;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/webhook_route_test_' . uniqid('', true) . '.json';
        $this->doacoes = new DoacaoCampanhaService($this->arquivo);
    }

    protected function tearDown(): void
    {
        foreach (['', '.lock', '.tmp'] as $sufixo) {
            if (file_exists($this->arquivo . $sufixo)) {
                unlink($this->arquivo . $sufixo);
            }
        }
    }

    public function testRotaPostWebhooksAsaasEstaRegistradaEmPublicIndex(): void
    {
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/public/index.php');

        $this->assertStringContainsString("post('/webhooks/asaas'", $index);
        $this->assertStringContainsString('AsaasWebhookController', $index);
    }

    public function testControllerRecebePaymentReceivedComTokenValidoERetorna200(): void
    {
        $this->doacoes->registrarPendente('a1', 'material', 'tinta', 5000, 'cus_1', 'pay_rota_1');
        $controller = new AsaasWebhookController(new AsaasWebhookService($this->doacoes, self::TOKEN));

        $payload = json_encode([
            'id' => 'evt_rota_1',
            'event' => 'PAYMENT_RECEIVED',
            'payment' => [
                'id' => 'pay_rota_1',
                'value' => 50.0,
                'netValue' => 48.01,
            ],
        ], JSON_THROW_ON_ERROR);

        ob_start();
        $status = $controller->receber(self::TOKEN, $payload);
        $saida = (string) ob_get_clean();

        $this->assertSame(200, $status);
        $json = json_decode($saida, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($json['ok']);
        $this->assertTrue($json['aplicado']);
        $this->assertSame(4801, $this->doacoes->progresso()['total']['creditado']);
    }

    public function testControllerRejeitaTokenInvalidoCom401(): void
    {
        $controller = new AsaasWebhookController(new AsaasWebhookService($this->doacoes, self::TOKEN));

        ob_start();
        $status = $controller->receber('invalido', '{}');
        $saida = (string) ob_get_clean();

        $this->assertSame(401, $status);
        $this->assertStringNotContainsString(self::TOKEN, $saida);
    }
}
