<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AsaasApiException;
use DateTimeImmutable;

/**
 * Orquestra a criação de cobranças PIX das campanhas (Spec 27, seções 5, 6, 7 e 9, e Spec 28).
 *
 * As chamadas ao Asaas acontecem sempre fora da trava de arquivo.
 * Nenhum dado pessoal do doador (nome, e-mail, CPF/CNPJ) é gravado no site.
 */
final class CobrancaCampanhaService
{
    public const VALOR_MINIMO_CENTAVOS = 1000;

    private AsaasClient $asaas;
    private DoacaoCampanhaService $doacoes;
    private Rateio $rateio;

    private ?LimiteDoacoes $limite;

    /** @var callable(): string */
    private $geradorId;

    /** @var callable(): DateTimeImmutable */
    private $relogio;

    /**
     * @param (callable(): string)|null $geradorId
     * @param (callable(): DateTimeImmutable)|null $relogio
     */
    public function __construct(
        ?AsaasClient $asaas = null,
        ?DoacaoCampanhaService $doacoes = null,
        ?Rateio $rateio = null,
        ?callable $geradorId = null,
        ?callable $relogio = null,
        ?LimiteDoacoes $limite = null,
        private readonly string $descricao = 'Doação para o Centro Educacional: %s',
        private readonly string $prefixo = 'centro',
        private readonly string $nomePadrao = AsaasClient::NOME_PADRAO_DOADOR
    ) {
        $this->limite = $limite;
        $this->rateio = $rateio ?? RateioCampanha::carregar();
        $this->doacoes = $doacoes ?? new DoacaoCampanhaService(null, $this->rateio);
        $this->asaas = $asaas ?? new AsaasClient();
        $this->geradorId = $geradorId ?? static fn (): string => bin2hex(random_bytes(8));
        $this->relogio = $relogio ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now');
    }

    /**
     * Valida os dados, cria customer e cobrança PIX no Asaas, registra a doação como pendente
     * e obtém o QR Code. Falha na API não registra crédito nem altera as barras.
     *
     * @return array{
     *     sucesso: bool,
     *     erros: array<string, string>,
     *     limite_excedido?: bool,
     *     doacao?: array<string, mixed>,
     *     qr_code?: array{encodedImage: string, payload: string, expirationDate: string}|null,
     *     qr_indisponivel?: bool
     * }
     */
    public function criarDoacaoPix(
        string $tipoDestino,
        string $idDestino,
        int $valorCentavos,
        string $email,
        string $cpfCnpj,
        ?string $nome = null,
        string $visitante = ''
    ): array {
        $progresso = $this->doacoes->progresso();
        if ($progresso['meta_atingida'] || ($progresso['encerrada'] ?? false)) {
            return [
                'sucesso' => false,
                'erros' => ['geral' => $progresso['meta_atingida']
                    ? 'A meta desta campanha já foi atingida. Não estamos gerando novos PIX.'
                    : 'O prazo desta campanha terminou. Não estamos gerando novos PIX.'],
            ];
        }

        $erros = $this->validar($tipoDestino, $idDestino, $valorCentavos, $email, $cpfCnpj);
        if ($erros !== []) {
            return [
                'sucesso' => false,
                'erros' => $erros,
            ];
        }

        // Depois da validação, para que erro de digitação não conte como pedido
        if ($this->limite !== null && !$this->limite->permitir($visitante)) {
            return [
                'sucesso' => false,
                'limite_excedido' => true,
                'erros' => ['geral' => 'Muitos pedidos de PIX em pouco tempo. Tente de novo daqui a uma hora.'],
            ];
        }

        $idDoacao = ($this->geradorId)();
        $nomeDestino = $this->rateio->nomeDestino($tipoDestino, $idDestino);
        $descricao = sprintf($this->descricao, $nomeDestino);
        $referenciaExterna = "{$this->prefixo}-{$idDoacao}";

        try {
            $customerId = $this->asaas->criarCustomer($email, $cpfCnpj, trim((string) $nome) !== '' ? $nome : $this->nomePadrao);
            $cobranca = $this->asaas->criarCobrancaPix(
                $customerId,
                $valorCentavos,
                $descricao,
                $referenciaExterna,
                ($this->relogio)()
            );
        } catch (AsaasApiException) {
            return [
                'sucesso' => false,
                'erros' => ['geral' => 'Não foi possível gerar a cobrança PIX no momento. Nenhuma doação foi registrada; tente novamente em instantes.'],
            ];
        }

        $doacao = $this->doacoes->registrarPendente(
            $idDoacao,
            $tipoDestino,
            $idDestino,
            $valorCentavos,
            $customerId,
            $cobranca['id']
        );

        try {
            $qrCode = $this->asaas->obterQrCodePix($cobranca['id']);
        } catch (AsaasApiException) {
            // Spec 27, seção 9.2: cobrança criada fica pendente e permite tentar obter o QR novamente
            return [
                'sucesso' => true,
                'erros' => [],
                'doacao' => $doacao,
                'qr_code' => null,
                'qr_indisponivel' => true,
            ];
        }

        return [
            'sucesso' => true,
            'erros' => [],
            'doacao' => $doacao,
            'qr_code' => $qrCode,
            'qr_indisponivel' => false,
        ];
    }

