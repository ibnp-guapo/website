<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\RateioMissoes;

/**
 * Página da campanha anual de Missões Estaduais (Spec 30).
 */
final class MissoesEstaduaisController extends MissoesController
{
    protected const TIPO = RateioMissoes::ESTADUAIS;
    protected const ROTA = '/missoes-estaduais';
    protected const VIEW = 'pages.missoes-estaduais';

    protected function textosDoPix(): array
    {
        return [
            'nomeCampanha' => 'Missões Estaduais',
            'descricaoPix' => 'QR Code e código PIX da sua oferta para Missões Estaduais.',
            'textoCompartilhar' => 'Eu ofertei para Missões Estaduais com a IBNP Guapó. Ajude a sustentar missionários e a plantar igrejas em Goiás: https://ibnpguapo.org.br/missoes-estaduais',
        ];
    }
}
