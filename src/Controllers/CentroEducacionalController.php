<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AsaasClient;
use App\Services\BladeViewRenderer;
use App\Services\CobrancaCampanhaService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;

/**
 * Página da campanha de arrecadação do Centro Educacional (Spec 27, seção 6).
 */
final class CentroEducacionalController extends CampanhaController
{
    /** Valor em reais => o que ele compra pelos preços da matriz, já sem a tarifa pública do PIX */
    public const VALORES_SUGERIDOS = [
        10 => '1,5 kg de rejunte',
        20 => '1,5 litro de selador',
        50 => '1 saco de argamassa',
        100 => '3 litros de tinta',
        1180 => '1 porta de alumínio',
    ];
    public const VALOR_INICIAL = '50';

    protected const ROTA = '/centro-educacional';
    protected const VIEW = 'pages.centro-educacional';

    public function __construct(
        ?AsaasClient $asaas = null,
        ?DoacaoCampanhaService $doacoes = null,
        ?BladeViewRenderer $renderer = null,
        ?LimiteDoacoes $limite = null
    ) {
        $asaas ??= new AsaasClient();
        $doacoes ??= new DoacaoCampanhaService();
        parent::__construct(
            $asaas,
            $doacoes,
            new CobrancaCampanhaService($asaas, $doacoes, limite: $limite ?? new LimiteDoacoes()),
            $renderer
        );
    }

    protected function dadosDaPagina(?array $progresso): array
    {
        return [
            'proxima' => $progresso === null ? null : self::proximaSala($progresso['salas']),
            'valorInicial' => self::VALOR_INICIAL,
            'valoresSugeridos' => self::VALORES_SUGERIDOS,
        ];
    }

    protected function textosDoPix(): array
    {
        return [
            'nomeCampanha' => 'Centro Educacional',
            'descricaoPix' => 'QR Code e código PIX da sua doação para terminar as salas do Centro Educacional.',
            'textoCompartilhar' => 'Eu ajudei a terminar o Centro Educacional da IBNP Guapó. Veja como as salas vão ficar e ajude também: https://ibnpguapo.org.br/centro-educacional',
        ];
    }

    /**
     * Primeira sala incompleta na ordem canônica: destino sugerido a quem não quer escolher.
     *
     * @param array<string, array{nome: string, meta: int, creditado: int, percentual: int}> $salas
     * @return array{id: string, nome: string, falta: int}|null
     */
    private static function proximaSala(array $salas): ?array
    {
        foreach ($salas as $id => $sala) {
            if ($sala['creditado'] < $sala['meta']) {
                return ['id' => $id, 'nome' => $sala['nome'], 'falta' => $sala['meta'] - $sala['creditado']];
            }
        }

        return null;
    }
}
