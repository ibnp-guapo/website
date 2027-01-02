<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\DoacaoCampanhaService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Spec 27, seções 4, 6 e 9. */
final class DoacaoCampanhaServiceTest extends TestCase
{
    private string $arquivo;
    private DoacaoCampanhaService $service;

    protected function setUp(): void
    {
        $this->arquivo = sys_get_temp_dir() . '/doacoes_centro_test_' . uniqid('', true) . '.json';
        $this->service = new DoacaoCampanhaService($this->arquivo);
    }

    protected function tearDown(): void
    {
        foreach (['', '.lock', '.tmp'] as $sufixo) {
            if (file_exists($this->arquivo . $sufixo)) {
                unlink($this->arquivo . $sufixo);
            }
        }
    }

    public function testDoacaoPendenteNaoMudaAsBarras(): void
    {
        $this->pendente('a');

        $this->assertSame('pendente', $this->doacao('a')['estado']);
        $this->assertSame(0, $this->creditado());
    }

    public function testRecebimentoCreditaOValorLiquido(): void
    {
        $this->pendente('a');

        $this->assertTrue($this->service->creditar('evt_1', 'pay_a', 4801));

        $this->assertSame(4801, $this->creditado());
        $this->assertSame(4801, $this->service->progresso()['materiais']['tinta']['creditado']);
        $doacao = $this->doacao('a');
        $this->assertSame('recebida', $doacao['estado']);
        $this->assertSame([['ambiente' => 'hall', 'material' => 'tinta', 'centavos' => 4801]], $doacao['alocacao']);
    }

    public function testMesmoEventoOuSegundoRecebimentoNaoCreditaDeNovo(): void
    {
        $this->pendente('a');
        $this->service->creditar('evt_1', 'pay_a', 4801);

        $this->assertFalse($this->service->creditar('evt_1', 'pay_a', 4801));
        $this->assertFalse($this->service->creditar('evt_2', 'pay_a', 4801));
        $this->assertSame(4801, $this->creditado());
    }

    public function testCobrancaDeForaDaCampanhaEIgnorada(): void
    {
        $this->assertFalse($this->service->creditar('evt_1', 'pay_outra', 4801));
        $this->assertSame(0, $this->creditado());
        $this->assertFileDoesNotExist($this->arquivo);
    }

    public function testEstornoDesfazSoOCreditoDaquelaDoacaoEAFaltaEPreenchidaPrimeiro(): void
    {
        $this->pendente('a', valor: 40000);
        $this->pendente('b', valor: 10000);
        $this->service->creditar('evt_1', 'pay_a', 38352);
        $this->service->creditar('evt_2', 'pay_b', 9801);

        $this->assertTrue($this->service->estornar('evt_3', 'pay_a'));
        $this->assertFalse($this->service->estornar('evt_3', 'pay_a'));

        $salas = $this->service->progresso()['salas'];
        $this->assertSame(0, $salas['hall']['creditado']);
        $this->assertSame(9801, $salas['recepcao']['creditado']);

        $this->pendente('c');
        $this->service->creditar('evt_4', 'pay_c', 4801);
        $this->assertSame(4801, $this->service->progresso()['salas']['hall']['creditado']);
    }

    public function testEstornoParcialRetiraDoFimDaAlocacao(): void
    {
        $this->pendente('a', valor: 50200);
        $this->service->creditar('evt_1', 'pay_a', 50000);

        $this->assertTrue($this->service->estornarParcial('evt_2', 'pay_a', 11648 + 352));
        $doacao = $this->doacao('a');
        $this->assertSame('estornada_parcial', $doacao['estado']);
        $this->assertSame([['ambiente' => 'hall', 'material' => 'tinta', 'centavos' => 38000]], $doacao['alocacao']);

        // O segundo estorno informa o total acumulado: só a diferença sai
        $this->service->estornarParcial('evt_3', 'pay_a', 13000);
        $this->assertSame(37000, $this->creditado());

        // Nunca retira mais do que foi creditado
        $this->service->estornarParcial('evt_4', 'pay_a', 50200);
        $this->assertSame(0, $this->creditado());
    }

    public function testEstornoParcialRetiraASobraPrimeiro(): void
    {
        $this->pendente('a', valor: 3960617);
        $this->service->creditar('evt_1', 'pay_a', 3960617);
        $this->assertSame(1000, $this->service->progresso()['sobra']);
        $this->assertTrue($this->service->progresso()['meta_atingida']);

        $this->service->estornarParcial('evt_2', 'pay_a', 1500);

        $progresso = $this->service->progresso();
        $this->assertSame(0, $progresso['sobra']);
        $this->assertSame(3959617 - 500, $progresso['total']['creditado']);
        $this->assertFalse($progresso['meta_atingida']);
    }

    public function testEstornoAntesDoRecebimentoImpedeOCredito(): void
    {
        $this->pendente('a');
        $this->service->estornar('evt_1', 'pay_a');

        $this->assertFalse($this->service->creditar('evt_2', 'pay_a', 4801));
        $this->assertSame('estornada', $this->doacao('a')['estado']);
        $this->assertSame(0, $this->creditado());
    }

    public function testArquivoIlegivelInterrompeSemSobrescrever(): void
    {
        file_put_contents($this->arquivo, '{"doacoes": [');

        try {
            $this->pendente('a');
            $this->fail('Deveria recusar o arquivo ilegível.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ilegível', $e->getMessage());
        }

        $this->assertSame('{"doacoes": [', file_get_contents($this->arquivo));
    }

