<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\RateioCestas;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Contas da campanha de cestas básicas (Spec 28, seção 3). */
final class RateioCestasTest extends TestCase
{
    private const REGRA = ['aPartirDaRodada' => 1, 'cestas' => 10, 'precoCentavos' => 6500];

    /** @return array<string, array{int, int, int, int}> recebido => rodada, na barra, cestas completadas */
    public static function totais(): array
    {
        return [
            'nada' => [0, 1, 0, 0],
            'R$ 65 pagos não completam a cesta' => [6301, 1, 6301, 0],
            'R$ 67 pagos completam' => [6501, 1, 6501, 1],
            'um centavo antes da meta' => [64999, 1, 64999, 9],
            'meta exata recomeça do zero' => [65000, 2, 0, 10],
            'excedente vale para a próxima' => [66000, 2, 1000, 10],
            'duas rodadas de uma vez' => [136501, 3, 6501, 21],
        ];
    }

    #[DataProvider('totais')]
    public function testRodadaEhCalculadaPeloTotalRecebido(int $recebido, int $rodada, int $naBarra, int $cestas): void
    {
        $p = $this->progresso($recebido);

        $this->assertSame($rodada, $p['rodada']);
        $this->assertSame($naBarra, $p['total']['creditado']);
        $this->assertSame(65000, $p['total']['meta']);
        $this->assertSame($cestas, $p['cestas_completadas']);
        $this->assertLessThan(100, $p['total']['percentual']);
    }

    public function testRodadaEntregueNaoReabreComEstorno(): void
    {
        $semEntrega = $this->progresso(60000);
        $this->assertSame([1, 60000], [$semEntrega['rodada'], $semEntrega['total']['creditado']]);

        $entregue = $this->progresso(60000, [['data' => '2027-02-10', 'cestas' => 10]]);
        $this->assertSame([2, 0, 10], [$entregue['rodada'], $entregue['total']['creditado'], $entregue['cestas_completadas']]);
    }

    public function testPrecoNovoValeSoAPartirDaRodadaIndicada(): void
    {
        $regras = [self::REGRA, ['aPartirDaRodada' => 2, 'cestas' => 10, 'precoCentavos' => 7000]];

        $this->assertSame(65000, $this->progresso(64000, [], $regras)['total']['meta']);

        $segunda = $this->progresso(65000 + 7000, [], $regras);
        $this->assertSame([2, 70000, 7000, 11], [
            $segunda['rodada'],
            $segunda['total']['meta'],
            $segunda['total']['creditado'],
            $segunda['cestas_completadas'],
        ]);
    }

    public function testDadosPublicadosTemMetaDeDezCestasDe65(): void
    {
        $p = RateioCestas::carregar()->progresso([]);

        $this->assertSame([10, 6500, 65000], [$p['cestas'], $p['preco'], $p['total']['meta']]);
    }

    public function testSoExisteODestinoCesta(): void
    {
        $rateio = RateioCestas::carregar();
        $this->assertTrue($rateio->destinoExiste('cesta', 'cesta'));
        $this->assertFalse($rateio->destinoExiste('sala', 'hall'));

        $this->expectException(InvalidArgumentException::class);
        $rateio->alocar([], 'sala', 'hall', 1000);
    }

    /**
     * @param list<array{data: string, cestas: int}> $entregas
     * @param list<array<string, int>> $regras
     * @return array<string, mixed>
     */
    private function progresso(int $recebido, array $entregas = [], array $regras = [self::REGRA]): array
    {
        $rateio = new RateioCestas(['rodadas' => $regras, 'entregas' => $entregas]);

        return $rateio->progresso($rateio->alocar([], 'cesta', 'cesta', $recebido)['alocacao']);
    }
}