    /**
     * Reconsulta o QR Code de uma cobrança pendente da campanha, sem gerar nova cobrança.
     *
     * @return array{
     *     sucesso: bool,
     *     erros: array<string, string>,
     *     qr_code?: array{encodedImage: string, payload: string, expirationDate: string}
     * }
     */
    public function obterQrCode(string $asaasPaymentId): array
    {
        $idLimpo = trim($asaasPaymentId);
        if ($idLimpo === '' || !$this->doacoes->existeCobrancaPendente($idLimpo)) {
            return [
                'sucesso' => false,
                'erros' => ['geral' => 'Cobrança PIX pendente não encontrada nesta campanha.'],
            ];
        }

        try {
            $qrCode = $this->asaas->obterQrCodePix($idLimpo);
        } catch (AsaasApiException) {
            return [
                'sucesso' => false,
                'erros' => ['geral' => 'Não foi possível carregar o QR Code PIX agora. Tente novamente em instantes.'],
            ];
        }

        return [
            'sucesso' => true,
            'erros' => [],
            'qr_code' => $qrCode,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validar(
        string $tipoDestino,
        string $idDestino,
        int $valorCentavos,
        string $email,
        string $cpfCnpj
    ): array {
        $erros = [];

        if (!$this->rateio->destinoExiste($tipoDestino, $idDestino)) {
            $erros['destino'] = 'Escolha um material ou sala válido para a doação.';
        }

        if ($valorCentavos < self::VALOR_MINIMO_CENTAVOS) {
            $erros['valor'] = 'O valor mínimo da doação é R$ 10,00.';
        }

        if (filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            $erros['email'] = 'Informe um endereço de e-mail válido.';
        }

        if (!self::cpfOuCnpjValido($cpfCnpj)) {
            $erros['cpf_cnpj'] = 'Informe um CPF ou CNPJ válido.';
        }

        return $erros;
    }

    public static function cpfOuCnpjValido(string $valor): bool
    {
        $digitos = preg_replace('/\D+/', '', $valor) ?? '';

        return match (strlen($digitos)) {
            11 => self::cpfValido($digitos),
            14 => self::cnpjValido($digitos),
            default => false,
        };
    }

    private static function cpfValido(string $cpf): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += ((int) $cpf[$i]) * (($t + 1) - $i);
            }
            $digito = (($soma * 10) % 11) % 10;
            if ((int) $cpf[$t] !== $digito) {
                return false;
            }
        }

        return true;
    }

    private static function cnpjValido(string $cnpj): bool
    {
        if (preg_match('/^(\d)\1{13}$/', $cnpj) === 1) {
            return false;
        }

        $pesos1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $pesos2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        foreach ([12 => $pesos1, 13 => $pesos2] as $pos => $pesos) {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += ((int) $cnpj[$i]) * $peso;
            }
            $resto = $soma % 11;
            $digito = $resto < 2 ? 0 : 11 - $resto;
            if ((int) $cnpj[$pos] !== $digito) {
                return false;
            }
        }

        return true;
    }
}
