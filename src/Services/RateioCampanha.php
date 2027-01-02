<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Rateio sequencial e barras da campanha do Centro Educacional (Spec 27, seção 3).
 * Só faz contas, sempre em centavos inteiros: não lê nem grava doações.
 *
 * @phpstan-type Credito array{ambiente: string, material: string, centavos: int}
 */
final class RateioCampanha implements Rateio
{
    public const DESTINO_MATERIAL = 'material';
    public const DESTINO_SALA = 'sala';

    /** Material que saiu do orçamento => o que o substitui, para as doações já registradas */
    private const SUBSTITUIDOS = ['esmalte' => 'kit-porta'];

    /** @var array<string, string> id => nome, na ordem canônica */
    private array $ambientes = [];

    /** @var array<string, string> id => nome, do material de menor meta total para o de maior */
    private array $materiais = [];

    /** @var array<string, array<string, int>> meta em centavos por ambiente e material */
    private array $metas = [];

    /**
     * @param array<string, mixed> $campanha conteúdo de data/centro-educacional/campanha.json
     */
    public function __construct(array $campanha)
    {
        $this->materiais = array_column($campanha['materiais'], 'nome', 'id');

        foreach ($campanha['ambientes'] as $ambiente) {
            $this->ambientes[$ambiente['id']] = $ambiente['nome'];
            $this->metas[$ambiente['id']] = array_column($ambiente['itens'], 'metaCentavos', 'material');
        }

        // Os mais baratos de completar vêm primeiro, no rateio e na página
        $total = fn (string $material): int => array_sum(array_column($this->metas, $material));
        uksort($this->materiais, static fn (string $a, string $b): int => $total($a) <=> $total($b));
    }

    public static function carregar(?string $arquivo = null): self
    {
        $arquivo ??= dirname(__DIR__, 2) . '/data/centro-educacional/campanha.json';

        return new self(json_decode((string) file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR));
    }

    public function destinoExiste(string $tipo, string $id): bool
    {
        return match ($tipo) {
            self::DESTINO_MATERIAL => isset($this->materiais[$id]),
            self::DESTINO_SALA => isset($this->ambientes[$id]),
            default => false,
        };
    }

    public function nomeDestino(string $tipo, string $id): string
    {
        $id = self::SUBSTITUIDOS[$id] ?? $id;

        return match ($tipo) {
            self::DESTINO_MATERIAL => $this->materiais[$id]
                ?? throw new InvalidArgumentException("Destino de doação inexistente: {$tipo}/{$id}."),
            self::DESTINO_SALA => $this->ambientes[$id]
                ?? throw new InvalidArgumentException("Destino de doação inexistente: {$tipo}/{$id}."),
            default => throw new InvalidArgumentException("Destino de doação inexistente: {$tipo}/{$id}."),
        };
    }

    /**
     * Distribui um valor pelas células em falta.
     *
     * @param list<Credito> $creditos créditos já feitos
     * @return array{alocacao: list<Credito>, sobra: int}
     */
    public function alocar(array $creditos, string $tipo, string $id, int $centavos): array
    {
        $creditado = $this->somarPorCelula($creditos);
        $alocacao = [];

        foreach ($this->filaDeCelulas($tipo, $id) as [$ambiente, $material]) {
            if ($centavos <= 0) {
                break;
            }

            $falta = $this->metas[$ambiente][$material] - ($creditado[$ambiente][$material] ?? 0);
            $valor = min($falta, $centavos);
            if ($valor <= 0) {
                continue;
            }

            $alocacao[] = ['ambiente' => $ambiente, 'material' => $material, 'centavos' => $valor];
            $creditado[$ambiente][$material] = ($creditado[$ambiente][$material] ?? 0) + $valor;
            $centavos -= $valor;
        }

        return ['alocacao' => $alocacao, 'sobra' => max(0, $centavos)];
    }

    /**
     * Barras de sala, de material e do total. A porcentagem é arredondada para baixo.
     *
     * @param list<Credito> $creditos
     * @return array{
     *     total: array{meta: int, creditado: int, percentual: int},
     *     salas: array<string, array{nome: string, meta: int, creditado: int, percentual: int}>,
     *     materiais: array<string, array{nome: string, meta: int, creditado: int, percentual: int}>
     * }
     */
    public function progresso(array $creditos): array
    {
        $creditado = $this->somarPorCelula($creditos);

        $salas = [];
        foreach ($this->ambientes as $id => $nome) {
            $salas[$id] = ['nome' => $nome] + $this->barra(
                array_sum($this->metas[$id]),
                array_sum($creditado[$id] ?? [])
            );
        }

        $materiais = [];
        foreach ($this->materiais as $id => $nome) {
            $materiais[$id] = ['nome' => $nome] + $this->barra(
                array_sum(array_column($this->metas, $id)),
                array_sum(array_column($creditado, $id))
            );
        }

        return [
            'total' => $this->barra(
                array_sum(array_column($salas, 'meta')),
                array_sum(array_column($salas, 'creditado'))
            ),
            'salas' => $salas,
            'materiais' => $materiais,
        ];
    }

    /**
     * Células na ordem em que a doação deve preenchê-las. As já completas são puladas em alocar().
     *
     * @return list<array{string, string}>
     */
    private function filaDeCelulas(string $tipo, string $id): array
    {
        $id = self::SUBSTITUIDOS[$id] ?? $id;

        if (!$this->destinoExiste($tipo, $id)) {
            throw new InvalidArgumentException("Destino de doação inexistente: {$tipo}/{$id}.");
        }

        $ambientes = array_keys($this->ambientes);

        if ($tipo === self::DESTINO_SALA) {
            // Da sala escolhida até a última e, depois, do começo da lista
            $inicio = (int) array_search($id, $ambientes, true);

            return $this->celulas([...array_slice($ambientes, $inicio), ...array_slice($ambientes, 0, $inicio)]);
        }

        // O material em cada ambiente e, depois, qualquer célula em falta
        $todas = $this->celulas($ambientes);
        $doMaterial = array_filter($todas, static fn (array $celula): bool => $celula[1] === $id);

        return [...array_values($doMaterial), ...$todas];
    }

    /**
     * @param list<string> $ambientes
     * @return list<array{string, string}>
     */
    private function celulas(array $ambientes): array
    {
        $celulas = [];
        foreach ($ambientes as $ambiente) {
            foreach (array_keys($this->materiais) as $material) {
                if (isset($this->metas[$ambiente][$material])) {
                    $celulas[] = [$ambiente, $material];
                }
            }
        }

        return $celulas;
    }

    /**
     * @param list<Credito> $creditos
     * @return array<string, array<string, int>>
     */
    private function somarPorCelula(array $creditos): array
    {
        $soma = [];
        foreach ($creditos as $credito) {
            $soma[$credito['ambiente']][$credito['material']] =
                ($soma[$credito['ambiente']][$credito['material']] ?? 0) + $credito['centavos'];
        }

        return $soma;
    }

    /**
     * @return array{meta: int, creditado: int, percentual: int}
     */
    private function barra(int $meta, int $creditado): array
    {
        return ['meta' => $meta, 'creditado' => $creditado, 'percentual' => intdiv($creditado * 100, $meta)];
    }
}
