<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Contas das campanhas anuais de Missões Estaduais e Mundiais (Spec 30, seção 3).
 *
 * Soma as doações do site e as ofertas recebidas fora dele. Passar da meta não fecha a campanha: só o prazo fecha.
 */
final class RateioMissoes implements Rateio
{
    public const DESTINO = 'missoes';
    public const ESTADUAIS = 'estaduais';
    public const MUNDIAIS = 'mundiais';
    public const NOMES = [self::ESTADUAIS => 'Missões Estaduais', self::MUNDIAIS => 'Missões Mundiais'];
    /** Começo do externalReference no Asaas */
    public const PREFIXOS = [self::ESTADUAIS => 'missoes', self::MUNDIAIS => 'mundiais'];

    public readonly int $ano;

    /** @var array<string, mixed> */
    private array $campanha;

    /** @var callable(): DateTimeImmutable */
    private $relogio;

    /**
     * @param array<string, mixed> $campanha conteúdo de data/missoes-<tipo>/campanha.json
     * @param (callable(): DateTimeImmutable)|null $relogio
     */
    public function __construct(array $campanha, ?callable $relogio = null, private readonly string $tipo = self::ESTADUAIS)
    {
        $this->campanha = $campanha;
        $this->ano = $campanha['ano'];
        $this->relogio = $relogio ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now');
    }

    public static function carregar(string $tipo): self
    {
        $arquivo = dirname(__DIR__, 2) . "/data/missoes-{$tipo}/campanha.json";

        return new self(json_decode((string) file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR), null, $tipo);
    }

    public function destinoExiste(string $tipo, string $id): bool
    {
        return $tipo === self::DESTINO && $id === self::DESTINO;
    }

    public function nomeDestino(string $tipo, string $id): string
    {
        $this->exigirDestino($tipo, $id);

        return self::NOMES[$this->tipo] . " {$this->ano}";
    }

    public function alocar(array $creditos, string $tipo, string $id, int $centavos): array
    {
        $this->exigirDestino($tipo, $id);

        return [
            'alocacao' => $centavos > 0
                ? [['ambiente' => self::DESTINO, 'material' => self::DESTINO, 'centavos' => $centavos]]
                : [],
            // O que passa da meta também vai para missões
            'sobra' => 0,
        ];
    }

    /**
     * @return array{
     *     total: array{meta: int, creditado: int, percentual: int},
     *     falta: int,
     *     fora_do_site: int,
     *     fora_do_site_ate: string|null,
     *     nome: string,
     *     ano: int,
     *     prazo: string,
     *     dias: int,
     *     encerrada: bool,
     *     meta_atingida: false,
     *     em_destaque: bool,
     *     lugares: array<int|string, mixed>
     * }
     */
    public function progresso(array $creditos): array
    {
        $meta = $this->campanha['metaCentavos'];
        $ofertas = $this->campanha['ofertasForaDoSite'];
        $foraDoSite = array_sum(array_column($ofertas, 'centavos'));
        $creditado = array_sum(array_column($creditos, 'centavos')) + $foraDoSite;

        // Só as datas contam: o último dia vale inteiro, no horário de Brasília
        $fuso = new DateTimeZone('America/Sao_Paulo');
        $hoje = new DateTimeImmutable(($this->relogio)()->setTimezone($fuso)->format('Y-m-d'), $fuso);
        $dias = (int) $hoje->diff(new DateTimeImmutable($this->campanha['prazo'], $fuso))->format('%r%a');

        return [
            'total' => [
                'meta' => $meta,
                'creditado' => $creditado,
                'percentual' => min(100, intdiv($creditado * 100, $meta)),
            ],
            'falta' => max(0, $meta - $creditado),
            'fora_do_site' => $foraDoSite,
            'fora_do_site_ate' => $ofertas === [] ? null : $ofertas[array_key_last($ofertas)]['data'],
            'nome' => self::NOMES[$this->tipo],
            'ano' => $this->ano,
            'prazo' => $this->campanha['prazo'],
            'dias' => max(0, $dias),
            'encerrada' => $dias < 0,
            // Nas outras campanhas, este campo fecha o formulário. Aqui, quem fecha é o prazo
            'meta_atingida' => false,
            'em_destaque' => $dias >= 0 && $hoje->format('Y-m-d') >= ($this->campanha['destaqueDesde'] ?? ''),
            // Cidades nas estaduais, e países por continente nas mundiais
            'lugares' => $this->campanha['cidades'] ?? $this->campanha['continentes'],
        ];
    }

    private function exigirDestino(string $tipo, string $id): void
    {
        if (!$this->destinoExiste($tipo, $id)) {
            throw new InvalidArgumentException("Destino de doação inexistente: {$tipo}/{$id}.");
        }
    }
}
