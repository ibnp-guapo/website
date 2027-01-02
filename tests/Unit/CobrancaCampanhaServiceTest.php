<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\AsaasClient;
use App\Services\CobrancaCampanhaService;
use App\Services\DoacaoCampanhaService;
use App\Services\RateioCampanha;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Spec 27, seções 5, 6, 7, 9 e 10 (Issue #22). */
final class CobrancaCampanhaServiceTest extends TestCase
{
    private const CPF_VALIDO = '529.982.247-25';
    private const CNPJ_VALIDO = '02.930.019/0001-62';

    private string $arquivo;
    private DoacaoCampanhaService $doacoes;
    private RateioCampanha $rateio;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/cobranca_centro_test_' . uniqid('', true) . '.json';
        $this->rateio = RateioCampanha::carregar();
        $this->doacoes = new DoacaoCampanhaService($this->arquivo, $this->rateio);
    }

    protected function tearDown(): void
    {
        foreach (['', '.lock', '.tmp'] as $sufixo) {
            if (file_exists($this->arquivo . $sufixo)) {
                unlink($this->arquivo . $sufixo);
            }
        }
    }

    public function testCriaDoacaoPixCompletaRetornaQrCodeENaoMudaBarrasNemGravaDadosPessoais(): void
    {
        $chamadas = [];
        $asaas = new AsaasClient(
            apiKey: 'chave_secreta_abc',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: function (string $metodo, string $url, array $headers, ?string $corpo) use (&$chamadas): array {
                $chamadas[] = ['metodo' => $metodo, 'url' => $url, 'corpo' => $corpo ? json_decode($corpo, true) : null];

                if (str_ends_with($url, '/customers')) {
                    return ['status' => 200, 'body' => json_encode(['id' => 'cus_100'], JSON_THROW_ON_ERROR)];
                }
                if (str_ends_with($url, '/payments')) {
                    return ['status' => 200, 'body' => json_encode([
                        'id' => 'pay_200',
                        'status' => 'PENDING',
                        'value' => 50.0,
                        'dueDate' => '2027-01-15',
                    ], JSON_THROW_ON_ERROR)];
                }
                if (str_ends_with($url, '/payments/pay_200/pixQrCode')) {
                    return ['status' => 200, 'body' => json_encode([
                        'encodedImage' => 'BASE64_QR_IMAGEM',
                        'payload' => '000201010212COPIA_E_COLA',
                        'expirationDate' => '2027-01-15 23:59:59',
                    ], JSON_THROW_ON_ERROR)];
                }

                return ['status' => 404, 'body' => '{}'];
            }
        );

        $service = new CobrancaCampanhaService(
            $asaas,
            $this->doacoes,
            $this->rateio,
            static fn (): string => 'a1b2c3d4',
            static fn (): DateTimeImmutable => new DateTimeImmutable('2027-01-14T10:00:00-03:00')
        );

        $resultado = $service->criarDoacaoPix(
            tipoDestino: RateioCampanha::DESTINO_MATERIAL,
            idDestino: 'tinta',
            valorCentavos: 5000,
            email: 'doador@example.com',
            cpfCnpj: self::CPF_VALIDO,
            nome: ''
        );

        $this->assertTrue($resultado['sucesso']);
        $this->assertSame([], $resultado['erros']);
        $this->assertFalse($resultado['qr_indisponivel']);
        $this->assertSame('BASE64_QR_IMAGEM', $resultado['qr_code']['encodedImage']);
        $this->assertSame('000201010212COPIA_E_COLA', $resultado['qr_code']['payload']);
        $this->assertSame('2027-01-15 23:59:59', $resultado['qr_code']['expirationDate']);

        $this->assertSame('a1b2c3d4', $resultado['doacao']['id']);
        $this->assertSame('pendente', $resultado['doacao']['estado']);
        $this->assertSame('cus_100', $resultado['doacao']['asaas_customer_id']);
        $this->assertSame('pay_200', $resultado['doacao']['asaas_payment_id']);

        // Confere chamadas feitas ao Asaas
        $this->assertCount(3, $chamadas);
        $this->assertSame('Doador do Centro Educacional', $chamadas[0]['corpo']['name']);
        $this->assertSame('52998224725', $chamadas[0]['corpo']['cpfCnpj']);
        $this->assertSame('PIX', $chamadas[1]['corpo']['billingType']);
        $this->assertSame('centro-a1b2c3d4', $chamadas[1]['corpo']['externalReference']);
        $this->assertStringContainsString('Tinta', $chamadas[1]['corpo']['description']);

        // Barras não sobem antes de PAYMENT_RECEIVED
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);

        // LGPD: arquivo persistido não contém e-mail, CPF/CNPJ, nome nem chave da API
        $conteudoArquivo = (string) file_get_contents($this->arquivo);
        $this->assertStringNotContainsString('doador@example.com', $conteudoArquivo);
        $this->assertStringNotContainsString('52998224725', $conteudoArquivo);
        $this->assertStringNotContainsString(self::CPF_VALIDO, $conteudoArquivo);
        $this->assertStringNotContainsString('Doador do Centro Educacional', $conteudoArquivo);
        $this->assertStringNotContainsString('chave_secreta_abc', $conteudoArquivo);
    }

    public function testDoacaoParaSalaComCnpjEnviaDescricaoDaSala(): void
    {
        $descricaoEnviada = null;
        $cpfCnpjEnviado = null;
        $asaas = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: function (string $metodo, string $url, array $headers, ?string $corpo) use (&$descricaoEnviada, &$cpfCnpjEnviado): array {
                $dados = $corpo ? json_decode($corpo, true) : null;
                if (str_ends_with($url, '/customers')) {
                    $cpfCnpjEnviado = $dados['cpfCnpj'];

                    return ['status' => 200, 'body' => json_encode(['id' => 'cus_cnpj'], JSON_THROW_ON_ERROR)];
                }
                if (str_ends_with($url, '/payments')) {
                    $descricaoEnviada = $dados['description'];

                    return ['status' => 200, 'body' => json_encode([
                        'id' => 'pay_sala',
                        'status' => 'PENDING',
                        'value' => 100.0,
                        'dueDate' => '2027-01-15',
                    ], JSON_THROW_ON_ERROR)];
                }

                return ['status' => 200, 'body' => json_encode([
                    'encodedImage' => 'QR_SALA',
                    'payload' => 'PAYLOAD_SALA',
                    'expirationDate' => '2027-01-15 23:59:59',
                ], JSON_THROW_ON_ERROR)];
            }
        );

        $service = new CobrancaCampanhaService($asaas, $this->doacoes, $this->rateio);
        $resultado = $service->criarDoacaoPix(
            RateioCampanha::DESTINO_SALA,
            'sala-maior-1',
            10000,
            'empresa@example.com',
            self::CNPJ_VALIDO,
            'Empresa Parceira'
        );

        $this->assertTrue($resultado['sucesso']);
        $this->assertSame('02930019000162', $cpfCnpjEnviado);
        $this->assertStringContainsString('Sala maior 1', (string) $descricaoEnviada);
    }

    public function testFalhaNaApiAsaasNaoRegistraDoacaoENaoSobeBarras(): void
    {
        $asaas = new AsaasClient(
            apiKey: 'chave_secreta_nao_vazar',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: static function (string $metodo, string $url): array {
                if (str_ends_with($url, '/customers')) {
                    return ['status' => 200, 'body' => json_encode(['id' => 'cus_1'], JSON_THROW_ON_ERROR)];
                }

                return ['status' => 503, 'body' => '{"errors":[{"description":"Serviço indisponível"}]}'];
            }
        );

        $service = new CobrancaCampanhaService($asaas, $this->doacoes, $this->rateio);
        $resultado = $service->criarDoacaoPix(
            RateioCampanha::DESTINO_MATERIAL,
            'tinta',
            5000,
            'doador@example.com',
            self::CPF_VALIDO,
            'João'
        );

        $this->assertFalse($resultado['sucesso']);
        $this->assertArrayHasKey('geral', $resultado['erros']);
        $this->assertStringNotContainsString('chave_secreta_nao_vazar', $resultado['erros']['geral']);
        $this->assertFileDoesNotExist($this->arquivo);
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);
    }

    public function testQrIndisponivelMantemDoacaoPendenteEPermiteReconsultarSemNovaCobranca(): void
    {
        $tentativasQr = 0;
        $cobrancasCriadas = 0;
        $asaas = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: function (string $metodo, string $url) use (&$tentativasQr, &$cobrancasCriadas): array {
                if (str_ends_with($url, '/customers')) {
                    return ['status' => 200, 'body' => json_encode(['id' => 'cus_1'], JSON_THROW_ON_ERROR)];
                }
                if (str_ends_with($url, '/payments')) {
                    $cobrancasCriadas++;

                    return ['status' => 200, 'body' => json_encode([
                        'id' => 'pay_retry',
                        'status' => 'PENDING',
                        'value' => 50.0,
                        'dueDate' => '2027-01-15',
                    ], JSON_THROW_ON_ERROR)];
                }
                if (str_ends_with($url, '/payments/pay_retry/pixQrCode')) {
                    $tentativasQr++;
                    if ($tentativasQr === 1) {
                        return ['status' => 503, 'body' => '{}'];
                    }

                    return ['status' => 200, 'body' => json_encode([
                        'encodedImage' => 'QR_OK_NA_SEGUNDA',
                        'payload' => 'COPIA_OK',
                        'expirationDate' => '2027-01-15 23:59:59',
                    ], JSON_THROW_ON_ERROR)];
                }

                return ['status' => 404, 'body' => '{}'];
            }
        );

        $service = new CobrancaCampanhaService($asaas, $this->doacoes, $this->rateio);
        $primeira = $service->criarDoacaoPix(
            RateioCampanha::DESTINO_MATERIAL,
            'tinta',
            5000,
            'doador@example.com',
            self::CPF_VALIDO
        );

        $this->assertTrue($primeira['sucesso']);
        $this->assertTrue($primeira['qr_indisponivel']);
        $this->assertNull($primeira['qr_code']);
        $this->assertSame('pay_retry', $primeira['doacao']['asaas_payment_id']);
        $this->assertSame(0, $this->doacoes->progresso()['total']['creditado']);

        // Segunda tentativa busca apenas o QR Code da cobrança já criada
        $segunda = $service->obterQrCode('pay_retry');

        $this->assertTrue($segunda['sucesso']);
        $this->assertSame('QR_OK_NA_SEGUNDA', $segunda['qr_code']['encodedImage']);
        $this->assertSame(1, $cobrancasCriadas);
        $this->assertSame(2, $tentativasQr);
    }

    public function testObterQrCodeRecusaCobrancaDesconhecidaSemChamarApi(): void
    {
        $chamado = false;
        $asaas = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: static function () use (&$chamado): array {
                $chamado = true;

                return ['status' => 200, 'body' => '{}'];
            }
        );

        $service = new CobrancaCampanhaService($asaas, $this->doacoes, $this->rateio);
        $resultado = $service->obterQrCode('pay_inexistente');

        $this->assertFalse($resultado['sucesso']);
        $this->assertFalse($chamado);
    }

    public function testValidacoesRecusamDadosInvalidosSemChamarApi(): void
    {
        $chamado = false;
        $asaas = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: static function () use (&$chamado): array {
                $chamado = true;

                return ['status' => 200, 'body' => '{}'];
            }
        );

        $service = new CobrancaCampanhaService($asaas, $this->doacoes, $this->rateio);

        $resultado = $service->criarDoacaoPix(
            RateioCampanha::DESTINO_MATERIAL,
            'inexistente',
            999, // abaixo do mínimo de R$ 10,00
            'email-invalido',
            '111.111.111-11'
        );

        $this->assertFalse($resultado['sucesso']);
        $this->assertArrayHasKey('destino', $resultado['erros']);
        $this->assertArrayHasKey('valor', $resultado['erros']);
        $this->assertArrayHasKey('email', $resultado['erros']);
        $this->assertArrayHasKey('cpf_cnpj', $resultado['erros']);
        $this->assertFalse($chamado);
    }

    public function testMetaAtingidaRecusaNovaCobrancaSemChamarApi(): void
    {
        $this->doacoes->registrarPendente('cheia', 'material', 'porcelanato', 3959617, 'cus_1', 'pay_cheia');
        $this->doacoes->creditar('evt_cheia', 'pay_cheia', 3959617);

        $chamado = false;
        $asaas = new AsaasClient(
            apiKey: 'chave_teste',
            apiUrl: 'https://api-sandbox.asaas.com/v3',
            transporte: static function () use (&$chamado): array {
                $chamado = true;

                return ['status' => 200, 'body' => '{}'];
            }
        );

        $service = new CobrancaCampanhaService($asaas, $this->doacoes, $this->rateio);
        $resultado = $service->criarDoacaoPix(
            RateioCampanha::DESTINO_MATERIAL,
            'tinta',
            5000,
            'doador@example.com',
            self::CPF_VALIDO
        );

        $this->assertFalse($resultado['sucesso']);
        $this->assertArrayHasKey('geral', $resultado['erros']);
        $this->assertFalse($chamado);
    }

    public function testEnvExampleDocumentaTresVariaveisAsaasSemSegredos(): void
    {
        $caminho = dirname(__DIR__, 2) . '/.env.example';
        $this->assertFileExists($caminho);

        $linhas = file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertIsArray($linhas);

        $chaves = [];
        foreach ($linhas as $linha) {
            $linha = trim($linha);
            if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $linha, 2);
            $chaves[trim($k)] = trim($v);
        }

        foreach (['ASAAS_API_KEY', 'ASAAS_API_URL', 'ASAAS_WEBHOOK_TOKEN'] as $var) {
            $this->assertArrayHasKey($var, $chaves, "Falta documentar {$var} em .env.example.");
            $this->assertSame('', $chaves[$var], "{$var} em .env.example não pode ter valor secreto.");
        }
    }
}
