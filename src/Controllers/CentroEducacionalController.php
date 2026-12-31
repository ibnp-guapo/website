<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AsaasClient;
use App\Services\BladeViewRenderer;
use App\Services\CobrancaCampanhaService;
use App\Services\DoacaoCampanhaService;
use App\Services\LimiteDoacoes;
use RuntimeException;

/**
 * Página da campanha de arrecadação do Centro Educacional (Spec 27, seção 6).
 * Os métodos devolvem o status HTTP aplicado.
 */
final class CentroEducacionalController
{
    /** Valor em reais => o que ele compra pelos preços da matriz, já sem a tarifa pública do PIX */
    public const VALORES_SUGERIDOS = [
        10 => '1,5 kg de rejunte',
        20 => '1,5 litro de selador',
        50 => '1 saco de argamassa',
        100 => '3 litros de tinta',
        680 => '1 porta completa',
    ];
    public const VALOR_INICIAL = '50';

    private const ROTA = '/centro-educacional';
    private const ERRO_INDISPONIVEL = 'A campanha está indisponível no momento. Tente novamente em alguns minutos.';

    private AsaasClient $asaas;
    private DoacaoCampanhaService $doacoes;
    private CobrancaCampanhaService $cobrancas;
    private BladeViewRenderer $renderer;

    public function __construct(
        ?AsaasClient $asaas = null,
        ?DoacaoCampanhaService $doacoes = null,
        ?BladeViewRenderer $renderer = null,
        ?LimiteDoacoes $limite = null
    ) {
        $baseDir = dirname(__DIR__, 2);
        $this->asaas = $asaas ?? new AsaasClient();
        $this->doacoes = $doacoes ?? new DoacaoCampanhaService();
        $this->cobrancas = new CobrancaCampanhaService(
            $this->asaas,
            $this->doacoes,
            limite: $limite ?? new LimiteDoacoes()
        );
        $this->renderer = $renderer ?? new BladeViewRenderer(
            "{$baseDir}/views",
            "{$baseDir}/storage/cache/views"
        );
    }

    public function index(): int
    {
        return $this->mostrarCampanha(200);
    }

    /**
     * Cria a cobrança e redireciona para a página do PIX, para que recarregar não gere outra.
     *
     * @param array<string, mixed> $post
     */
    public function doar(array $post): int
    {
        if (!$this->asaas->configurado()) {
            return $this->mostrarCampanha(503);
        }

        $campos = [];
        foreach (['destino', 'valor', 'email', 'cpf_cnpj', 'nome', 'site'] as $campo) {
            $campos[$campo] = is_string($post[$campo] ?? null) ? trim($post[$campo]) : '';
        }
        // O CPF/CNPJ não volta preenchido
        $old = array_diff_key($campos, ['cpf_cnpj' => true, 'site' => true]);

        // Campo invisível para pessoas: só robôs preenchem
        if ($campos['site'] !== '') {
            return $this->mostrarCampanha(422, ['geral' => 'Não foi possível enviar o formulário. Tente novamente.'], $old);
        }

        [$tipo, $id] = array_pad(explode(':', $campos['destino'], 2), 2, '');
        $centavos = self::centavos($campos['valor']);

        try {
            $resultado = $this->cobrancas->criarDoacaoPix(
                $tipo,
                $id,
                $centavos ?? 0,
                $campos['email'],
                $campos['cpf_cnpj'],
                mb_substr($campos['nome'], 0, 100),
                LimiteDoacoes::visitante($_SERVER)
            );
        } catch (RuntimeException) {
            return $this->mostrarCampanha(503, ['geral' => self::ERRO_INDISPONIVEL], $old);
        }

        if ($resultado['sucesso']) {
            $this->cabecalho('Cache-Control: no-store');
            $this->cabecalho('Location: ' . self::ROTA . '/pix/' . $resultado['doacao']['id']);
            http_response_code(303);

            return 303;
        }

        $erros = $resultado['erros'];
        if ($centavos === null && isset($erros['valor'])) {
            $erros['valor'] = 'Informe o valor em reais, por exemplo 50 ou 50,00.';
        }

        $status = match (true) {
            $resultado['limite_excedido'] ?? false => 429,
            isset($erros['geral']) => 503,
            default => 422,
        };

        return $this->mostrarCampanha($status, $erros, $old);
    }

