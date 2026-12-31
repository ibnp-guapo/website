<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Contas de uma campanha de doação: para onde vai cada valor e como ficam as barras.
 * Não lê nem grava doações. Valores sempre em centavos inteiros.
 *
 * @phpstan-type Credito array{ambiente: string, material: string, centavos: int}
 */
interface Rateio
{
    public function destinoExiste(string $tipo, string $id): bool;

    public function nomeDestino(string $tipo, string $id): string;

    /**
     * @param list<Credito> $creditos créditos já feitos
     * @return array{alocacao: list<Credito>, sobra: int}
     */
    public function alocar(array $creditos, string $tipo, string $id, int $centavos): array;

    /**
     * @param list<Credito> $creditos
     * @return array<string, mixed> com pelo menos total: array{meta: int, creditado: int, percentual: int}
     */
    public function progresso(array $creditos): array;
}
