<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Controllers\AdocaoMissionariaController;
use App\Controllers\PageController;
use App\Services\AdocaoService;
use App\Services\AsaasClient;
use App\Services\AsaasWebhookService;
use App\Services\CobrancaAdocaoService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use App\Services\RateioCestas;
use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Página, formas de pagamento, webhook e contas da adoção missionária (Spec 29). */
final class AdocaoMissionariaTest extends TestCase
{
    private const PRODUCAO = 'https://api.asaas.com/v3';
    private const CHAVE = 'chave-de-mentira-123';
    private const CPF = '529.982.247-25';
    private const PEDIDO = ['forma' => 'cartao', 'valor' => '100', 'email' => 'igreja@example.com', 'cpf_cnpj' => self::CPF, 'nome' => '', 'site' => ''];
    private const CAMPANHA = ['parcelaCentavos' => 600000, 'metaPercentual' => 50, 'terminoPrevisto' => 2032, 'pixAutomatico' => true, 'igrejas' => []];

    private string $base;
    private AdocaoService $adocoes;
    private DoacaoCampanhaService $cestas;
    private string $hoje = '2027-01-10';

    /** @var list<array{string, array<string, mixed>}> chamadas ao Asaas simulado */
    private array $chamadas = [];

    /** @var array<string, array{int, array<string, mixed>}> respostas trocadas pelo teste, por caminho */
    private array $respostas = [];
    private int $evento = 0;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/adocao_test_' . uniqid('', true);
        $this->adocoes = $this->servico(self::CAMPANHA);
        $this->cestas = new DoacaoCampanhaService($this->base . '.cestas', RateioCestas::carregar());
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->base . '*') ?: []);
        http_response_code(200);
    }

    public function testRotasSitemapEValidadorNoCi(): void
    {
        $raiz = dirname(__DIR__, 2);
        $index = (string) file_get_contents($raiz . '/public/index.php');
        foreach (["get('/adocao-missionaria'", "post('/adocao-missionaria/adotar'", "get('/adocao-missionaria/([a-f0-9]{16})'", "get('/adocao-missionaria/([a-f0-9]{16})/situacao'"] as $rota) {
            $this->assertStringContainsString($rota, $index);
        }
        $this->assertStringContainsString('<loc>https://ibnpguapo.org.br/adocao-missionaria</loc>', (string) file_get_contents($raiz . '/public/sitemap.xml'));
        $this->assertStringContainsString('validate_adocao_missionaria.py', (string) file_get_contents($raiz . '/.github/workflows/ci.yml'));
    }

    public function testPaginaContaAHistoriaSemCobrarNinguem(): void
    {
        [$status, $html] = $this->abrir();
        $xpath = $this->xpath($html);

        $this->assertSame(200, $status);
        foreach (['R$ 3.277,78', 'perto de R$ 6.000', 'por volta de 2032', 'menos pessoas contribuem', 'um novo templo e salas de aula', 'Você estava aqui em 2017?', '44 pessoas votaram a favor', 'não é dívida nem contrato', 'Seja a primeira pessoa ou igreja', 'cerca de 30 adoções de R$ 100', 'CNPJ 02.930.019/0001-62'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        // Dados da ata que não podem aparecer
        foreach (['SERVOPA', '1525', 'Ata nº', 'abstenç'] as $texto) {
            $this->assertStringNotContainsStringIgnoringCase($texto, $html);
        }
        $this->assertStringNotContainsString('Igrejas que adotaram', $html);
        $this->assertSame('100', $xpath->query('//input[@id="valor"]')->item(0)->getAttribute('value'));
        $this->assertSame('cartao', $xpath->query('//input[@name="forma"][@checked]')->item(0)->getAttribute('value'));
        $this->assertStringContainsString('Mínimo de R$ 20.', $html);
        $this->assertStringContainsString('rel="canonical" href="https://ibnpguapo.org.br/adocao-missionaria"', $html);
    }

    public function testPixAutomaticoSoApareceQuandoLigado(): void
    {
        $this->assertCount(3, $this->xpath($this->abrir()[1])->query('//input[@name="forma"]'));

        $this->adocoes = $this->servico(['pixAutomatico' => false] + self::CAMPANHA);
        $this->assertCount(2, $this->xpath($this->abrir()[1])->query('//input[@name="forma"]'));
        $this->assertSame(422, $this->adotar(['forma' => 'pix_automatico'])[0]);
        $this->assertSame([], $this->chamadas);
    }

    public function testIgrejaAutorizadaAparece(): void
    {
        $this->adocoes = $this->servico(['igrejas' => [['nome' => 'Igreja de Teste', 'cidade' => 'Goiânia, GO']]] + self::CAMPANHA);
        $html = $this->abrir()[1];
        $this->assertStringContainsString('Igrejas que adotaram', $html);
        $this->assertStringContainsString('Igreja de Teste', $html);
    }

    public function testSemChaveETesteNaoIndexam(): void
    {
        $semChave = $this->abrir('', '')[1];
        $this->assertStringContainsString('As adoções abrem em breve', $semChave);
        $this->assertStringNotContainsString('<form', $semChave);
        $this->assertStringContainsString('content="noindex, follow"', $semChave);

        $teste = $this->abrir(self::CHAVE, 'https://api-sandbox.asaas.com/v3')[1];
        $this->assertStringContainsString('Ambiente de teste', $teste);
        $this->assertStringContainsString('content="noindex, follow"', $teste);
    }

    public function testCartaoEhDigitadoNaPaginaDoAsaas(): void
    {
        $this->assertSame(303, $this->adotar()[0]);
        [[, $cliente], [$caminho, $checkout]] = $this->chamadas;
        $id = $this->registradas()[0]['id'];

        $this->assertSame('Apoiador do Centro Educacional', $cliente['name']);
        $this->assertSame('/v3/checkouts', $caminho);
        $this->assertSame('cus_1', $checkout['customer']);
        $this->assertSame([['CREDIT_CARD'], ['RECURRENT']], [$checkout['billingTypes'], $checkout['chargeTypes']]);
        $this->assertSame('MONTHLY', $checkout['subscription']['cycle']);
        $this->assertEquals(100, $checkout['items'][0]['value']);
        $this->assertLessThanOrEqual(30, mb_strlen($checkout['items'][0]['name']));
        $this->assertSame("https://ibnpguapo.org.br/adocao-missionaria/{$id}", $checkout['callback']['successUrl']);

        // Nenhum campo de cartão no nosso formulário
        $this->assertCount(0, $this->xpath($this->abrir()[1])->query('//input[contains(@autocomplete,"cc-")]'));
        $this->assertStringContainsString('esperando a confirmação do cartão', $this->situacao($id)[1]);
    }

    public function testPixAutomaticoPagaEAutorizaNoMesmoCodigo(): void
    {
        $this->assertSame(303, $this->adotar(['forma' => 'pix_automatico'])[0]);
        [$caminho, $pedido] = $this->chamadas[1];
        $id = $this->registradas()[0]['id'];

        $this->assertSame('/v3/pix/automatic/authorizations', $caminho);
        $this->assertSame(['MONTHLY', 'SUBSCRIPTION'], [$pedido['frequency'], $pedido['paymentCreationMode']]);
        $this->assertEquals([100, 100], [$pedido['value'], $pedido['immediateQrCode']['originalValue']]);
        $this->assertLessThanOrEqual(35, strlen($pedido['contractId']));
        $this->assertLessThanOrEqual(35, mb_strlen($pedido['description']));

        $html = $this->situacao($id)[1];
        $this->assertStringContainsString('autorize os próximos', $html);
        $this->assertStringContainsString('codigo-pix-automatico', $html);

        // O banco não confirmou a autorização: o primeiro mês vale, e a página avisa
        $this->webhook('PAYMENT_RECEIVED', 'pay_1', 98.01);
        $this->respostas['/v3/pix/automatic/authorizations/aut_1'] = [200, ['id' => 'aut_1', 'status' => 'REFUSED']];
        $html = $this->situacao($id)[1];
        $this->assertStringContainsString('Muito obrigado', $html);
        $this->assertStringContainsString('escolha outra forma de pagamento', $html);
        $this->assertSame(1, $this->adocoes->progresso()['ativas']);
    }

    public function testMensalAbreACobrancaDoPrimeiroMes(): void
    {
        $this->assertSame(303, $this->adotar(['forma' => 'mensal', 'cpf_cnpj' => '02.930.019/0001-62', 'nome' => 'Igreja X'])[0]);
        [$caminho, $assinatura] = $this->chamadas[1];

        $this->assertSame('02930019000162', $this->chamadas[0][1]['cpfCnpj']);
        $this->assertSame('/v3/subscriptions', $caminho);
        $this->assertSame(['UNDEFINED', 'MONTHLY'], [$assinatura['billingType'], $assinatura['cycle']]);

        $html = $this->situacao($this->registradas()[0]['id'])[1];
        $this->assertStringContainsString('href="https://www.asaas.com/i/primeira"', $html);
        $this->assertStringNotContainsString('/i/segunda', $html);
    }

    #[DataProvider('formas')]
    public function testFalhaDoAsaasNaoContaNaBarra(string $forma, string $caminho): void
    {
        $this->respostas[$caminho] = [400, []];
        [$status, $html] = $this->adotar(['forma' => $forma]);

        $this->assertSame(503, $status);
        $this->assertStringContainsString('Nada foi cobrado', $html);
        $this->assertSame(0, $this->adocoes->progresso()['mensal']);
    }

    /** @return array<string, array{string, string}> */
    public static function formas(): array
    {
        return [
            'cartão' => ['cartao', '/v3/checkouts'],
            'Pix Automático' => ['pix_automatico', '/v3/pix/automatic/authorizations'],
            'mensal' => ['mensal', '/v3/subscriptions'],
        ];
    }

    public function testErrosRoboELimiteNaoChamamOAsaas(): void
    {
        [$status, $html] = $this->adotar(['valor' => '19,99', 'email' => 'x', 'cpf_cnpj' => '1', 'forma' => 'outra']);
        $this->assertSame(422, $status);
        foreach (['valor', 'email', 'cpf_cnpj', 'forma'] as $campo) {
            $this->assertStringContainsString("id=\"erro-{$campo}\"", $html);
        }
        $this->assertSame(422, $this->adotar(['site' => 'http://robo'])[0]);

        $limite = new LimiteDoacoes($this->base . '.limite');
        for ($i = 0; $i < LimiteDoacoes::POR_VISITANTE; $i++) {
            $limite->permitir(LimiteDoacoes::visitante($_SERVER));
        }
        $this->assertSame(429, $this->adotar()[0]);
        $this->assertSame([], $this->chamadas);
    }

    public function testCartaoContaNaAprovacaoENaoRenovaQuandoODinheiroCai(): void
    {
        $this->adotar();
        $this->assertTrue($this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52));
        $this->assertSame([9652, 1], $this->barra());

        // 32 dias depois o dinheiro cai: não soma de novo nem estica o prazo
        $this->hoje = '2027-02-11';
        $this->assertFalse($this->webhook('PAYMENT_RECEIVED', 'pay_1', 96.52));
        $this->assertSame([9652, 1], $this->barra());
        $this->hoje = '2027-02-20';
        $this->assertSame([0, 0], $this->barra());
    }

    public function testMesSeguinteSubstituiOAnteriorNaMesmaAdocao(): void
    {
        $this->adotar();
        $this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52, ['subscription' => 'sub_9']);

        $this->hoje = '2027-02-10';
        // Mesmo que o Checkout tenha criado outro cadastro, a assinatura identifica a adoção
        $this->assertTrue($this->webhook('PAYMENT_CONFIRMED', 'pay_2', 97.00, ['subscription' => 'sub_9', 'customer' => 'cus_outro']));
        $this->assertSame([9700, 1], $this->barra());
    }

    public function testAdocaoSaiDaBarraDepoisDe40DiasSemPagar(): void
    {
        $this->adotar();
        $this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52);
        $this->hoje = '2027-02-19';
        $this->assertSame([9652, 1], $this->barra());
        $this->hoje = '2027-02-20';
        $this->assertSame([0, 0], $this->barra());
    }

    public function testEstornoContestacaoERepetido(): void
    {
        $this->adotar();
        $this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52, [], 'evt_fixo');
        $this->assertFalse($this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52, [], 'evt_fixo'));

        $this->webhook('PAYMENT_PARTIALLY_REFUNDED', 'pay_1', 96.52, ['refundedValue' => 50]);
        $this->assertSame([4652, 1], $this->barra());

        $this->webhook('PAYMENT_CHARGEBACK_REQUESTED', 'pay_1', 96.52);
        $this->assertSame([0, 0], $this->barra());
        $this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52);
        $this->assertSame([4652, 1], $this->barra());

        $this->webhook('PAYMENT_REFUNDED', 'pay_1', 96.52);
        $this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52);
        $this->assertSame([0, 0], $this->barra());
        $this->assertStringContainsString('foi devolvido', $this->situacao($this->registradas()[0]['id'])[1]);
    }

    public function testAdocaoECampanhasNaoSeMisturam(): void
    {
        $this->adotar();
        $this->cestas->registrarPendente('d', 'cesta', 'cesta', 6700, 'cus_cesta', 'pay_cesta');

        $this->webhook('PAYMENT_CONFIRMED', 'pay_cesta', 65.01, ['customer' => 'cus_cesta']);
        $this->assertSame(0, $this->cestas->progresso()['total']['creditado']);
        $this->webhook('PAYMENT_RECEIVED', 'pay_cesta', 65.01, ['customer' => 'cus_cesta']);
        $this->webhook('PAYMENT_RECEIVED', 'pay_1', 98.01);
        $this->assertFalse($this->webhook('PAYMENT_RECEIVED', 'pay_fora', 10.0, ['customer' => 'cus_fora']));

        $this->assertSame(6501, $this->cestas->progresso()['total']['creditado']);
        $this->assertSame([9801, 1], $this->barra());
    }

    public function testArquivoIlegivelNaoImpedeAsCestasNemPerdeOPagamento(): void
    {
        $this->cestas->registrarPendente('d', 'cesta', 'cesta', 6700, 'cus_cesta', 'pay_cesta');
        file_put_contents($this->base . '.adocoes', '{');

        $this->assertTrue($this->webhook('PAYMENT_RECEIVED', 'pay_cesta', 65.01, ['customer' => 'cus_cesta']));
        $this->assertSame(500, $this->processar('PAYMENT_CONFIRMED', 'pay_1', 96.52)['status']);
        $this->assertSame(503, $this->abrir()[0]);
        $this->assertStringContainsString('href="/adocao-missionaria"', $this->acaoSocial());
        $this->assertSame([503, '{"pendente":null}'], $this->capturar(fn (): int => $this->controller()->consulta('a')));
    }

    public function testEventosSemCobrancaRespondem200(): void
    {
        foreach (['CHECKOUT_PAID', 'SUBSCRIPTION_CREATED', 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED'] as $evento) {
            $resposta = $this->servicoWebhook()->processar('token', (string) json_encode(['id' => 'e', 'event' => $evento]));
            $this->assertSame([200, false], [$resposta['status'], $resposta['body']['aplicado']]);
        }
    }

    public function testMetaAlcancadaContinuaAberta(): void
    {
        $this->adotar(['valor' => '3.100']);
        $this->webhook('PAYMENT_RECEIVED', 'pay_1', 3098.01);
        $html = $this->abrir()[1];
        $this->assertStringContainsString('Meta alcançada!', $html);
        $this->assertStringContainsString('aria-valuenow="100"', $html);
        $this->assertStringContainsString('<form', $html);
    }

    public function testConversaoSoComPrimeiroMesAprovadoEmProducao(): void
    {
        $rotulo = 'UOgUCNKm-dgdEPT4rOhE';
        $this->adotar();
        $id = $this->registradas()[0]['id'];
        $consulta = fn (): array => $this->capturar(fn (): int => $this->controller()->consulta($id));
        $this->assertStringNotContainsString($rotulo, $this->situacao($id)[1]);
        $this->assertSame([200, '{"pendente":true}'], $consulta());

        $this->webhook('PAYMENT_CONFIRMED', 'pay_1', 96.52);
        $this->assertSame([200, '{"pendente":false}'], $consulta());
        $this->assertSame(1, substr_count($this->situacao($id)[1], $rotulo));
        $teste = $this->capturar(fn (): int => $this->controller(self::CHAVE, 'https://api-sandbox.asaas.com/v3')->situacao($id))[1];
        $this->assertStringNotContainsString($rotulo, $teste);
        $this->assertSame(404, $this->situacao('0000000000000000')[0]);
    }

    public function testDadosPessoaisNaoVazam(): void
    {
        $this->adotar(['nome' => 'Maria Apoiadora']);
        $tudo = $this->abrir()[1] . $this->situacao($this->registradas()[0]['id'])[1] . file_get_contents($this->base . '.adocoes');
        foreach ([self::CHAVE, self::CPF, '52998224725', 'igreja@example.com', 'Maria Apoiadora'] as $segredo) {
            $this->assertStringNotContainsString($segredo, $tudo);
        }
    }

    public function testDivulgacaoEmAcaoSocialENoCentroEducacional(): void
    {
        $this->assertStringContainsString('Adote o Centro Educacional todo mês', $this->acaoSocial());
        $centro = (string) file_get_contents(dirname(__DIR__, 2) . '/views/pages/centro-educacional.blade.php');
        $this->assertStringContainsString('href="/adocao-missionaria"', $centro);
    }

    public function testMesSeguinteExisteEmTodosOsMeses(): void
    {
        foreach (['2027-01-31' => '2027-02-28', '2026-12-31' => '2027-01-28', '2027-03-05' => '2027-04-05'] as $hoje => $esperado) {
            $this->assertSame($esperado, CobrancaAdocaoService::mesSeguinte(new DateTimeImmutable($hoje))->format('Y-m-d'));
        }
    }

    /** @param array<string, mixed> $campanha */
    private function servico(array $campanha): AdocaoService
    {
        return new AdocaoService($this->base . '.adocoes', $campanha, fn (): DateTimeImmutable => new DateTimeImmutable($this->hoje . ' 12:00'));
    }

    /** @return array{int, int} valor mensal e adoções ativas */
    private function barra(): array
    {
        $progresso = $this->adocoes->progresso();

        return [$progresso['mensal'], $progresso['ativas']];
    }

    private function servicoWebhook(): AsaasWebhookService
    {
        return new AsaasWebhookService(null, 'token', $this->cestas, $this->adocoes);
    }

    /** @param array<string, mixed> $extras */
    private function webhook(string $evento, string $pagamento, float $liquido, array $extras = [], ?string $id = null): bool
    {
        $resposta = $this->processar($evento, $pagamento, $liquido, $extras, $id);
        $this->assertSame(200, $resposta['status']);

        return $resposta['body']['aplicado'];
    }

    /**
     * @param array<string, mixed> $extras
     * @return array{status: int, body: array<string, mixed>}
     */
    private function processar(string $evento, string $pagamento, float $liquido, array $extras = [], ?string $id = null): array
    {
        return $this->servicoWebhook()->processar('token', (string) json_encode([
            'id' => $id ?? 'evt_' . ++$this->evento,
            'event' => $evento,
            'payment' => $extras + ['id' => $pagamento, 'customer' => 'cus_1', 'netValue' => $liquido],
        ]));
    }

    /** @return list<array<string, mixed>> */
    private function registradas(): array
    {
        return json_decode((string) file_get_contents($this->base . '.adocoes'), true)['adocoes'];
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
    private function adotar(array $campos = []): array
    {
        return $this->capturar(fn (): int => $this->controller()->adotar($campos + self::PEDIDO));
    }

    /** @return array{int, string} */
    private function situacao(string $id): array
    {
        return $this->capturar(fn (): int => $this->controller()->situacao($id));
    }

    private function acaoSocial(): string
    {
        return $this->capturar(function (): int {
            (new PageController(null, null, new DoacaoCampanhaService($this->base . '.centro'), new AsaasClient('x', self::PRODUCAO), $this->cestas, $this->adocoes))->acaoSocial();

            return 200;
        })[1];
    }

    private function controller(string $chave = self::CHAVE, string $url = self::PRODUCAO): AdocaoMissionariaController
    {
        $asaas = new AsaasClient($chave, $url, function (string $metodo, string $url, array $headers, ?string $corpo): array {
            $caminho = (string) parse_url($url, PHP_URL_PATH);
            if ($metodo === 'POST') {
                $this->chamadas[] = [$caminho, json_decode((string) $corpo, true)];
            }
            [$status, $dados] = $this->respostas[$caminho] ?? [200, match ($caminho) {
                '/v3/customers' => ['id' => 'cus_1'],
                '/v3/checkouts' => ['id' => 'chk_1', 'link' => 'https://asaas.com/checkoutSession/show/chk_1'],
                '/v3/pix/automatic/authorizations', '/v3/pix/automatic/authorizations/aut_1' => ['id' => 'aut_1', 'status' => 'CREATED', 'encodedImage' => 'aW1hZ2Vt', 'payload' => 'codigo-pix-automatico'],
                '/v3/subscriptions' => ['id' => 'sub_1'],
                '/v3/subscriptions/sub_1/payments' => ['data' => [
                    ['id' => 'pay_2', 'dueDate' => '2027-02-13', 'invoiceUrl' => 'https://www.asaas.com/i/segunda'],
                    ['id' => 'pay_1', 'dueDate' => '2027-01-13', 'invoiceUrl' => 'https://www.asaas.com/i/primeira'],
                ]],
            }];

            return ['status' => $status, 'body' => (string) json_encode($dados)];
        });

        return new AdocaoMissionariaController($asaas, $this->adocoes, null, new LimiteDoacoes($this->base . '.limite'));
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
