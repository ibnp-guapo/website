<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Controllers\CestasBasicasController;
use App\Controllers\PageController;
use App\Services\AsaasClient;
use App\Services\AsaasWebhookService;
use App\Services\BladeViewRenderer;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use App\Services\RateioCestas;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/** Página, webhook e divulgação da campanha de cestas básicas (Spec 28). */
final class CestasBasicasTest extends TestCase
{
    private const PRODUCAO = 'https://api.asaas.com/v3';
    private const CHAVE = 'chave-de-mentira-123';
    private const CPF = '529.982.247-25';
    private const DOACAO = [
        'valor' => '67',
        'email' => 'doador@example.com',
        'cpf_cnpj' => self::CPF,
        'nome' => '',
        'site' => '',
    ];

    private string $base;
    private DoacaoCampanhaService $cestas;
    private DoacaoCampanhaService $centro;

    /** @var list<array{string, array<string, mixed>}> chamadas ao Asaas simulado */
    private array $chamadas = [];

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/cestas_test_' . uniqid('', true);
        $this->cestas = new DoacaoCampanhaService($this->base . '.cestas', RateioCestas::carregar());
        $this->centro = new DoacaoCampanhaService($this->base . '.centro');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->base . '*') ?: []);
        http_response_code(200);
    }

    public function testRotasESitemap(): void
    {
        $raiz = dirname(__DIR__, 2);
        $index = (string) file_get_contents($raiz . '/public/index.php');
        $sitemap = (string) file_get_contents($raiz . '/public/sitemap.xml');

        $this->assertStringContainsString("get('/cestas-basicas'", $index);
        $this->assertStringContainsString("post('/cestas-basicas/doar'", $index);
        $this->assertStringContainsString("get('/cestas-basicas/pix/([a-f0-9]+)'", $index);
        $this->assertNotFalse(simplexml_load_string($sitemap));
        $this->assertStringContainsString('<loc>https://ibnpguapo.org.br/cestas-basicas</loc>', $sitemap);
        $this->assertFileExists($raiz . '/public/assets/images/og-cestas-basicas.jpg');
    }

    public function testPaginaMostraCestasBarraEFormularioSemDestino(): void
    {
        [$status, $html] = $this->abrir();
        $xpath = $this->xpath($html);

        $this->assertSame(200, $status);
        $this->assertCount(10, $xpath->query('//*[@data-cesta="0"]'));
        $this->assertCount(1, $xpath->query('//*[@role="progressbar"][@aria-label][@aria-valuenow="0"]'));
        $this->assertStringContainsString('Faltam 10 cestas', $html);
        $this->assertStringContainsString('R$ 650,00', $html);
        $this->assertStringContainsString('cadastrada no CRAS de Guapó', $html);
        $this->assertCount(0, $xpath->query('//*[@name="destino"]'));
        $this->assertSame('67', $xpath->query('//input[@id="valor"]')->item(0)->getAttribute('value'));
        foreach (['10', '20', '67', '134'] as $valor) {
            $this->assertCount(1, $xpath->query("//button[@data-valor='{$valor}']"));
        }
        foreach (['valor', 'email', 'cpf_cnpj', 'nome'] as $campo) {
            $this->assertCount(1, $xpath->query("//label[@for='{$campo}']"), $campo);
        }
        $this->assertStringContainsString('rel="canonical" href="https://ibnpguapo.org.br/cestas-basicas"', $html);
        $this->assertStringNotContainsString('Entregas já feitas', $html);
        $this->assertStringNotContainsString('desde o começo da campanha', $html);
    }

    public function testVideoDaEntregaSoCarregaNoClique(): void
    {
        $html = $this->abrir()[1];

        $this->assertStringContainsString('data-youtube="r2M6IOjUKc0"', $html);
        $this->assertStringContainsString('aria-label="Assistir ao vídeo: Natal Sem Fome', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    public function testSemChaveETesteNaoIndexam(): void
    {
        $semChave = $this->abrir('', '')[1];
        $this->assertStringContainsString('As doações abrem em breve', $semChave);
        $this->assertStringNotContainsString('<form', $semChave);
        $this->assertStringContainsString('content="noindex, follow"', $semChave);

        $teste = $this->abrir(self::CHAVE, 'https://api-sandbox.asaas.com/v3')[1];
        $this->assertStringContainsString('Ambiente de teste', $teste);
        $this->assertStringContainsString('content="noindex, follow"', $teste);
    }

    public function testArquivoIlegivelMostraIndisponivelSemCobrar(): void
    {
        file_put_contents($this->base . '.cestas', '{');

        foreach ([$this->abrir(), $this->doar()] as [$status, $html]) {
            $this->assertSame(503, $status);
            $this->assertStringContainsString('Campanha indisponível no momento', $html);
        }
        $this->assertSame([], $this->chamadas);
    }

    public function testDoacaoDe67CompletaUmaCesta(): void
    {
        $this->assertSame(303, $this->doar()[0]);
        $doacao = $this->registradas()[0];

        [$cliente, $cobranca] = array_column($this->chamadas, 1);
        $this->assertSame('Doador das Cestas Básicas', $cliente['name']);
        $this->assertSame('Doação para a campanha: Cestas básicas', $cobranca['description']);
        $this->assertSame('cestas-' . $doacao['id'], $cobranca['externalReference']);
        $this->assertEquals(67, $cobranca['value']);

        $pix = $this->pix($doacao['id'])[1];
        $this->assertStringContainsString('Pague R$ 67,00 com PIX', $pix);
        $this->assertStringContainsString("href=\"/cestas-basicas/pix/{$doacao['id']}\"", $pix);
        $this->assertStringNotContainsString('/centro-educacional/pix', $pix);

        $this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_1', 65.01);
        $html = $this->abrir()[1];
        $this->assertCount(1, $this->xpath($html)->query('//*[@data-cesta="100"]'));
        $this->assertStringContainsString('Faltam 9 cestas', $html);
        $this->assertStringContainsString('R$ 65,01', $html);
        $this->assertStringContainsString('cesta completada desde', $html);

        $obrigado = $this->pix($doacao['id'])[1];
        $this->assertStringContainsString('Recebemos sua doação', $obrigado);
        $this->assertStringContainsString(rawurlencode('https://ibnpguapo.org.br/cestas-basicas'), $obrigado);
    }

    public function testCampanhaRecomecaSozinhaEContinuaRecebendo(): void
    {
        $this->creditar($this->cestas, 'cesta', 'cesta', 'pay_x', 66000);

        $html = $this->abrir()[1];
        $this->assertStringContainsString('Faltam 10 cestas', $html);
        $this->assertStringContainsString('R$ 10,00</strong>', $html);
        $this->assertStringContainsString('cestas completadas desde', $html);
        $this->assertStringContainsString('<form', $html);
        $this->assertSame(303, $this->doar()[0]);
    }

    public function testEstornoDescontaDaRodadaAtual(): void
    {
        $this->creditar($this->cestas, 'cesta', 'cesta', 'pay_a', 6501);
        $this->creditar($this->cestas, 'cesta', 'cesta', 'pay_b', 1000);

        $this->webhook('evt_e', 'PAYMENT_REFUNDED', 'pay_a', 65.01);
        $this->assertSame(1000, $this->cestas->progresso()['total']['creditado']);
    }

    public function testWebhookSobeSoABarraDaCampanhaDona(): void
    {
        $this->centro->registrarPendente('c', 'sala', 'hall', 5000, 'cus_1', 'pay_centro');
        $this->cestas->registrarPendente('d', 'cesta', 'cesta', 6700, 'cus_1', 'pay_cesta');

        $this->assertTrue($this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_cesta', 65.01)['body']['aplicado']);
        $this->assertSame([0, 6501], $this->creditados());

        $this->assertTrue($this->webhook('evt_2', 'PAYMENT_RECEIVED', 'pay_centro', 48.01)['body']['aplicado']);
        $this->assertSame([4801, 6501], $this->creditados());

        // Repetido e de fora das campanhas
        $this->assertFalse($this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_cesta', 65.01)['body']['aplicado']);
        $fora = $this->webhook('evt_3', 'PAYMENT_RECEIVED', 'pay_outro', 10.0);
        $this->assertSame([200, false], [$fora['status'], $fora['body']['aplicado']]);
        $this->assertSame([4801, 6501], $this->creditados());
    }

    public function testArquivoIlegivelDeUmaCampanhaNaoImpedeAOutra(): void
    {
        $this->cestas->registrarPendente('d', 'cesta', 'cesta', 6700, 'cus_1', 'pay_cesta');
        file_put_contents($this->base . '.centro', '{');

        $this->assertSame(200, $this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_cesta', 65.01)['status']);
        $this->assertSame(6501, $this->cestas->progresso()['total']['creditado']);

        // Sem saber de quem é a cobrança, o Asaas precisa reenviar
        $this->assertGreaterThanOrEqual(500, $this->webhook('evt_2', 'PAYMENT_RECEIVED', 'pay_centro', 48.01)['status']);
    }

    public function testErrosECampoDeRoboNaoCobram(): void
    {
        [$status, $html] = $this->doar(['valor' => '5', 'email' => 'x', 'cpf_cnpj' => '1']);
        $this->assertSame(422, $status);
        foreach (['valor', 'email', 'cpf_cnpj'] as $campo) {
            $this->assertStringContainsString("id=\"erro-{$campo}\"", $html);
        }
        $this->assertSame(422, $this->doar(['site' => 'http://robo'])[0]);

        $this->assertSame([], $this->chamadas);
    }

    public function testLimiteDePedidosTambemValeAqui(): void
    {
        $limite = new LimiteDoacoes($this->base . '.limite');
        for ($i = 0; $i < LimiteDoacoes::POR_VISITANTE; $i++) {
            $limite->permitir(LimiteDoacoes::visitante($_SERVER));
        }

        [$status, $html] = $this->doar();
        $this->assertSame(429, $status);
        $this->assertStringContainsString('Muitos pedidos de PIX', $html);
        $this->assertSame([], $this->chamadas);
    }

    public function testDadosPessoaisNaoVazam(): void
    {
        $this->doar(['nome' => 'Maria Doadora']);
        $tudo = $this->abrir()[1] . $this->pix($this->registradas()[0]['id'])[1]
            . file_get_contents($this->base . '.cestas');

        foreach ([self::CHAVE, self::CPF, '52998224725', 'doador@example.com', 'Maria Doadora'] as $segredo) {
            $this->assertStringNotContainsString($segredo, $tudo);
        }
    }

    public function testDestaqueEmAcaoSocialECartaoNaHomeComResultadoDoNatalSemFome(): void
    {
        $this->creditar($this->cestas, 'cesta', 'cesta', 'pay_x', 6501);
        $acaoSocial = $this->paginaDoSite('acaoSocial');

        $this->assertSame(2, substr_count($acaoSocial, 'href="/cestas-basicas"')); // destaque e Natal Sem Fome
        $this->assertStringContainsString('>Doar uma cesta</a>', $acaoSocial);
        $this->assertStringContainsString('Campanha o ano todo', $acaoSocial);
        $this->assertStringContainsString('R$ 65,01', $acaoSocial);
        $this->assertStringContainsString('id="natal-sem-fome"', $acaoSocial);
        $this->assertStringContainsString('20 cestas básicas entregues', $acaoSocial);
        $this->assertStringNotContainsString('Meta: 50 cestas', $acaoSocial);
        $this->assertStringContainsString('A chave PIX oficial da igreja é o nosso CNPJ', $acaoSocial);

        $home = $this->paginaDoSite('home');
        $this->assertSame(1, substr_count($home, 'href="/cestas-basicas"'));
        $this->assertStringContainsString('entregamos 20 cestas', $home);

        file_put_contents($this->base . '.cestas', '{');
        $semDados = $this->paginaDoSite('acaoSocial');
        $this->assertStringContainsString('href="/cestas-basicas"', $semDados);
        $this->assertStringNotContainsString('data-cesta=', $semDados);
    }

    public function testPaginaDoPixPercebeOPagamentoSozinha(): void
    {
        $this->doar();
        $id = $this->registradas()[0]['id'];
        $situacao = fn (string $id): array => $this->capturar(fn (): int => $this->controller()->situacao($id));

        $this->assertStringContainsString("/cestas-basicas/pix/{$id}/situacao", $this->pix($id)[1]);
        $this->assertSame([200, '{"pendente":true}'], $situacao($id));

        $this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_1', 65.01);
        $this->assertSame([200, '{"pendente":false}'], $situacao($id));
        $this->assertStringNotContainsString('/situacao', $this->pix($id)[1]);

        $this->assertSame(404, $situacao('abc')[0]);
        file_put_contents($this->base . '.cestas', '{');
        $this->assertSame([503, '{"pendente":null}'], $situacao($id));
    }

    public function testConversaoLevaValorEIdSemDadosPessoais(): void
    {
        $raiz = dirname(__DIR__, 2);
        $renderizar = static fn (?array $conversao): string => (new BladeViewRenderer("{$raiz}/views", "{$raiz}/storage/cache/views"))
            ->render('pages.campanha-pix', [
                'currentRoute' => null, 'rota' => '/cestas-basicas', 'id' => 'abc', 'estado' => 'recebida', 'valor' => 'R$ 67,00',
                'qrCode' => null, 'validade' => null, 'ambienteDeTeste' => false, 'conversao' => $conversao,
                'nomeCampanha' => 'x', 'descricaoPix' => 'x', 'textoCompartilhar' => 'x',
            ]);
        $dados = ['send_to' => 'AW-1/rotulo', 'value' => 67.5, 'currency' => 'BRL', 'transaction_id' => 'abc'];

        $html = $renderizar($dados);
        $this->assertSame(1, preg_match("/gtag\\('event', 'conversion', JSON\\.parse\\('(.*?)'\\)\\);/", $html, $m), $html);
        $this->assertSame($dados, json_decode((string) json_decode('"' . $m[1] . '"'), true));

        $enviaDoacao = "gtag('event', 'conversion', JSON";
        $this->assertStringNotContainsString($enviaDoacao, $renderizar(null));
        $this->assertStringNotContainsString($enviaDoacao, $renderizar(['send_to' => ''] + $dados));
    }

    public function testConversaoSoDisparaQuandoODinheiroEntraEmProducao(): void
    {
        $rotulo = 'UOgUCNKm-dgdEPT4rOhE';
        $this->doar();
        $id = $this->registradas()[0]['id'];
        $this->assertStringNotContainsString($rotulo, $this->abrir()[1] . $this->pix($id)[1]);

        $this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_1', 65.01);
        $pago = $this->pix($id)[1];
        $this->assertSame(1, substr_count($pago, $rotulo));
        $this->assertStringContainsString($id, $pago);
        $this->assertStringContainsString('BRL', $pago);

        $teste = $this->capturar(fn (): int => $this->controller(self::CHAVE, 'https://api-sandbox.asaas.com/v3')->pix($id))[1];
        $this->assertStringNotContainsString($rotulo, $teste);

        $this->webhook('evt_2', 'PAYMENT_REFUNDED', 'pay_1', 65.01);
        $this->assertStringNotContainsString($rotulo, $this->pix($id)[1]);
    }

    /** @return array{int, int} creditado no Centro Educacional e nas cestas */
    private function creditados(): array
    {
        return [$this->centro->progresso()['total']['creditado'], $this->cestas->progresso()['total']['creditado']];
    }

    private function creditar(DoacaoCampanhaService $campanha, string $tipo, string $id, string $pagamento, int $centavos): void
    {
        $campanha->registrarPendente(bin2hex(random_bytes(4)), $tipo, $id, $centavos, 'cus_1', $pagamento);
        $campanha->creditar('evt_' . $pagamento, $pagamento, $centavos);
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private function webhook(string $id, string $evento, string $pagamento, float $liquido): array
    {
        return (new AsaasWebhookService($this->centro, 'token', $this->cestas))->processar('token', (string) json_encode([
            'id' => $id,
            'event' => $evento,
            'payment' => ['id' => $pagamento, 'value' => $liquido + 1.99, 'netValue' => $liquido],
        ]));
    }

    /** @return list<array<string, mixed>> */
    private function registradas(): array
    {
        return json_decode((string) file_get_contents($this->base . '.cestas'), true)['doacoes'];
    }

    /** @return array{int, string} */
    private function abrir(string $chave = self::CHAVE, string $url = self::PRODUCAO): array
    {
        return $this->capturar(fn (): int => $this->controller($chave, $url)->index());
    }

    /**
     * @param array<string, string> $campos
     * @return array{int, string}
     */
    private function doar(array $campos = []): array
    {
        return $this->capturar(fn (): int => $this->controller()->doar($campos + self::DOACAO));
    }

    /** @return array{int, string} */
    private function pix(string $id): array
    {
        return $this->capturar(fn (): int => $this->controller()->pix($id));
    }

    private function paginaDoSite(string $pagina): string
    {
        return $this->capturar(function () use ($pagina): int {
            (new PageController(null, null, $this->centro, new AsaasClient('x', self::PRODUCAO), $this->cestas))->{$pagina}();

            return 200;
        })[1];
    }

    private function controller(string $chave = self::CHAVE, string $url = self::PRODUCAO): CestasBasicasController
    {
        $asaas = new AsaasClient($chave, $url, function (string $metodo, string $url, array $headers, ?string $corpo): array {
            $caminho = (string) parse_url($url, PHP_URL_PATH);
            if ($metodo === 'POST') {
                $this->chamadas[] = [$caminho, json_decode((string) $corpo, true)];
            }

            return ['status' => 200, 'body' => (string) json_encode(match ($caminho) {
                '/v3/customers' => ['id' => 'cus_1'],
                '/v3/payments' => ['id' => 'pay_1', 'status' => 'PENDING'],
                default => ['encodedImage' => 'aW1hZ2Vt', 'payload' => 'codigo-pix', 'expirationDate' => '2028-01-14 23:59:59'],
            })];
        });

        return new CestasBasicasController($asaas, $this->cestas, null, new LimiteDoacoes($this->base . '.limite'));
    }

    /**
     * @param callable(): int $acao
     * @return array{int, string}
     */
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

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($dom);
    }
}
