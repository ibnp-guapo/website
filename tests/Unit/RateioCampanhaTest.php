<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\RateioCampanha;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Spec 27, seção 3. */
final class RateioCampanhaTest extends TestCase
{
    private const META = 3583121;

    private RateioCampanha $rateio;

    protected function setUp(): void
    {
        $this->rateio = RateioCampanha::carregar();
    }

    /** @return array<string, array{string, string, int, array<string, int>}> */
    public static function exemplosDaSpec(): array
    {
        return [
            'R$ 98,01 para tinta' => ['material', 'tinta', 9801, ['hall/tinta' => 9801]],
            'R$ 500 para tinta' => ['material', 'tinta', 50000, ['hall/tinta' => 38352, 'recepcao/tinta' => 11648]],
            'R$ 1.000 para a Sala maior 1' => ['sala', 'sala-maior-1', 100000, [
                'sala-maior-1/esmalte' => 2645,
                'sala-maior-1/rejunte' => 2877,
                'sala-maior-1/selador' => 12972,
                'sala-maior-1/tinta' => 49538,
                'sala-maior-1/kit-porta' => 31968,
            ]],
            'R$ 5.000 para o Hall' => ['sala', 'hall', 500000, [
                'hall/rejunte' => 1850,
                'hall/selador' => 10152,
                'hall/tinta' => 38352,
                'hall/argamassa' => 43000,
                'hall/porcelanato' => 148928,
                'recepcao/esmalte' => 2645,
                'recepcao/rejunte' => 2877,
                'recepcao/selador' => 12972,
                'recepcao/tinta' => 49538,
                'recepcao/kit-porta' => 67574,
                'recepcao/argamassa' => 68800,
                'recepcao/porcelanato' => 53312,
            ]],
        ];
    }

    /** @param array<string, int> $esperado */
    #[DataProvider('exemplosDaSpec')]
    public function testExemplosDaSpec(string $tipo, string $id, int $centavos, array $esperado): void
    {
        $resultado = $this->rateio->alocar([], $tipo, $id, $centavos);

        $this->assertSame($esperado, $this->porCelula($resultado['alocacao']));
        $this->assertSame(0, $resultado['sobra']);
    }

    public function testMateriaisVaoDoMaisBaratoAoMaisCaroDeCompletar(): void
    {
        $materiais = $this->rateio->progresso([])['materiais'];
        $metas = array_column($materiais, 'meta');
        $ordenadas = $metas;
        sort($ordenadas);

        $this->assertSame($ordenadas, $metas);
        $this->assertSame('porcelanato', array_key_last($materiais));
    }

    public function testMaterialCompletoSegueParaAPrimeiraCelulaEmFalta(): void
    {
        $tinta = $this->rateio->alocar([], 'material', 'tinta', 425068)['alocacao'];
        $this->assertCount(9, $tinta);

        $seguinte = $this->rateio->alocar($tinta, 'material', 'tinta', 1000);

        $this->assertSame(['hall/rejunte' => 1000], $this->porCelula($seguinte['alocacao']));
    }

    public function testUltimaSalaCompletaVoltaAoComecoDaLista(): void
    {
        $resultado = $this->rateio->alocar([], 'sala', 'sala-menor-3', 381523 + 500);

        $this->assertSame(['ambiente' => 'hall', 'material' => 'rejunte', 'centavos' => 500], end($resultado['alocacao']));
    }

    public function testValorAlemDaMetaViraSobra(): void
    {
        $resultado = $this->rateio->alocar([], 'material', 'esmalte', self::META + 777);

        $this->assertSame(777, $resultado['sobra']);
        $this->assertSame(100, $this->rateio->progresso($resultado['alocacao'])['total']['percentual']);

        $depois = $this->rateio->alocar($resultado['alocacao'], 'sala', 'hall', 1000);
        $this->assertSame(['alocacao' => [], 'sobra' => 1000], $depois);
    }

    public function testDoacaoPequenaSobeSoAsBarrasDaCelulaEDoTotal(): void
    {
        $progresso = $this->rateio->progresso($this->rateio->alocar([], 'material', 'tinta', 9801)['alocacao']);

        $this->assertSame(['hall' => 9801], array_filter(array_map(static fn ($b) => $b['creditado'], $progresso['salas'])));
        $this->assertSame(['tinta' => 9801], array_filter(array_map(static fn ($b) => $b['creditado'], $progresso['materiais'])));
        $this->assertSame(['meta' => self::META, 'creditado' => 9801, 'percentual' => 0], $progresso['total']);
    }

    public function testPercentualSoChegaACemComAMetaCompleta(): void
    {
        $quase = $this->rateio->alocar([], 'sala', 'hall', self::META - 1)['alocacao'];

        $this->assertSame(99, $this->rateio->progresso($quase)['total']['percentual']);
    }

    public function testSomaDasSalasEIgualASomaDosMateriaisEmQualquerSequencia(): void
    {
        mt_srand(27);
        $vazio = $this->rateio->progresso([]);
        $destinos = [
            ...array_map(static fn ($id) => ['sala', $id], array_keys($vazio['salas'])),
            ...array_map(static fn ($id) => ['material', $id], array_keys($vazio['materiais'])),
        ];
        $creditos = [];
        $doado = 0;
        $sobra = 0;

        for ($i = 0; $i < 150; $i++) {
            [$tipo, $id] = $destinos[mt_rand(0, count($destinos) - 1)];
            $valor = mt_rand(801, 60000);
            $resultado = $this->rateio->alocar($creditos, $tipo, $id, $valor);
            $creditos = [...$creditos, ...$resultado['alocacao']];
            $doado += $valor;
            $sobra += $resultado['sobra'];

            $p = $this->rateio->progresso($creditos);
            $this->assertSame($p['total']['creditado'], array_sum(array_column($p['salas'], 'creditado')));
            $this->assertSame($p['total']['creditado'], array_sum(array_column($p['materiais'], 'creditado')));
            $this->assertSame($doado, $p['total']['creditado'] + $sobra);
            foreach ([...$p['salas'], ...$p['materiais']] as $barra) {
                $this->assertLessThanOrEqual($barra['meta'], $barra['creditado']);
            }
        }

        $this->assertGreaterThan(0, $sobra, 'A sequência deve passar da meta.');
    }

    public function testDestinoInexistenteERecusado(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->rateio->alocar([], 'sala', 'auditorio', 1000);
    }

    /**
     * @param list<array{ambiente: string, material: string, centavos: int}> $alocacao
     * @return array<string, int>
     */
    private function porCelula(array $alocacao): array
    {
        $celulas = [];
        foreach ($alocacao as $credito) {
            $celulas["{$credito['ambiente']}/{$credito['material']}"] = $credito['centavos'];
        }

        return $celulas;
    }
}
