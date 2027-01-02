<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Controllers\CentroEducacionalController;
use App\Services\AsaasClient;
use App\Services\AsaasWebhookService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Página da campanha do Centro Educacional (Spec 27, seções 6 a 10). */
final class CentroEducacionalTest extends TestCase
{
    private const PRODUCAO = 'https://api.asaas.com/v3';
    private const SANDBOX = 'https://api-sandbox.asaas.com/v3';
    private const CHAVE = 'chave-de-mentira-123';
    private const CPF = '529.982.247-25';
    private const DOACAO = [
        'destino' => 'material:tinta',
        'valor' => '50,00',
        'email' => 'doador@example.com',
        'cpf_cnpj' => self::CPF,
        'nome' => 'Maria Doadora',
        'site' => '',
    ];

    private string $arquivo;
    private DoacaoCampanhaService $doacoes;

    /** @var list<string> caminhos chamados no Asaas simulado */
    private array $chamadas = [];
    private ?string $falharEm = null;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/centro_pagina_test_' . uniqid('', true) . '.json';
        $this->doacoes = new DoacaoCampanhaService($this->arquivo);
    }

    protected function tearDown(): void
    {
        foreach (['', '.lock', '.tmp', '.limite'] as $sufixo) {
            if (file_exists($this->arquivo . $sufixo)) {
                unlink($this->arquivo . $sufixo);
            }
        }
        http_response_code(200);
    }

    public function testRotasRegistradas(): void
    {
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/public/index.php');

        $this->assertStringContainsString("get('/centro-educacional'", $index);
        $this->assertStringContainsString("post('/centro-educacional/doar'", $index);
        $this->assertStringContainsString("get('/centro-educacional/pix/([a-f0-9]+)'", $index);
    }

    public function testPaginaMostraAbasBarrasMetaEFormulario(): void
    {
        [$status, $html] = $this->abrir();
        $xpath = $this->xpath($html);

        $this->assertSame(200, $status);
        $this->assertCount(2, $xpath->query('//*[@role="tab"]'));
        $this->assertCount(9, $xpath->query('//*[@data-barra="sala"]'));
        $this->assertCount(6, $xpath->query('//*[@data-barra="material"]'));
        $this->assertCount(15, $xpath->query('//input[@name="destino"]'));
        $this->assertStringContainsString('R$ 39.596<', $html);
        $this->assertStringContainsString('A barra sobe quando o PIX entra na conta da igreja', $html);
        $this->assertStringContainsString('será usado na mesma obra', $html);
        foreach (['10', '20', '50', '100'] as $valor) {
            $this->assertCount(1, $xpath->query("//button[@data-valor='{$valor}']"));
        }
        $this->assertStringContainsString('rel="canonical" href="https://ibnpguapo.org.br/centro-educacional"', $html);
        $this->assertStringNotContainsString('Ambiente de teste', $html);
    }

    public function testCamposEBarrasTemNomeAcessivel(): void
    {
        $xpath = $this->xpath($this->abrir()[1]);

        foreach (['valor', 'email', 'cpf_cnpj', 'nome'] as $campo) {
            $this->assertCount(1, $xpath->query("//label[@for='{$campo}']"), $campo);
        }
        foreach ($xpath->query('//*[@role="progressbar"]') as $barra) {
            $this->assertNotSame('', $barra->getAttribute('aria-label'));
            $this->assertMatchesRegularExpression('/^\d+$/', $barra->getAttribute('aria-valuenow'));
        }
        foreach ($xpath->query('//input[@name="destino"]') as $opcao) {
            foreach (['aria-labelledby', 'aria-describedby'] as $atributo) {
                $this->assertCount(1, $xpath->query("//*[@id='{$opcao->getAttribute($atributo)}']"));
            }
        }
    }

    public function testSemChaveMostraEmBreveSemFormularioENaoIndexa(): void
    {
        [$status, $html] = $this->abrir('', '');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('As doações abrem em breve', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('content="noindex, follow"', $html);
        $this->assertCount(15, $this->xpath($html)->query('//*[@data-barra]'));

        [$status] = $this->doar([], '', '');
        $this->assertSame(503, $status);
        $this->assertSame([], $this->chamadas);
    }

    public function testSandboxAvisaQueETesteENaoIndexa(): void
    {
        $html = $this->abrir(self::CHAVE, self::SANDBOX)[1];

        $this->assertStringContainsString('Ambiente de teste: não faça pagamentos reais', $html);
        $this->assertStringContainsString('<form', $html);
        $this->assertStringContainsString('content="noindex, follow"', $html);
    }

    public function testMetaAtingidaTrocaOFormularioPorAgradecimento(): void
    {
        $this->doacoes->registrarPendente('abc', 'sala', 'hall', 3959617, 'cus_1', 'pay_total');
        $this->doacoes->creditar('evt_1', 'pay_total', 3959617);

        $html = $this->abrir()[1];
        $this->assertStringContainsString('Meta alcançada', $html);
        $this->assertStringNotContainsString('<form', $html);

        $this->assertStringContainsString('Meta alcançada', $this->doar()[1]);
        $this->assertSame([], $this->chamadas);
    }

    public function testArquivoIlegivelMostraIndisponivel(): void
    {
        file_put_contents($this->arquivo, '{');

        foreach ([$this->abrir(), $this->doar(), $this->pix('abc')] as [$status, $html]) {
            $this->assertSame(503, $status);
            $this->assertStringContainsString('Campanha indisponível no momento', $html);
        }
        $this->assertSame([], $this->chamadas);
    }

    public function testDoacaoGeraPixEBarraSoSobeComPaymentReceived(): void
    {
        [$status, $html] = $this->doar();
        $this->assertSame(303, $status);
        $this->assertSame('', $html);

        $id = $this->registradas()[0]['id'];
        [$status, $html] = $this->pix($id);
        $this->assertSame(200, $status);
        $this->assertStringContainsString('data:image/png;base64,aW1hZ2Vt', $html);
        $this->assertStringContainsString('codigo-pix-copia-e-cola', $html);
        $this->assertStringContainsString('Pague R$ 50,00 com PIX', $html);
        $this->assertStringContainsString('Código válido até 14/01/2028', $html);
        $this->assertStringContainsString('content="noindex, follow"', $html);

        // Abrir o PIX de novo não cria outra cobrança
        $this->pix($id);
        $this->assertCount(1, $this->registradas());
        $this->assertCount(1, array_keys($this->chamadas, 'POST /payments', true));

        $this->assertSame('0', $this->percentualDoHall());
        $this->webhook('PAYMENT_CONFIRMED');
        $this->assertStringContainsString('>R$ 0,00</strong>', $this->abrir()[1]);

        $this->webhook('PAYMENT_RECEIVED');
        $this->assertStringContainsString('>R$ 48,01</strong>', $this->abrir()[1]);
        $this->assertSame('1', $this->percentualDoHall());
        $this->assertStringContainsString('Recebemos sua doação', $this->pix($id)[1]);
    }

    public function testDadosPessoaisEChaveNaoVazam(): void
    {
        $this->doar();
        $html = $this->abrir()[1] . $this->pix($this->registradas()[0]['id'])[1];
        $gravado = (string) file_get_contents($this->arquivo);

        foreach ([self::CHAVE, self::CPF, '52998224725', 'doador@example.com', 'Maria Doadora'] as $segredo) {
            $this->assertStringNotContainsString($segredo, $html);
            $this->assertStringNotContainsString($segredo, $gravado);
        }
    }

    public function testErrosFicamNosCamposSemChamarOAsaas(): void
    {
        [$status, $html] = $this->doar([
            'destino' => 'sala:auditorio',
            'valor' => 'dez',
            'email' => 'sem-arroba',
            'cpf_cnpj' => '111.111.111-11',
            'nome' => '<b>Ana</b>',
        ]);
        $xpath = $this->xpath($html);

        $this->assertSame(422, $status);
        $this->assertSame([], $this->chamadas);
        $this->assertStringContainsString('por exemplo 50 ou 50,00', $html);
        foreach (['valor', 'email', 'cpf_cnpj'] as $campo) {
            $input = $xpath->query("//input[@id='{$campo}']")->item(0);
            $this->assertSame('true', $input->getAttribute('aria-invalid'), $campo);
            $this->assertStringContainsString("erro-{$campo}", $input->getAttribute('aria-describedby'));
            $this->assertCount(1, $xpath->query("//*[@id='erro-{$campo}']"));
        }
        $this->assertFalse($xpath->query('//*[@id="erro-destino"]')->item(0)->hasAttribute('hidden'));
        $this->assertSame('sem-arroba', $xpath->query('//input[@id="email"]')->item(0)->getAttribute('value'));
        $this->assertStringNotContainsString('111.111.111-11', $html);
        $this->assertStringNotContainsString('<b>Ana</b>', $html);
    }

    public function testErroMantemODestinoEscolhidoNaAbaCerta(): void
    {
        $xpath = $this->xpath($this->doar(['destino' => 'sala:recepcao', 'valor' => '5'])[1]);

        $this->assertSame('sala:recepcao', $xpath->query('//input[@name="destino"][@checked]')->item(0)->getAttribute('value'));
        $this->assertSame('true', $xpath->query('//*[@id="aba-sala"]')->item(0)->getAttribute('aria-selected'));
        $this->assertStringContainsString('R$ 10,00', $xpath->query('//*[@id="erro-valor"]')->item(0)->textContent);
    }

    public function testFalhaDoAsaasNaoRegistraDoacao(): void
    {
        $this->falharEm = 'POST /payments';
        [$status, $html] = $this->doar();

        $this->assertSame(503, $status);
        $this->assertStringContainsString('Não foi possível gerar a cobrança PIX', $html);
        $this->assertFileDoesNotExist($this->arquivo);
    }

    public function testFalhaSoDoQrPermiteTentarDeNovoNaMesmaCobranca(): void
    {
        $this->falharEm = 'pixQrCode';
        $this->assertSame(303, $this->doar()[0]);
        $id = $this->registradas()[0]['id'];

        $html = $this->pix($id)[1];
        $this->assertStringContainsString('O QR Code ainda não carregou', $html);
        $this->assertStringContainsString("href=\"/centro-educacional/pix/{$id}\"", $html);

        $this->falharEm = null;
        $this->assertStringContainsString('codigo-pix-copia-e-cola', $this->pix($id)[1]);
        $this->assertCount(1, $this->registradas());
    }

    public function testLimiteDePedidosResponde429SemChamarOAsaas(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->doar(['valor' => 'dez']); // erro de digitação não conta
        }
        for ($i = 1; $i < LimiteDoacoes::POR_VISITANTE; $i++) {
            $this->limite()->permitir(LimiteDoacoes::visitante($_SERVER));
        }
        $this->assertSame(303, $this->doar()[0]); // o último permitido
        $chamadas = count($this->chamadas);

        [$status, $html] = $this->doar();
        $this->assertSame(429, $status);
        $this->assertStringContainsString('Muitos pedidos de PIX em pouco tempo', $html);
        $this->assertStringContainsString('doador@example.com', $html);
        $this->assertStringNotContainsString(self::CPF, $html);
        $this->assertCount($chamadas, $this->chamadas);
        $this->assertCount(1, $this->registradas());
    }

    public function testDoacaoInexistenteResponde404(): void
    {
        $this->assertSame(404, $this->pix('abc123')[0]);
    }

    public function testCampoInvisivelBarraRobos(): void
    {
        $this->assertSame(422, $this->doar(['site' => 'http://spam.example'])[0]);
        $this->assertSame([], $this->chamadas);
    }

    public function testCadaValorSugeridoCompraOQueAPaginaDiz(): void
    {
        // quantidade anunciada => preço unitário da matriz, em centavos
        $compras = [10 => [1.5, 411], 20 => [1.5, 1128], 50 => [1, 4300], 100 => [3, 3196], 1180 => [1, 117281]];
        $this->assertSame(array_keys($compras), array_keys(CentroEducacionalController::VALORES_SUGERIDOS));

        foreach ($compras as $reais => [$quantidade, $preco]) {
            $this->assertStringStartsWith(str_replace('.', ',', (string) $quantidade), CentroEducacionalController::VALORES_SUGERIDOS[$reais]);
            $this->assertGreaterThanOrEqual($quantidade * $preco, $reais * 100 - 199);
        }
    }

    public function testDestinoSugeridoEhAPrimeiraSalaEAsFotosExistem(): void
    {
        $html = $this->abrir()[1];

        $this->assertMatchesRegularExpression('/<input[^>]*value="sala:hall"[^>]* checked\s*>/', $html);
        $this->assertSame(1, preg_match_all('/<input type="radio"[^>]* checked\s*>/', $html));
        $this->assertGreaterThan(0, preg_match_all('#/assets/images/centro/[\w.-]+#', $html, $fotos));
        foreach (array_unique($fotos[0]) as $foto) {
            $this->assertFileExists(dirname(__DIR__, 2) . '/public' . $foto);
        }
        $this->assertSame(substr_count($html, 'class="antes-depois '), substr_count($html, 'A imagem do projeto é ilustrativa.'));
    }

    public function testTextosNaoApresentamOCentroComoEmFuncionamento(): void
    {
        $textos = mb_strtolower(strip_tags($this->conteudo($this->abrir()[1]) . $this->conteudo($this->abrir('', '')[1])));

        $this->assertStringContainsString('campanha de arrecadação', $textos);
        foreach (['matrícula', 'vagas', 'turmas', 'atende', 'alunos', 'em funcionamento', 'já funciona'] as $termo) {
            $this->assertStringNotContainsString($termo, $textos);
        }
    }

    /** @return array<string, array{string, ?int}> */
    public static function valores(): array
    {
        return [
            'inteiro' => ['50', 5000],
            'com vírgula' => ['50,00', 5000],
            'uma casa' => ['50,5', 5050],
            'com ponto decimal' => ['50.25', 5025],
            'milhar' => ['1.000,00', 100000],
            'milhar sem centavos' => ['1.000', 100000],
            'com R$' => ['R$ 19,99', 1999],
            'texto' => ['dez', null],
            'negativo' => ['-50', null],
            'vazio' => ['', null],
            'ambíguo' => ['1,000.00', null],
            'enorme' => ['99999999999', null],
        ];
    }

    #[DataProvider('valores')]
    public function testConversaoDoValor(string $texto, ?int $centavos): void
    {
        $this->assertSame($centavos, CentroEducacionalController::centavos($texto));
    }

    private function controller(string $chave = self::CHAVE, string $url = self::PRODUCAO): CentroEducacionalController
    {
        $transporte = function (string $metodo, string $url): array {
            $caminho = $metodo . ' ' . (string) preg_replace('#^https://[^/]+/v3#', '', $url);
            $this->chamadas[] = $caminho;
            if ($this->falharEm !== null && str_contains($caminho, $this->falharEm)) {
                return ['status' => 500, 'body' => '{}'];
            }

            return ['status' => 200, 'body' => (string) json_encode(match (true) {
                $caminho === 'POST /customers' => ['id' => 'cus_1'],
                $caminho === 'POST /payments' => ['id' => 'pay_1', 'status' => 'PENDING'],
                default => [
                    'encodedImage' => 'aW1hZ2Vt',
                    'payload' => 'codigo-pix-copia-e-cola',
                    'expirationDate' => '2028-01-14 23:59:59',
                ],
            })];
        };

        return new CentroEducacionalController(new AsaasClient($chave, $url, $transporte), $this->doacoes, null, $this->limite());
    }

    private function limite(): LimiteDoacoes
    {
        return new LimiteDoacoes($this->arquivo . '.limite');
    }

    /** @return array{int, string} */
    private function abrir(string $chave = self::CHAVE, string $url = self::PRODUCAO): array
    {
        return $this->capturar(fn (): int => $this->controller($chave, $url)->index());
    }

    /**
     * @param array<string, string> $alteracoes
     * @return array{int, string}
     */
    private function doar(array $alteracoes = [], string $chave = self::CHAVE, string $url = self::PRODUCAO): array
    {
        return $this->capturar(fn (): int => $this->controller($chave, $url)->doar($alteracoes + self::DOACAO));
    }

    /** @return array{int, string} */
    private function pix(string $id): array
    {
        return $this->capturar(fn (): int => $this->controller()->pix($id));
    }

    /** @return array{int, string} */
    private function capturar(callable $acao): array
    {
        ob_start();
        try {
            $status = $acao();
        } finally {
            $html = (string) ob_get_clean();
        }

        return [$status, $html];
    }

    private function webhook(string $evento): void
    {
        $resposta = (new AsaasWebhookService($this->doacoes, 'token'))->processar('token', (string) json_encode([
            'id' => "evt_{$evento}",
            'event' => $evento,
            'payment' => ['id' => 'pay_1', 'value' => 50.00, 'netValue' => 48.01],
        ]));
        $this->assertSame(200, $resposta['status']);
    }

    private function percentualDoHall(): string
    {
        return $this->xpath($this->abrir()[1])
            ->query('//*[@data-barra="sala"][@aria-label="Hall"]')->item(0)->getAttribute('aria-valuenow');
    }

    /** @return list<array<string, mixed>> */
    private function registradas(): array
    {
        return json_decode((string) file_get_contents($this->arquivo), true)['doacoes'];
    }

    private function conteudo(string $html): string
    {
        return preg_match('#<main.*?</main>#s', $html, $m) === 1 ? (string) preg_replace('#<script.*?</script>#s', '', $m[0]) : '';
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($dom);
    }
}
