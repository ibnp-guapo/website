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
 * Página da campanha anual de Missões Estaduais (Spec 30).
 */
final class MissoesEstaduaisController extends CampanhaController
{
    public const VALORES = [20, 50, 100, 200];
    public const VALOR_INICIAL = '50';
    /** Tarifa pública do PIX no Asaas, só para a conta mostrada nos botões */
    private const TARIFA_CENTAVOS = 199;

    protected const ROTA = '/missoes-estaduais';
    protected const VIEW = 'pages.missoes-estaduais';
    protected const DESTINO_PADRAO = RateioMissoes::DESTINO . ':' . RateioMissoes::DESTINO;

    public function __construct(
        ?AsaasClient $asaas = null,
        ?DoacaoCampanhaService $doacoes = null,
        ?BladeViewRenderer $renderer = null,
        ?LimiteDoacoes $limite = null
    ) {
        $asaas ??= new AsaasClient();
        $doacoes ??= DoacaoCampanhaService::missoesEstaduais();
        parent::__construct(
            $asaas,
            $doacoes,
            new CobrancaCampanhaService(
                $asaas,
                $doacoes,
                RateioMissoes::carregar(),
                limite: $limite ?? new LimiteDoacoes(),
                descricao: 'Oferta para %s',
                prefixo: 'missoes',
                nomePadrao: 'Doador de Missões Estaduais'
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
            'valorInicial' => self::VALOR_INICIAL,
            'valoresSugeridos' => $sugeridos,
        ];
    }

    protected function textosDoPix(): array
    {
        return [
            'nomeCampanha' => 'Missões Estaduais',
            'descricaoPix' => 'QR Code e código PIX da sua oferta para Missões Estaduais.',
            'textoCompartilhar' => 'Eu ofertei para Missões Estaduais com a IBNP Guapó. Ajude a sustentar missionários e a plantar igrejas em Goiás: https://ibnpguapo.org.br/missoes-estaduais',
        ];
    }
}
