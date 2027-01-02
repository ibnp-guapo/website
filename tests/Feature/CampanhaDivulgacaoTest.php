<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Controllers\PageController;
use App\Services\AsaasClient;
use App\Services\DoacaoCampanhaService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Chamada da campanha na home e em Ação Social, e SEO (Spec 27, seção 6.7). */
final class CampanhaDivulgacaoTest extends TestCase
{
    private string $arquivo;
    private DoacaoCampanhaService $doacoes;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/divulgacao_test_' . uniqid('', true) . '.json';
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

    /** @return array<string, array{string}> */
    public static function paginas(): array
    {
        return ['home' => ['home'], 'ação social' => ['acaoSocial']];
    }

    #[DataProvider('paginas')]
    public function testChamadaAcompanhaASituacaoDaCampanha(string $pagina): void
    {
        $this->doacoes->registrarPendente('a', 'sala', 'hall', 1000, 'cus_1', 'pay_a');
        $this->doacoes->creditar('evt_a', 'pay_a', 801);

        $aberta = $this->chamada($pagina);
        $this->assertStringContainsString('>Quero ajudar</a>', $aberta);
        $this->assertStringContainsString('R$ 8,01', $aberta);
        $this->assertStringContainsString('R$ 39.596', $aberta);
        $this->assertStringContainsString('A imagem do projeto é ilustrativa', $aberta);

        $this->assertStringContainsString('>Conhecer a campanha</a>', $this->chamada($pagina, '', ''));
        $this->assertStringContainsString('>Conhecer a campanha</a>', $this->chamada($pagina, 'x', 'https://api-sandbox.asaas.com/v3'));

        $this->doacoes->registrarPendente('b', 'sala', 'hall', 4000000, 'cus_1', 'pay_b');
        $this->doacoes->creditar('evt_b', 'pay_b', 4000000);
        $completa = $this->chamada($pagina);
        $this->assertStringContainsString('Meta alcançada', $completa);
        $this->assertStringNotContainsString('Quero ajudar', $completa);

        file_put_contents($this->arquivo, '{');
        $semDados = $this->chamada($pagina);
        $this->assertStringContainsString('href="/centro-educacional"', $semDados);
        $this->assertStringNotContainsString('progressbar', $semDados);
    }

    #[DataProvider('paginas')]
    public function testSemLinkNosMenusEComCnpjNaPagina(string $pagina): void
    {
        $html = $this->abrir($pagina);

        $this->assertSame(1, substr_count($html, 'href="/centro-educacional"'));
        $this->assertStringNotContainsString('Doe pelo Pix, chave CNPJ', $html);
        $this->assertStringContainsString('02.930.019/0001-62', $html);
    }

    #[DataProvider('paginas')]
    public function testTextoNaoDizQueOCentroJaFunciona(string $pagina): void
    {
        $texto = mb_strtolower(strip_tags($this->chamada($pagina)));

        $this->assertStringContainsString('campanha de arrecadação', $texto);
        $this->assertStringContainsString('ainda não está aberto', $texto);
        foreach (['matrícula', 'vagas', 'turmas', 'atende', 'alunos', 'em funcionamento', 'já funciona'] as $termo) {
            $this->assertStringNotContainsString($termo, $texto);
        }
    }

    public function testRotaNoSitemapSemAPaginaDoPix(): void
    {
        $sitemap = (string) file_get_contents(dirname(__DIR__, 2) . '/public/sitemap.xml');

        $this->assertNotFalse(simplexml_load_string($sitemap));
        $this->assertStringContainsString('<loc>https://ibnpguapo.org.br/centro-educacional</loc>', $sitemap);
        $this->assertStringNotContainsString('centro-educacional/pix', $sitemap);
    }

    private function abrir(string $pagina, string $chave = 'x', string $url = 'https://api.asaas.com/v3'): string
    {
        ob_start();
        try {
            (new PageController(null, null, $this->doacoes, new AsaasClient($chave, $url)))->{$pagina}();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    private function chamada(string $pagina, string $chave = 'x', string $url = 'https://api.asaas.com/v3'): string
    {
        $this->assertSame(1, preg_match('#<section id="centro-educacional".*?</section>#s', $this->abrir($pagina, $chave, $url), $m));

        return $m[0];
    }
}
