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
 * O que é comum às páginas de campanha: situação, formulário, cobrança e página do PIX (Specs 27 e 28).
 * Os métodos devolvem o status HTTP aplicado.
 */
abstract class CampanhaController
{
    protected const ROTA = '';
    protected const VIEW = '';
    /** Usado quando o formulário não pede destino, no formato "tipo:id" */
    protected const DESTINO_PADRAO = '';

    /** Ação "Doação" do Google Ads (AW-.../rótulo). Vazia, nada é enviado */
    private const CONVERSAO_ADS = 'AW-18472451188/UOgUCNKm-dgdEPT4rOhE';

    private const ERRO_INDISPONIVEL = 'A campanha está indisponível no momento. Tente novamente em alguns minutos.';

    private BladeViewRenderer $renderer;

    public function __construct(
        private readonly AsaasClient $asaas,
        private readonly DoacaoCampanhaService $doacoes,
        private readonly CobrancaCampanhaService $cobrancas,
        ?BladeViewRenderer $renderer = null
    ) {
        $baseDir = dirname(__DIR__, 2);
        $this->renderer = $renderer ?? new BladeViewRenderer("{$baseDir}/views", "{$baseDir}/storage/cache/views");
    }

    /**
     * Dados que só a página desta campanha usa.
     *
     * @param array<string, mixed>|null $progresso null se o arquivo de doações estiver ilegível
     * @return array<string, mixed>
     */
    abstract protected function dadosDaPagina(?array $progresso): array;

    /**
     * @return array{nomeCampanha: string, descricaoPix: string, textoCompartilhar: string}
     */
    abstract protected function textosDoPix(): array;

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

        [$tipo, $id] = array_pad(explode(':', $campos['destino'] ?: static::DESTINO_PADRAO, 2), 2, '');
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
            $this->cabecalho('Location: ' . static::ROTA . '/pix/' . $resultado['doacao']['id']);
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

        return $this->responder(200, 'pages.campanha-pix', [
            'rota' => static::ROTA,
            'currentRoute' => null, // noindex
            'id' => $id,
            'estado' => $doacao['estado'],
            'valor' => self::reais($doacao['valor_centavos']),
            'qrCode' => $qrCode,
            'validade' => self::dataBr($qrCode['expirationDate'] ?? ''),
            'ambienteDeTeste' => $this->asaas->ambienteDeTeste(),
            // Só dinheiro que entrou de verdade conta como conversão
            'conversao' => $doacao['estado'] === DoacaoCampanhaService::RECEBIDA && !$this->asaas->ambienteDeTeste()
                ? ['send_to' => self::CONVERSAO_ADS, 'value' => $doacao['valor_centavos'] / 100, 'currency' => 'BRL', 'transaction_id' => $id]
                : null,
        ] + $this->textosDoPix());
    }

    /**
     * Situação da doação em JSON, para a página do PIX perceber sozinha o pagamento. Não chama o Asaas.
     */
    public function situacao(string $id): int
    {
        try {
            $doacao = $this->doacoes->buscar($id);
            $status = $doacao === null ? 404 : 200;
        } catch (RuntimeException) {
            $doacao = null;
            $status = 503;
        }

        http_response_code($status);
        $this->cabecalho('Content-Type: application/json; charset=utf-8');
        $this->cabecalho('Cache-Control: no-store');
        echo json_encode(['pendente' => $doacao === null ? null : $doacao['estado'] === DoacaoCampanhaService::PENDENTE]);

        return $status;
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

        return $this->responder($status, static::VIEW, [
            // Sem rota, o layout marca a página como noindex
            'currentRoute' => $configurado && !$teste && $status === 200 ? static::ROTA : null,
            'progresso' => $progresso,
            'situacao' => $situacao,
            'ambienteDeTeste' => $teste,
            'erros' => $situacao === 'aberta' ? $erros : [],
            'old' => $old,
        ] + $this->dadosDaPagina($progresso));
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
