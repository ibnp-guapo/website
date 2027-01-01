<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Controllers\MissoesController;
use App\Controllers\MissoesEstaduaisController;
use App\Controllers\MissoesMundiaisController;
use App\Controllers\PageController;
use App\Services\AdocaoService;
use App\Services\AsaasClient;
use App\Services\AsaasWebhookService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use App\Services\RateioCestas;
use App\Services\RateioMissoes;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Contas, prazo, página, webhook e divulgação das campanhas de Missões Estaduais e Mundiais (Spec 30). */
final class MissoesTest extends TestCase
{
    private const PRODUCAO = 'https://api.asaas.com/v3';
    private const DOACAO = [
        'valor' => '50',
        'email' => 'doador@example.com',
        'cpf_cnpj' => '529.982.247-25',
        'nome' => 'Maria Doadora',
        'site' => '',
    ];
    private const CAMPANHA = [
        'ano' => 2027,
        'metaCentavos' => 180000,
        'prazo' => '2027-05-09',
        'cidades' => ['Pontalina', 'Rio Quente'],
        'ofertasForaDoSite' => [],
    ];

    private string $base;
    private string $agora = '2027-04-29T12:00:00-03:00';

    /** @var array<string, mixed> */
    private array $campanha = self::CAMPANHA;

    /** @var list<array<string, mixed>> corpos enviados ao Asaas simulado */
    private array $chamadas = [];

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/missoes_test_' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->base . '*') ?: []);
        http_response_code(200);
    }

    public function testDadosRotasESitemap(): void
    {
        $raiz = dirname(__DIR__, 2);
        $dados = json_decode((string) file_get_contents($raiz . '/data/missoes-estaduais/campanha.json'), true);
        $this->assertSame([180000, '2027-05-09'], [$dados['metaCentavos'], $dados['prazo']]);
        $this->assertSame('2027-05-09', (new DateTimeImmutable('second sunday of may 2027'))->format('Y-m-d'));

        $index = (string) file_get_contents($raiz . '/public/index.php');
        foreach (["get('/missoes-estaduais'", "post('/missoes-estaduais/doar'", "get('/missoes-estaduais/pix/([a-f0-9]+)'", "get('/missoes-estaduais/pix/([a-f0-9]+)/situacao'"] as $rota) {
            $this->assertStringContainsString($rota, $index);
        }
        $sitemap = (string) file_get_contents($raiz . '/public/sitemap.xml');
        $this->assertNotFalse(simplexml_load_string($sitemap));
        $this->assertStringContainsString('<loc>https://ibnpguapo.org.br/missoes-estaduais</loc>', $sitemap);
        $this->assertFileExists($raiz . '/public/assets/images/og-missoes-estaduais.jpg');
    }

    public function testPaginaMostraMetaPrazoCidadesEFormulario(): void
    {
        [$status, $html] = $this->abrir();

        $this->assertSame(200, $status);
        foreach (['R$ 1.800,00', 'Restam 10 dias', 'até 09/05/2027', 'Pontalina', 'Rio Quente', 'CBN-GO', 'action="/missoes-estaduais/doar"', 'repassa as ofertas'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        // 38 x R$ 48,01 passa de R$ 1.800; 37 não chega
        $this->assertStringContainsString('38 ofertas assim completam a meta', $html);
        $this->assertStringContainsString('rel="canonical" href="https://ibnpguapo.org.br/missoes-estaduais"', $html);
        $this->assertStringNotContainsString('fora do site, somadas', $html);
    }

    public function testSoValoresDaPropriaCampanhaENenhumPastorCitado(): void
    {
        $raiz = dirname(__DIR__, 2);
        $pagina = (string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $this->abrir()[1]);
        $spec = (string) file_get_contents($raiz . '/docs/specs/30-campanhas-de-missoes.md');

        // Relatórios da convenção são internos: só meta, barra, mínimo e botões podem aparecer
        preg_match_all('/R\$\s*(\d+(?:\.\d{3})*(?:,\d{2})?)/u', $pagina . $spec, $valores);
        $this->assertSame([], array_values(array_diff($valores[1], ['1.800,00', '1.800', '2.600', '0,00', '10', '20', '50', '100', '200'])));
        $this->assertDoesNotMatchRegularExpression('/\b(Pr\.|Pra\.|Pastor|Pastora) \p{Lu}/u', $pagina . $spec);

        $dados = json_decode((string) file_get_contents($raiz . '/data/missoes-estaduais/campanha.json'), true);
        $this->assertSame(['ano', 'metaCentavos', 'prazo', 'cidades', 'ofertasForaDoSite'], array_keys($dados));
    }

    public function testBarraSomaSiteEOfertasDeFora(): void
    {
        $this->campanha['ofertasForaDoSite'] = [
            ['data' => '2027-02-07', 'centavos' => 10000],
            ['data' => '2027-03-07', 'centavos' => 25050],
        ];
        $this->creditar('pay_a', 4801);

        $p = $this->missoes()->progresso();
        $this->assertSame([39851, 140149, 35050], [$p['total']['creditado'], $p['falta'], $p['fora_do_site']]);
        $this->assertStringContainsString('Inclui R$ 350,50 em ofertas recebidas fora do site, somadas até 07/03/2027', $this->abrir()[1]);
    }

    public function testPassarDaMetaNaoFechaACampanha(): void
    {
        $this->creditar('pay_a', 200000);

        $html = $this->abrir()[1];
        $this->assertStringContainsString('Meta alcançada!', $html);
        $this->assertStringContainsString('aria-valuenow="100"', $html);
        $this->assertStringContainsString('<form', $html);
        $this->assertSame(303, $this->doar()[0]);
    }

    public function testUltimoDiaValeInteiroNoHorarioDeBrasilia(): void
    {
        foreach (['2027-05-09T00:00:00-03:00', '2027-05-09T23:59:59-03:00', '2027-05-10T02:59:59+00:00'] as $i => $agora) {
            $this->agora = $agora;
            $this->assertStringContainsString('Hoje é o último dia', $this->abrir()[1], $agora);
            $this->assertSame(303, $this->doar([], "pay_{$i}")[0], $agora);
        }
        $this->agora = '2027-05-08T23:00:00-03:00';
        $this->assertStringContainsString('Resta 1 dia,', $this->abrir()[1]);
    }

    public function testDepoisDoPrazoMostraTotalESoOServidorDecide(): void
    {
        $this->creditar('pay_a', 4801);
        $this->agora = '2027-05-10T00:00:00-03:00';

        foreach ([$this->abrir(), $this->doar()] as [$status, $html]) {
            $this->assertSame(200, $status);
            $this->assertStringContainsString('Campanha encerrada', $html);
            $this->assertStringContainsString('R$ 48,01', $html);
            $this->assertStringNotContainsString('<form', $html);
            $this->assertStringNotContainsString('Quero ofertar', $html);
        }
        $this->assertSame([], $this->chamadas);
    }

    public function testPixPagoDepoisDoPrazoConta(): void
    {
        $this->doar();
        $this->agora = '2027-05-12T10:00:00-03:00';

        $this->assertTrue($this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_1', 48.01));
        $this->assertSame(4801, $this->missoes()->progresso()['total']['creditado']);
    }

    public function testDoacaoIdentificaACampanhaNoAsaasENaoGuardaDadosPessoais(): void
    {
        $this->assertSame(303, $this->doar()[0]);

        $gravado = (string) file_get_contents($this->base . '.missoes');
        $doacao = json_decode($gravado, true)['doacoes'][0];
        $this->assertSame('Oferta para Missões Estaduais 2027', $this->chamadas[1]['description']);
        $this->assertSame('missoes-' . $doacao['id'], $this->chamadas[1]['externalReference']);
        foreach (['Maria Doadora', 'doador@example.com', '52998224725'] as $dado) {
            $this->assertStringNotContainsString($dado, $gravado);
        }

        $pix = $this->capturar(fn (): int => $this->controller()->pix($doacao['id']))[1];
        $this->assertStringContainsString("/missoes-estaduais/pix/{$doacao['id']}/situacao", $pix);
    }

    public function testEventoRepetidoEEstorno(): void
    {
        $this->doar();
        $this->assertTrue($this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_1', 48.01));
        $this->assertFalse($this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_1', 48.01));
        $this->assertSame(4801, $this->missoes()->progresso()['total']['creditado']);

        $this->assertTrue($this->webhook('evt_2', 'PAYMENT_REFUNDED', 'pay_1', 48.01));
        $this->assertSame(0, $this->missoes()->progresso()['total']['creditado']);
    }

    public function testCadaPagamentoSobeSoASuaCampanha(): void
    {
        $this->missoes()->registrarPendente('a', 'missoes', 'missoes', 5000, 'cus_1', 'pay_missoes');
        $this->cestas()->registrarPendente('b', 'cesta', 'cesta', 6700, 'cus_1', 'pay_cesta');
        $this->centro()->registrarPendente('c', 'sala', 'hall', 5000, 'cus_1', 'pay_centro');
        $totais = fn (): array => array_map(
            static fn (DoacaoCampanhaService $c): int => $c->progresso()['total']['creditado'],
            [$this->centro(), $this->cestas(), $this->missoes()]
        );

        $this->webhook('evt_1', 'PAYMENT_RECEIVED', 'pay_missoes', 48.01);
        $this->assertSame([0, 0, 4801], $totais());
        $this->webhook('evt_2', 'PAYMENT_RECEIVED', 'pay_cesta', 65.01);
        $this->webhook('evt_3', 'PAYMENT_RECEIVED', 'pay_centro', 48.01);
        $this->assertSame([4801, 6501, 4801], $totais());
        $this->assertSame(0, $this->adocoes()->progresso()['mensal']);
    }

    public function testWebhookPadraoConheceACampanhaECadaAnoTemArquivoProprio(): void
    {
        $propriedade = new \ReflectionProperty(AsaasWebhookService::class, 'campanhas');
        $this->assertGreaterThanOrEqual(4, count($propriedade->getValue(new AsaasWebhookService())));

        $arquivo = new \ReflectionMethod(DoacaoCampanhaService::class, 'arquivoMissoes');
        $this->assertStringEndsWith('/storage/data/doacoes_missoes_estaduais_2027.json', $arquivo->invoke(null, 'estaduais', '2027'));
        $this->assertStringEndsWith('/storage/data/doacoes_missoes_mundiais_2028.json', $arquivo->invoke(null, 'mundiais', '2028'));
    }

    public function testEstornoDeAnoAnteriorNaoMexeNoAnoNovo(): void
    {
        $this->creditar('pay_2027', 4801);
        $novo = new DoacaoCampanhaService($this->base . '.2028', new RateioMissoes(['ano' => 2028, 'prazo' => '2028-05-14'] + $this->campanha));
        $this->assertSame(0, $novo->progresso()['total']['creditado']);

        $this->assertTrue($this->webhook('evt_x', 'PAYMENT_REFUNDED', 'pay_2027', 48.01));
        $this->assertSame([0, 0], [$this->missoes()->progresso()['total']['creditado'], $novo->progresso()['total']['creditado']]);
    }

    public function testErrosCampoDeRoboEArquivoIlegivelNaoCobram(): void
    {
        $this->assertSame(422, $this->doar(['valor' => '5'])[0]);
        $this->assertSame(422, $this->doar(['site' => 'http://robo'])[0]);

        file_put_contents($this->base . '.missoes', '{');
        foreach ([$this->abrir(), $this->doar()] as [$status, $html]) {
            $this->assertSame(503, $status);
            $this->assertStringContainsString('Campanha indisponível no momento', $html);
        }
        $this->assertSame([], $this->chamadas);
    }

    public function testDestaqueEmAcaoSocialSaiDepoisDoPrazoEHomeNaoMuda(): void
    {
        $destaque = 'href="/missoes-estaduais"';
        $acaoSocial = $this->paginaDoSite('acaoSocial');
        $this->assertSame(1, substr_count($acaoSocial, $destaque));
        $this->assertStringContainsString('>Quero ofertar</a>', $acaoSocial);
        $this->assertStringNotContainsString($destaque, $this->paginaDoSite('home'));

        $this->agora = '2027-05-10T08:00:00-03:00';
        $this->assertStringNotContainsString($destaque, $this->paginaDoSite('acaoSocial'));

        file_put_contents($this->base . '.missoes', '{');
        $this->assertStringNotContainsString($destaque, $this->paginaDoSite('acaoSocial'));
    }

    public function testMundiaisTemMetaPrazoPaisesERotasProprias(): void
    {
        $raiz = dirname(__DIR__, 2);
        $dados = json_decode((string) file_get_contents($raiz . '/data/missoes-mundiais/campanha.json'), true);
        $this->assertSame([260000, '2027-09-12'], [$dados['metaCentavos'], $dados['prazo']]);
        $this->assertSame('2027-09-12', (new DateTimeImmutable('second sunday of september 2027'))->format('Y-m-d'));

        $index = (string) file_get_contents($raiz . '/public/index.php');
        foreach (["get('/missoes-mundiais'", "post('/missoes-mundiais/doar'", "get('/missoes-mundiais/pix/([a-f0-9]+)'", "get('/missoes-mundiais/pix/([a-f0-9]+)/situacao'"] as $rota) {
            $this->assertStringContainsString($rota, $index);
        }
        $this->assertStringContainsString('<loc>https://ibnpguapo.org.br/missoes-mundiais</loc>', (string) file_get_contents($raiz . '/public/sitemap.xml'));
        $this->assertFileExists($raiz . '/public/assets/images/og-missoes-mundiais.jpg');

        [$status, $html] = $this->capturar(fn (): int => $this->controllerMundiais()->index());
        $this->assertSame(200, $status);
        foreach (['R$ 2.600,00', 'até 12/09/2027', 'África', 'Moçambique', 'JAMI', 'https://jami.com.br/', 'action="/missoes-mundiais/doar"', '55 ofertas assim completam a meta', 'rel="canonical" href="https://ibnpguapo.org.br/missoes-mundiais"'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        foreach (['Estaduais', 'CBN-GO', 'missoes-estaduais'] as $daOutra) {
            $this->assertStringNotContainsString($daOutra, $html);
        }
        $this->assertStringNotContainsString('undiais', $this->abrir()[1]);
    }

    public function testOfertaParaMundiaisNaoMexeNasEstaduais(): void
    {
        $this->assertSame(303, $this->capturar(fn (): int => $this->controllerMundiais()->doar(self::DOACAO))[0]);
        $this->assertSame('Oferta para Missões Mundiais 2027', $this->chamadas[1]['description']);
        $this->assertStringStartsWith('mundiais-', $this->chamadas[1]['externalReference']);

        $this->assertTrue($this->webhook('evt_m', 'PAYMENT_RECEIVED', 'pay_1', 48.01));
        $this->assertSame(
            [0, 4801],
            [$this->missoes()->progresso()['total']['creditado'], $this->mundiais()->progresso()['total']['creditado']]
        );
    }

    public function testDestaquesDasDuasCampanhasSeRevezamEmAcaoSocial(): void
    {
        foreach ([
            '2027-05-09T23:00:00-03:00' => [1, 0],
            '2027-05-10T00:00:00-03:00' => [0, 1],
            '2027-09-12T23:59:00-03:00' => [0, 1],
            '2027-09-13T00:00:00-03:00' => [0, 0],
        ] as $agora => $esperado) {
            $this->agora = $agora;
            $html = $this->paginaDoSite('acaoSocial');
            $this->assertSame($esperado, [substr_count($html, 'href="/missoes-estaduais"'), substr_count($html, 'href="/missoes-mundiais"')], $agora);
        }

        // A página funciona antes de o destaque entrar
        $this->agora = '2027-01-05T12:00:00-03:00';
        $this->assertStringContainsString('<form', $this->capturar(fn (): int => $this->controllerMundiais()->index())[1]);
    }

    private function mundiais(): DoacaoCampanhaService
    {
        $campanha = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/data/missoes-mundiais/campanha.json'), true);

        return new DoacaoCampanhaService(
            $this->base . '.mundiais',
            new RateioMissoes($campanha, fn (): DateTimeImmutable => new DateTimeImmutable($this->agora), RateioMissoes::MUNDIAIS)
        );
    }

    private function controllerMundiais(): MissoesController
    {
        return new MissoesMundiaisController($this->asaas(), $this->mundiais(), null, new LimiteDoacoes($this->base . '.limite'));
    }

    private function missoes(): DoacaoCampanhaService
    {
        return new DoacaoCampanhaService(
            $this->base . '.missoes',
            new RateioMissoes($this->campanha, fn (): DateTimeImmutable => new DateTimeImmutable($this->agora))
        );
    }

    private function cestas(): DoacaoCampanhaService
    {
        return new DoacaoCampanhaService($this->base . '.cestas', RateioCestas::carregar());
    }

    private function centro(): DoacaoCampanhaService
    {
        return new DoacaoCampanhaService($this->base . '.centro');
    }

    private function adocoes(): AdocaoService
    {
        return new AdocaoService($this->base . '.adocoes');
    }

    private function creditar(string $pagamento, int $centavos): void
    {
        $missoes = $this->missoes();
        $missoes->registrarPendente(bin2hex(random_bytes(4)), 'missoes', 'missoes', $centavos, 'cus_1', $pagamento);
        $missoes->creditar('evt_' . $pagamento, $pagamento, $centavos);
    }

    private function webhook(string $id, string $evento, string $pagamento, float $liquido): bool
    {
        $resposta = (new AsaasWebhookService($this->centro(), 'token', $this->cestas(), $this->adocoes(), $this->missoes(), $this->mundiais()))
            ->processar('token', (string) json_encode([
                'id' => $id,
                'event' => $evento,
                'payment' => ['id' => $pagamento, 'customer' => 'cus_1', 'value' => $liquido + 1.99, 'netValue' => $liquido],
            ]));
        $this->assertSame(200, $resposta['status']);

        return $resposta['body']['aplicado'];
    }

    /** @return array{int, string} */
    private function abrir(): array
    {
        return $this->capturar(fn (): int => $this->controller()->index());
    }

    /**
     * @param array<string, string> $campos
     * @return array{int, string}
     */
    private function doar(array $campos = [], string $pagamento = 'pay_1'): array
    {
        return $this->capturar(fn (): int => $this->controller($pagamento)->doar($campos + self::DOACAO));
    }

    private function paginaDoSite(string $pagina): string
    {
        return $this->capturar(function () use ($pagina): int {
            (new PageController(null, null, $this->centro(), new AsaasClient('x', self::PRODUCAO), $this->cestas(), $this->adocoes(), $this->missoes(), $this->mundiais()))->{$pagina}();

            return 200;
        })[1];
    }

    private function controller(string $pagamento = 'pay_1'): MissoesController
    {
        return new MissoesEstaduaisController($this->asaas($pagamento), $this->missoes(), null, new LimiteDoacoes($this->base . '.limite'));
    }

    private function asaas(string $pagamento = 'pay_1'): AsaasClient
    {
        return new AsaasClient('chave-de-mentira-123', self::PRODUCAO, function (string $metodo, string $url, array $headers, ?string $corpo) use ($pagamento): array {
            if ($metodo === 'POST') {
                $this->chamadas[] = json_decode((string) $corpo, true);
            }

            return ['status' => 200, 'body' => (string) json_encode(match ((string) parse_url($url, PHP_URL_PATH)) {
                '/v3/customers' => ['id' => 'cus_1'],
                '/v3/payments' => ['id' => $pagamento, 'status' => 'PENDING'],
                default => ['encodedImage' => 'aW1hZ2Vt', 'payload' => 'codigo-pix', 'expirationDate' => '2028-01-14 23:59:59'],
            })];
        });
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
}
