<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\LimiteDoacoes;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Limite de pedidos de PIX (Spec 27, seção 6.6). */
final class LimiteDoacoesTest extends TestCase
{
    private string $arquivo;
    private int $agora = 1_800_000_000;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/limite_test_' . uniqid('', true) . '.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->arquivo)) {
            unlink($this->arquivo);
        }
    }

    public function testLimitaCadaVisitanteELiberaDepoisDeUmaHora(): void
    {
        $this->assertSame(LimiteDoacoes::POR_VISITANTE, $this->permitidos('a', 30));
        $this->assertSame(1, $this->permitidos('b', 1));

        $this->agora += 3599;
        $this->assertSame(0, $this->permitidos('a', 1));
        $this->agora++;
        $this->assertSame(1, $this->permitidos('a', 1));
        $this->assertCount(1, json_decode((string) file_get_contents($this->arquivo), true)['pedidos']);
    }

    public function testLimitaOSiteInteiro(): void
    {
        $total = 0;
        for ($i = 0; $i < 12; $i++) {
            $total += $this->permitidos("visitante{$i}", 10);
        }
        $this->assertSame(LimiteDoacoes::NO_SITE, $total);
    }

    public function testNaoGuardaOIpESeparaVisitantesAtrasDaCdn(): void
    {
        $a = LimiteDoacoes::visitante(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 203.0.113.7']);
        $b = LimiteDoacoes::visitante(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.8']);
        $this->assertNotSame($a, $b);
        $this->assertSame($a, LimiteDoacoes::visitante(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 203.0.113.7']));

        $this->permitidos($a, 1);
        $gravado = (string) file_get_contents($this->arquivo);
        $this->assertStringNotContainsString('203.0.113.7', $gravado);
        $this->assertStringNotContainsString('10.0.0.1', $gravado);
    }

    public function testArquivoQueNaoAbreInterrompe(): void
    {
        $this->expectException(RuntimeException::class);
        (new LimiteDoacoes(sys_get_temp_dir()))->permitir('a');
    }

    public function testPedidosSimultaneosNaoPassamDoLimite(): void
    {
        $script = $this->arquivo . '.php';
        file_put_contents($script, '<?php require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
            . '$l = new App\Services\LimiteDoacoes(' . var_export($this->arquivo, true) . '); $n = 0;'
            . 'for ($i = 0; $i < 10; $i++) { $n += (int) $l->permitir("a"); } echo $n;');

        try {
            $abertos = [];
            for ($p = 0; $p < 4; $p++) {
                $proc = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w']], $pipes);
                $this->assertIsResource($proc);
                $abertos[] = [$proc, $pipes[1]];
            }
            $total = 0;
            foreach ($abertos as [$proc, $saida]) {
                $total += (int) stream_get_contents($saida);
                $this->assertSame(0, proc_close($proc));
            }
        } finally {
            unlink($script);
        }

        $this->assertSame(LimiteDoacoes::POR_VISITANTE, $total);
    }

    private function permitidos(string $visitante, int $vezes): int
    {
        $limite = new LimiteDoacoes($this->arquivo, fn (): int => $this->agora);
        $total = 0;
        for ($i = 0; $i < $vezes; $i++) {
            $total += (int) $limite->permitir($visitante);
        }

        return $total;
    }
}