    public function testCobrancaRepetidaERecusada(): void
    {
        $this->pendente('a');
        $this->expectException(InvalidArgumentException::class);
        $this->pendente('a');
    }

    public function testGravacoesSimultaneasNaoPerdemCredito(): void
    {
        $processos = 4;
        $porProcesso = 10;
        $codigo = sprintf(
            'require %s; $s = new App\Services\DoacaoCampanhaService(%s);'
            . 'for ($i = 0; $i < %d; $i++) { $n = $argv[1] . "_" . $i;'
            . '$s->registrarPendente($n, "material", "tinta", 5000, "cus_x", "pay_$n");'
            . '$s->creditar("evt_$n", "pay_$n", 4801); }',
            var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true),
            var_export($this->arquivo, true),
            $porProcesso
        );
        $script = $this->arquivo . '.php';
        file_put_contents($script, '<?php ' . $codigo);

        try {
            $abertos = [];
            for ($p = 0; $p < $processos; $p++) {
                $proc = proc_open([PHP_BINARY, $script, "p{$p}"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $this->assertIsResource($proc);
                $abertos[] = [$proc, $pipes];
            }
            foreach ($abertos as [$proc, $pipes]) {
                $saida = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
                $this->assertSame(0, proc_close($proc), $saida);
            }
        } finally {
            unlink($script);
        }

        $this->assertSame($processos * $porProcesso * 4801, $this->creditado());
    }

    public function testDoacaoAntigaSaiDoPorcelanatoSemMudarOValor(): void
    {
        // Como está gravado no servidor: 8,01 para o Hall, na ordem antiga e sem versão do rateio
        $this->service->registrarPendente('antiga', 'sala', 'hall', 1000, 'cus_1', 'pay_antiga');
        $this->service->creditar('evt_antiga', 'pay_antiga', 801);
        $dados = json_decode((string) file_get_contents($this->arquivo), true);
        unset($dados['rateio']);
        $dados['doacoes'][0]['alocacao'] = [['ambiente' => 'hall', 'material' => 'porcelanato', 'centavos' => 801]];
        file_put_contents($this->arquivo, json_encode($dados));

        $materiais = $this->service->progresso()['materiais'];
        $this->assertSame([801, 0], [$materiais['rejunte']['creditado'], $materiais['porcelanato']['creditado']]);
        $this->assertSame([801, 801], [$this->creditado(), $this->service->progresso()['salas']['hall']['creditado']]);

        // A próxima doação continua de onde parou, e a mudança fica gravada
        $this->service->registrarPendente('nova', 'sala', 'hall', 2000, 'cus_1', 'pay_nova');
        $this->service->creditar('evt_nova', 'pay_nova', 1801);
        $this->assertSame([
            ['ambiente' => 'hall', 'material' => 'rejunte', 'centavos' => 1049],
            ['ambiente' => 'hall', 'material' => 'selador', 'centavos' => 752],
        ], $this->doacao('nova')['alocacao']);
        $gravado = json_decode((string) file_get_contents($this->arquivo), true);
        $this->assertSame(3, $gravado['rateio']);
        $this->assertSame('rejunte', $gravado['doacoes'][0]['alocacao'][0]['material']);

        $this->service->estornar('evt_estorno', 'pay_antiga');
        $this->assertSame(1801, $this->creditado());
    }

    public function testDoacaoParaOEsmalteQueSaiuDoOrcamentoVaiParaAPorta(): void
    {
        // Como ficou gravado antes da troca das portas: uma doação paga e outra ainda pendente
        foreach (['paga', 'atrasada'] as $id) {
            $this->service->registrarPendente($id, 'material', 'kit-porta', 5000, 'cus_1', "pay_{$id}");
        }
        $this->service->creditar('evt_paga', 'pay_paga', 4801);
        $dados = json_decode((string) file_get_contents($this->arquivo), true);
        $dados['rateio'] = 2;
        $dados['doacoes'][0]['destino']['id'] = $dados['doacoes'][1]['destino']['id'] = 'esmalte';
        $dados['doacoes'][0]['alocacao'] = [
            ['ambiente' => 'recepcao', 'material' => 'esmalte', 'centavos' => 2645],
            ['ambiente' => 'sala-maior-1', 'material' => 'esmalte', 'centavos' => 2156],
        ];
        file_put_contents($this->arquivo, json_encode($dados));

        $progresso = $this->service->progresso();
        $this->assertSame([4801, 4801], [$progresso['total']['creditado'], $progresso['materiais']['kit-porta']['creditado']]);

        $this->assertTrue($this->service->creditar('evt_atrasada', 'pay_atrasada', 4801));
        $this->assertSame(9602, $this->service->progresso()['salas']['recepcao']['creditado']);
        $this->assertSame(9602, $this->service->progresso()['materiais']['kit-porta']['creditado']);
    }

    private function pendente(string $id, int $valor = 5000): void
    {
        $this->service->registrarPendente($id, 'material', 'tinta', $valor, 'cus_1', "pay_{$id}");
    }

    private function creditado(): int
    {
        return $this->service->progresso()['total']['creditado'];
    }

    /** @return array<string, mixed> */
    private function doacao(string $id): array
    {
        $dados = json_decode((string) file_get_contents($this->arquivo), true);

        return array_column($dados['doacoes'], null, 'id')[$id];
    }
}
