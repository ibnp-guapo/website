<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\RateioMissoes;

/**
 * Página da campanha anual de Missões Mundiais (Spec 30).
 */
final class MissoesMundiaisController extends MissoesController
{
    protected const TIPO = RateioMissoes::MUNDIAIS;
    protected const ROTA = '/missoes-mundiais';
    protected const VIEW = 'pages.missoes-mundiais';

    protected function textosDoPix(): array
    {
        return [
            'nomeCampanha' => 'Missões Mundiais',
            'descricaoPix' => 'QR Code e código PIX da sua oferta para Missões Mundiais.',
            'textoCompartilhar' => 'Eu ofertei para Missões Mundiais com a IBNP Guapó. Ajude a manter missionários brasileiros em outros países: https://ibnpguapo.org.br/missoes-mundiais',
        ];
    }
}
