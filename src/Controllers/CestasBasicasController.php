<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AsaasClient;
use App\Services\BladeViewRenderer;
use App\Services\CobrancaCampanhaService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use App\Services\RateioCestas;

/**
 * Página da campanha contínua de cestas básicas (Spec 28).
 */
final class CestasBasicasController extends CampanhaController
{
    /** Valor em reais => o que ele faz. 67 e 134 cobrem a tarifa pública do PIX (R$ 1,99) */
    public const VALORES_SUGERIDOS = [
        10 => 'Ajuda em uma cesta',
        20 => 'Ajuda em uma cesta',
        67 => '1 cesta completa',
        134 => '2 cestas completas',
    ];
    public const VALOR_INICIAL = '67';

    protected const ROTA = '/cestas-basicas';
    protected const VIEW = 'pages.cestas-basicas';
    protected const DESTINO_PADRAO = RateioCestas::DESTINO . ':' . RateioCestas::DESTINO;

    public function __construct(
        ?AsaasClient $asaas = null,
        ?DoacaoCampanhaService $doacoes = null,
        ?BladeViewRenderer $renderer = null,
        ?LimiteDoacoes $limite = null
    ) {
        $asaas ??= new AsaasClient();
        $doacoes ??= DoacaoCampanhaService::cestasBasicas();
        parent::__construct(
            $asaas,
            $doacoes,
            new CobrancaCampanhaService(
                $asaas,
                $doacoes,
                RateioCestas::carregar(),
                limite: $limite ?? new LimiteDoacoes(),
                descricao: 'Doação para a campanha: %s',
                prefixo: 'cestas',
                nomePadrao: 'Doador das Cestas Básicas'
            ),
            $renderer
        );
    }

    protected function dadosDaPagina(?array $progresso): array
    {
        return [
            'valorInicial' => self::VALOR_INICIAL,
            'valoresSugeridos' => self::VALORES_SUGERIDOS,
        ];
    }

    protected function textosDoPix(): array
    {
        return [
            'nomeCampanha' => 'Cestas Básicas',
            'descricaoPix' => 'QR Code e código PIX da sua doação para a compra de cestas básicas.',
            'textoCompartilhar' => 'Eu ajudei na campanha de cestas básicas da IBNP Guapó, para famílias cadastradas no CRAS. Ajude também: https://ibnpguapo.org.br/cestas-basicas',
        ];
    }
}
