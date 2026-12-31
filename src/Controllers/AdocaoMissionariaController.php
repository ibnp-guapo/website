<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AsaasApiException;
use App\Services\AdocaoService;
use App\Services\AsaasClient;
use App\Services\BladeViewRenderer;
use App\Services\CobrancaAdocaoService;
use App\Services\LimiteDoacoes;
use RuntimeException;

/**
 * Página da adoção missionária, com doação mensal (Spec 29). Os métodos devolvem o status HTTP aplicado.
 */
final class AdocaoMissionariaController
{
    use RespondePagina;

    /** Valor mensal em reais => texto do botão */
    public const VALORES_SUGERIDOS = [
        50 => 'por mês',
        100 => 'por mês',
        300 => 'por mês',
        500 => 'por mês',
    ];
    public const VALOR_INICIAL = '100';
    private const ROTA = '/adocao-missionaria';
    private const SITE = 'https://ibnpguapo.org.br';

    private readonly AsaasClient $asaas;
    private readonly AdocaoService $adocoes;
    private readonly CobrancaAdocaoService $cobrancas;

    public function __construct(
        ?AsaasClient $asaas = null,
        ?AdocaoService $adocoes = null,
        ?BladeViewRenderer $renderer = null,
        ?LimiteDoacoes $limite = null
    ) {
        $baseDir = dirname(__DIR__, 2);
        $this->renderer = $renderer ?? new BladeViewRenderer("{$baseDir}/views", "{$baseDir}/storage/cache/views");
        $this->asaas = $asaas ?? new AsaasClient();
        $this->adocoes = $adocoes ?? new AdocaoService();
        $this->cobrancas = new CobrancaAdocaoService($this->asaas, $this->adocoes, $limite ?? new LimiteDoacoes(), self::SITE . self::ROTA);
    }

    public function index(): int
    {
        return $this->mostrar(200);
    }

    /**
     * Cria a doação mensal. No cartão, segue para a página do Asaas; nas outras formas, para a situação da adoção.
     *
     * @param array<string, mixed> $post
     */
    public function adotar(array $post): int
    {
        if (!$this->asaas->configurado()) {
            return $this->mostrar(503);
        }

        $campos = [];
        foreach (['forma', 'valor', 'email', 'cpf_cnpj', 'nome', 'site'] as $campo) {
            $campos[$campo] = is_string($post[$campo] ?? null) ? trim($post[$campo]) : '';
        }
        // O CPF/CNPJ não volta preenchido
        $old = array_diff_key($campos, ['cpf_cnpj' => true, 'site' => true]);

        // Campo invisível para pessoas: só robôs preenchem
        if ($campos['site'] !== '') {
            return $this->mostrar(422, ['geral' => 'Não foi possível enviar o formulário. Tente novamente.'], $old);
        }

        $centavos = CampanhaController::centavos($campos['valor']);
        try {
            $resultado = $this->cobrancas->criar(
                $campos['forma'],
                $centavos ?? 0,
                $campos['email'],
                $campos['cpf_cnpj'],
                mb_substr($campos['nome'], 0, 100),
                LimiteDoacoes::visitante($_SERVER)
            );
        } catch (RuntimeException) {
            return $this->mostrar(503, ['geral' => 'A página está indisponível no momento. Tente novamente em alguns minutos.'], $old);
        }

        if ($resultado['erros'] !== []) {
            if ($centavos === null && isset($resultado['erros']['valor'])) {
                $resultado['erros']['valor'] = 'Informe o valor em reais, por exemplo 100 ou 100,00.';
            }

            return $this->mostrar($resultado['status'], $resultado['erros'], $old);
        }

        $this->cabecalho('Cache-Control: no-store');
        $this->cabecalho('Location: ' . ($resultado['link'] ?? self::ROTA . '/' . $resultado['id']));
        http_response_code(303);

        return 303;
    }

