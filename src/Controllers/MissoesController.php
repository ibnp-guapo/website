<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AsaasClient;
use App\Services\BladeViewRenderer;
use App\Services\CobrancaCampanhaService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use App\Services\RateioMissoes;

/**
 * O que é comum às campanhas anuais de Missões Estaduais e Mundiais (Spec 30).
 */
abstract class MissoesController extends CampanhaController
{
    public const VALORES = [20, 50, 100, 200];
    public const VALOR_INICIAL = '50';
    /** Tarifa pública do PIX no Asaas, só para a conta mostrada nos botões */
    private const TARIFA_CENTAVOS = 199;

    /** RateioMissoes::ESTADUAIS ou RateioMissoes::MUNDIAIS */
    protected const TIPO = '';
    protected const DESTINO_PADRAO = RateioMissoes::DESTINO . ':' . RateioMissoes::DESTINO;

    public function __construct(
        ?AsaasClient $asaas = null,
        ?DoacaoCampanhaService $doacoes = null,
        ?BladeViewRenderer $renderer = null,
        ?LimiteDoacoes $limite = null
    ) {
        $asaas ??= new AsaasClient();
        $doacoes ??= DoacaoCampanhaService::missoes(static::TIPO);
        parent::__construct(
            $asaas,
            $doacoes,
            new CobrancaCampanhaService(
                $asaas,
                $doacoes,
                RateioMissoes::carregar(static::TIPO),
                limite: $limite ?? new LimiteDoacoes(),
                descricao: 'Oferta para %s',
                prefixo: RateioMissoes::PREFIXOS[static::TIPO],
                nomePadrao: 'Doador de ' . RateioMissoes::NOMES[static::TIPO]
            ),
            $renderer
        );
    }

    protected function dadosDaPagina(?array $progresso): array
    {
        $sugeridos = [];
        foreach ($progresso === null ? [] : self::VALORES as $valor) {
            $ofertas = (int) ceil($progresso['total']['meta'] / ($valor * 100 - self::TARIFA_CENTAVOS));
            $sugeridos[$valor] = "{$ofertas} ofertas assim completam a meta";
        }

        return [
            'rota' => static::ROTA,
            'nome' => RateioMissoes::NOMES[static::TIPO],
            'valorInicial' => self::VALOR_INICIAL,
            'valoresSugeridos' => $sugeridos,
        ];
    }
}
