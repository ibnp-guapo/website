<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Contas da campanha contínua de cestas básicas (Spec 28, seção 3).
 *
 * As rodadas são calculadas a partir do total recebido: ao completar uma, a próxima começa com o que passou.
 */
final class RateioCestas implements Rateio
{
    public const DESTINO = 'cesta';

    /** @var list<array{aPartirDaRodada: int, cestas: int, precoCentavos: int}> */
    private array $regras;

    /** @var list<array{data: string, cestas: int}> */
    private array $entregas;

    /**
     * @param array<string, mixed> $campanha conteúdo de data/cestas-basicas/campanha.json
     */
    public function __construct(array $campanha)
    {
        $this->regras = $campanha['rodadas'];
        $this->entregas = $campanha['entregas'];
    }

    public static function carregar(?string $arquivo = null): self
    {
        $arquivo ??= dirname(__DIR__, 2) . '/data/cestas-basicas/campanha.json';

        return new self(json_decode((string) file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR));
    }

    public function destinoExiste(string $tipo, string $id): bool
    {
        return $tipo === self::DESTINO && $id === self::DESTINO;
    }

    public function nomeDestino(string $tipo, string $id): string
    {
        $this->exigirDestino($tipo, $id);

        return 'Cestas básicas';
    }

    public function alocar(array $creditos, string $tipo, string $id, int $centavos): array
    {
        $this->exigirDestino($tipo, $id);

        return [
            'alocacao' => $centavos > 0
                ? [['ambiente' => self::DESTINO, 'material' => self::DESTINO, 'centavos' => $centavos]]
                : [],
            // A campanha não tem fim, então nada sobra
            'sobra' => 0,
        ];
    }

    /**
     * Rodada atual, cestas já completadas e entregas.
     *
     * @return array{
     *     total: array{meta: int, creditado: int, percentual: int},
     *     rodada: int,
     *     cestas: int,
     *     preco: int,
     *     cestas_completadas: int,
     *     entregas: list<array{data: string, cestas: int}>
     * }
     */
    public function progresso(array $creditos): array
    {
        $restante = array_sum(array_column($creditos, 'centavos'));
        $aEntregar = array_sum(array_column($this->entregas, 'cestas'));
        $completadas = 0;

        for ($rodada = 1; ; $rodada++) {
            $regra = $this->regra($rodada);
            $meta = $regra['cestas'] * $regra['precoCentavos'];
            // Rodada já entregue não reabre, mesmo que um estorno tire dinheiro dela depois
            $entregue = $completadas + $regra['cestas'] <= $aEntregar;
            if ($restante < $meta && !$entregue) {
                break;
            }
            $restante -= $meta;
            $completadas += $regra['cestas'];
        }

        $creditado = max(0, $restante);

        return [
            'total' => ['meta' => $meta, 'creditado' => $creditado, 'percentual' => intdiv($creditado * 100, $meta)],
            'rodada' => $rodada,
            'cestas' => $regra['cestas'],
            'preco' => $regra['precoCentavos'],
            'cestas_completadas' => $completadas + intdiv($creditado, $regra['precoCentavos']),
            'entregas' => $this->entregas,
        ];
    }

    /**
     * @return array{aPartirDaRodada: int, cestas: int, precoCentavos: int}
     */
    private function regra(int $rodada): array
    {
        $valida = $this->regras[0];
        foreach ($this->regras as $regra) {
            if ($regra['aPartirDaRodada'] <= $rodada) {
                $valida = $regra;
            }
        }

        return $valida;
    }

    private function exigirDestino(string $tipo, string $id): void
    {
        if (!$this->destinoExiste($tipo, $id)) {
            throw new InvalidArgumentException("Destino de doação inexistente: {$tipo}/{$id}.");
        }
    }
}