    /**
     * Situação de uma adoção: o que falta pagar no primeiro mês ou o agradecimento.
     */
    public function situacao(string $id): int
    {
        try {
            $adocao = $this->adocoes->buscar($id);
        } catch (RuntimeException) {
            return $this->mostrar(503);
        }
        if ($adocao === null) {
            return $this->responder(404, 'pages.404', ['currentRoute' => null]);
        }

        $situacao = AdocaoService::situacao($adocao);
        $dados = $this->consultarAsaas($adocao, $situacao);

        return $this->responder(200, 'pages.adocao-situacao', $dados + [
            'currentRoute' => null, // noindex
            'rota' => self::ROTA,
            'id' => $id,
            'situacao' => $situacao,
            'forma' => $adocao['forma'],
            'valor' => CampanhaController::reais($adocao['valor_centavos']),
            'ambienteDeTeste' => $this->asaas->ambienteDeTeste(),
            // Só o primeiro mês, já aprovado, conta como conversão. O transaction_id evita contar de novo
            'conversao' => $situacao === 'aprovada' && !$this->asaas->ambienteDeTeste()
                ? ['send_to' => CampanhaController::CONVERSAO_ADS, 'value' => $adocao['valor_centavos'] / 100, 'currency' => 'BRL', 'transaction_id' => $id]
                : null,
        ]);
    }

    /**
     * Situação em JSON, para a página perceber sozinha o pagamento. Não chama o Asaas.
     */
    public function consulta(string $id): int
    {
        try {
            $adocao = $this->adocoes->buscar($id);
            $status = $adocao === null ? 404 : 200;
        } catch (RuntimeException) {
            $adocao = null;
            $status = 503;
        }

        http_response_code($status);
        $this->cabecalho('Content-Type: application/json; charset=utf-8');
        $this->cabecalho('Cache-Control: no-store');
        echo json_encode(['pendente' => $adocao === null ? null : AdocaoService::situacao($adocao) === 'pendente']);

        return $status;
    }

    /**
     * QR Code do Pix Automático, link da primeira cobrança e resposta do banco. Falha do Asaas deixa tudo vazio.
     *
     * @param array<string, mixed> $adocao
     * @return array{qrCode: array<string, string>|null, linkCobranca: string|null, autorizacao: string}
     */
    private function consultarAsaas(array $adocao, string $situacao): array
    {
        $dados = ['qrCode' => null, 'linkCobranca' => null, 'autorizacao' => ''];
        if ($adocao['asaas_ref'] === null || !$this->asaas->configurado()) {
            return $dados;
        }

        try {
            if ($adocao['forma'] === AdocaoService::PIX_AUTOMATICO) {
                $autorizacao = $this->asaas->obterAutorizacaoPix($adocao['asaas_ref']);
                $dados['autorizacao'] = $autorizacao['status'];
                $dados['qrCode'] = $situacao === 'pendente' && $autorizacao['status'] === 'CREATED' ? $autorizacao['qr_code'] : null;
            } elseif ($adocao['forma'] === AdocaoService::MENSAL && $situacao === 'pendente') {
                $dados['linkCobranca'] = $this->asaas->linkDaPrimeiraCobranca($adocao['asaas_ref']);
            }
        } catch (AsaasApiException) {
        }

        return $dados;
    }

    /**
     * @param array<string, string> $erros
     * @param array<string, string> $old
     */
    private function mostrar(int $status, array $erros = [], array $old = []): int
    {
        try {
            $progresso = $this->adocoes->progresso();
        } catch (RuntimeException) {
            $progresso = null;
            $status = 503;
        }

        $configurado = $this->asaas->configurado();
        $teste = $configurado && $this->asaas->ambienteDeTeste();
        $situacao = match (true) {
            $progresso === null => 'indisponivel',
            !$configurado => 'em_breve',
            default => 'aberta',
        };

        return $this->responder($status, 'pages.adocao-missionaria', [
            // Sem rota, o layout marca a página como noindex
            'currentRoute' => $configurado && !$teste && $status === 200 ? self::ROTA : null,
            'progresso' => $progresso,
            'situacao' => $situacao,
            'formas' => $this->adocoes->formas(),
            'ambienteDeTeste' => $teste,
            'erros' => $situacao === 'aberta' ? $erros : [],
            'old' => $old,
            'valorInicial' => self::VALOR_INICIAL,
            'valoresSugeridos' => self::VALORES_SUGERIDOS,
        ]);
    }
}
