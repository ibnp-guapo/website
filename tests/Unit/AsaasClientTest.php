<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exceptions\AsaasApiException;
use App\Services\AsaasClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Spec 27, seção 5 e Issue #22. */
final class AsaasClientTest extends TestCase
{
    public function testCriaCustomerComNomeInformadoEDigitosDoCpfCnpj(): void
    {
        $requisicoes = [];
        $client = new AsaasClient(
            apiKey: 'chave_secreta_teste_123',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: function (string $metodo, string $url, array $headers, ?string $corpo) use (&$requisicoes): array {
                $requisicoes[] = compact('metodo', 'url', 'headers', 'corpo');

                return [
                    'status' => 200,
                    'body' => json_encode(['id' => 'cus_000005219613'], JSON_THROW_ON_ERROR),
                ];
            }
        );

        $customerId = $client->criarCustomer('maria@example.com', '529.982.247-25', 'Maria Silva');

        $this->assertSame('cus_000005219613', $customerId);
        $this->assertCount(1, $requisicoes);
        $req = $requisicoes[0];
        $this->assertSame('POST', $req['metodo']);
        $this->assertSame('https://api-sandbox.asaas.com/v3/customers', $req['url']);
        $this->assertContains('access_token: chave_secreta_teste_123', $req['headers']);
        $this->assertContains('Content-Type: application/json', $req['headers']);
        $this->assertContains('Accept: application/json', $req['headers']);
        $this->assertNotEmpty(array_filter(
            $req['headers'],
            static fn (string $h): bool => str_starts_with($h, 'User-Agent: ')
        ));

        $payload = json_decode((string) $req['corpo'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([
            'name' => 'Maria Silva',
            'cpfCnpj' => '52998224725',
            'email' => 'maria@example.com',
        ], $payload);
    }

    public function testCriaCustomerComNomeVazioEnviaNomePadrao(): void
    {
        $corpoEnviado = null;
        $client = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3/',
            transporte: function (string $metodo, string $url, array $headers, ?string $corpo) use (&$corpoEnviado): array {
                $corpoEnviado = $corpo;
                $this->assertSame('https://api-sandbox.asaas.com/v3/customers', $url);

                return [
                    'status' => 200,
                    'body' => json_encode(['id' => 'cus_padrao'], JSON_THROW_ON_ERROR),
                ];
            }
        );

        $customerId = $client->criarCustomer('doador@example.com', '52998224725', '   ');

        $this->assertSame('cus_padrao', $customerId);
        $payload = json_decode((string) $corpoEnviado, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Doador do Centro Educacional', $payload['name']);
    }

    public function testCriaCobrancaPixComVencimentoNoDiaSeguinteEmSaoPaulo(): void
    {
        $requisicao = null;
        $client = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: function (string $metodo, string $url, array $headers, ?string $corpo) use (&$requisicao): array {
                $requisicao = compact('metodo', 'url', 'headers', 'corpo');

                return [
                    'status' => 200,
                    'body' => json_encode([
                        'id' => 'pay_000001234567',
                        'status' => 'PENDING',
                        'value' => 50.0,
                        'dueDate' => '2027-01-15',
                    ], JSON_THROW_ON_ERROR),
                ];
            }
        );

        // 2027-01-15 01:30 UTC corresponde a 2027-01-14 22:30 em America/Sao_Paulo -> vencimento: 2027-01-15
        $agoraUtc = new DateTimeImmutable('2027-01-15T01:30:00+00:00');

        $cobranca = $client->criarCobrancaPix(
            customerId: 'cus_000005219613',
            valorCentavos: 5000,
            descricao: 'Doação para o Centro Educacional: Tinta',
            referenciaExterna: 'centro-a1b2c3d4',
            agora: $agoraUtc
        );

        $this->assertSame('pay_000001234567', $cobranca['id']);
        $this->assertSame('PENDING', $cobranca['status']);
        $this->assertSame(50.0, $cobranca['value']);
        $this->assertSame('2027-01-15', $cobranca['dueDate']);

        $this->assertSame('POST', $requisicao['metodo']);
        $this->assertSame('https://api-sandbox.asaas.com/v3/payments', $requisicao['url']);

        $payload = json_decode((string) $requisicao['corpo'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([
            'customer' => 'cus_000005219613',
            'billingType' => 'PIX',
            'value' => 50,
            'dueDate' => '2027-01-15',
            'description' => 'Doação para o Centro Educacional: Tinta',
            'externalReference' => 'centro-a1b2c3d4',
        ], $payload);
    }

    public function testObtemQrCodePix(): void
    {
        $requisicao = null;
        $client = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: function (string $metodo, string $url, array $headers, ?string $corpo) use (&$requisicao): array {
                $requisicao = compact('metodo', 'url', 'headers', 'corpo');

                return [
                    'status' => 200,
                    'body' => json_encode([
                        'encodedImage' => 'iVBORw0KGgoAAAANSUhEUg==',
                        'payload' => '00020101021226830014br.gov.bcb.pix...',
                        'expirationDate' => '2027-01-15 23:59:59',
                    ], JSON_THROW_ON_ERROR),
                ];
            }
        );

        $qr = $client->obterQrCodePix('pay_000001234567');

        $this->assertSame('GET', $requisicao['metodo']);
        $this->assertSame('https://api-sandbox.asaas.com/v3/payments/pay_000001234567/pixQrCode', $requisicao['url']);
        $this->assertNull($requisicao['corpo']);
        $this->assertSame('iVBORw0KGgoAAAANSUhEUg==', $qr['encodedImage']);
        $this->assertSame('00020101021226830014br.gov.bcb.pix...', $qr['payload']);
        $this->assertSame('2027-01-15 23:59:59', $qr['expirationDate']);
    }

    public function testFalhaHttpLancaExcecaoSemVazarChaveOuDadosPessoais(): void
    {
        $chaveSecreta = 'aact_segredo_super_confidencial_999';
        $client = new AsaasClient(
            apiKey: $chaveSecreta,
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: static fn (): array => [
                'status' => 401,
                'body' => json_encode([
                    'errors' => [['description' => "Chave inválida: {$chaveSecreta}"]],
                ], JSON_THROW_ON_ERROR),
            ]
        );

        try {
            $client->criarCustomer('sigiloso@example.com', '52998224725', 'Fulano Secreto');
            $this->fail('Deveria lançar AsaasApiException.');
        } catch (AsaasApiException $e) {
            $this->assertSame(401, $e->getHttpStatus());
            $this->assertStringNotContainsString($chaveSecreta, $e->getMessage());
            $this->assertStringNotContainsString('sigiloso@example.com', $e->getMessage());
            $this->assertStringNotContainsString('52998224725', $e->getMessage());
            $this->assertStringNotContainsString('Fulano Secreto', $e->getMessage());
        }
    }

    public function testRespostaIncompletaOuInvalidaLancaAsaasApiException(): void
    {
        $client = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: static fn (): array => ['status' => 200, 'body' => 'not-json']
        );

        $this->expectException(AsaasApiException::class);
        $client->obterQrCodePix('pay_1');
    }

    public function testCredenciaisAusentesLancamAsaasApiExceptionSemChamarTransporte(): void
    {
        $chamado = false;
        $client = new AsaasClient(
            apiKey: '',
            apiUrl: '',
            transporte: static function () use (&$chamado): array {
                $chamado = true;

                return ['status' => 200, 'body' => '{}'];
            }
        );

        try {
            $client->obterQrCodePix('pay_1');
            $this->fail('Deveria lançar AsaasApiException quando as credenciais estão ausentes.');
        } catch (AsaasApiException $e) {
            $this->assertFalse($chamado);
        }
    }
}