    /**
     * QR Code e copia-e-cola de uma doação pendente, ou a situação dela se já foi paga.
     */
    public function pix(string $id): int
    {
        try {
            $doacao = $this->doacoes->buscar($id);
        } catch (RuntimeException) {
            return $this->mostrarCampanha(503);
        }

        if ($doacao === null) {
            return $this->responder(404, 'pages.404', ['currentRoute' => null]);
        }

        $pendente = $doacao['estado'] === DoacaoCampanhaService::PENDENTE;
        $qrCode = $pendente && $this->asaas->configurado()
            ? ($this->cobrancas->obterQrCode($doacao['asaas_payment_id'])['qr_code'] ?? null)
            : null;

        return $this->responder(200, 'pages.centro-educacional-pix', [
            'currentRoute' => null, // noindex
            'id' => $id,
            'estado' => $doacao['estado'],
            'valor' => self::reais($doacao['valor_centavos']),
            'qrCode' => $qrCode,
            'validade' => self::dataBr($qrCode['expirationDate'] ?? ''),
            'ambienteDeTeste' => $this->asaas->ambienteDeTeste(),
        ]);
    }

    /**
     * Converte "50", "50,00", "50.00" ou "1.000,00" em centavos, sem ponto flutuante.
     */
    public static function centavos(string $valor): ?int
    {
        $limpo = preg_replace('/^R\$\s*|\s+/u', '', trim($valor)) ?? '';

        if (preg_match('/^(\d{1,6}|\d{1,3}(?:\.\d{3}){1,2})(?:,(\d{1,2}))?$/', $limpo, $partes) !== 1
            && preg_match('/^(\d{1,6})\.(\d{2})$/', $limpo, $partes) !== 1) {
            return null;
        }

        return (int) str_replace('.', '', $partes[1]) * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    public static function reais(int $centavos): string
    {
        return 'R$ ' . number_format(intdiv($centavos, 100), 0, ',', '.') . ',' . sprintf('%02d', $centavos % 100);
    }

    /**
     * @param array<string, string> $erros
     * @param array<string, string> $old
     */
    private function mostrarCampanha(int $status, array $erros = [], array $old = []): int
    {
        try {
            $progresso = $this->doacoes->progresso();
        } catch (RuntimeException) {
            $progresso = null;
            $status = 503;
            $erros = [];
        }

        $configurado = $this->asaas->configurado();
        $teste = $configurado && $this->asaas->ambienteDeTeste();

        $situacao = match (true) {
            $progresso === null => 'indisponivel',
            $progresso['meta_atingida'] => 'meta_atingida',
            !$configurado => 'em_breve',
            default => 'aberta',
        };

        if ($situacao === 'meta_atingida') {
            $status = 200;
        }

        return $this->responder($status, 'pages.centro-educacional', [
            // Sem rota, o layout marca a página como noindex
            'currentRoute' => $configurado && !$teste && $status === 200 ? self::ROTA : null,
            'progresso' => $progresso,
            'proxima' => $progresso === null ? null : self::proximaSala($progresso['salas']),
            'valorInicial' => self::VALOR_INICIAL,
            'situacao' => $situacao,
            'ambienteDeTeste' => $teste,
            'valoresSugeridos' => self::VALORES_SUGERIDOS,
            'erros' => $situacao === 'aberta' ? $erros : [],
            'old' => $old,
        ]);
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

    /**
     * @param array<string, mixed> $dados
     */
    private function responder(int $status, string $view, array $dados): int
    {
        $html = $this->renderer->render($view, $dados + ['reais' => self::reais(...)]);

        http_response_code($status);
        $this->cabecalho('Content-Type: text/html; charset=utf-8');
        $this->cabecalho('Cache-Control: no-store');
        echo $html;

        return $status;
    }

    private function cabecalho(string $linha): void
    {
        if (!headers_sent()) {
            header($linha);
        }
    }

    private static function dataBr(string $data): ?string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $p) === 1 ? "{$p[3]}/{$p[2]}/{$p[1]}" : null;
    }
}
