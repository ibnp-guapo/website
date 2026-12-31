<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AsaasApiException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Valida o pedido de adoção e cria a doação mensal no Asaas, na forma escolhida (Spec 29).
 * As chamadas ao Asaas acontecem sempre fora da trava de arquivo.
 */
final class CobrancaAdocaoService
{
    public const VALOR_MINIMO_CENTAVOS = 2000;
    private const DESCRICAO = 'Adoção do Centro Educacional';
    private const NOME_PADRAO = 'Apoiador do Centro Educacional';

    /** @var callable(): DateTimeImmutable */
    private $relogio;

    /**
     * @param (callable(): DateTimeImmutable)|null $relogio
     */
    public function __construct(
        private readonly AsaasClient $asaas,
        private readonly AdocaoService $adocoes,
        private readonly LimiteDoacoes $limite,
        private readonly string $urlDaPagina,
        ?callable $relogio = null
    ) {
        $this->relogio = $relogio ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    }

    /**
     * @return array{erros: array<string, string>, status: int, id?: string, link?: string|null}
     *     link é a página do Asaas para digitar o cartão; nas outras formas, é null
     */
    public function criar(string $forma, int $valorCentavos, string $email, string $cpfCnpj, string $nome, string $visitante): array
    {
        $erros = [];
        if (!in_array($forma, $this->adocoes->formas(), true)) {
            $erros['forma'] = 'Escolha como quer doar todo mês.';
        }
        if ($valorCentavos < self::VALOR_MINIMO_CENTAVOS) {
            $erros['valor'] = 'O valor mínimo da adoção é R$ 20,00 por mês.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $erros['email'] = 'Informe um endereço de e-mail válido.';
        }
        if (!CobrancaCampanhaService::cpfOuCnpjValido($cpfCnpj)) {
            $erros['cpf_cnpj'] = 'Informe um CPF ou CNPJ válido.';
        }
        if ($erros !== []) {
            return ['erros' => $erros, 'status' => 422];
        }

        // Depois da validação, para que erro de digitação não conte como pedido
        if (!$this->limite->permitir($visitante)) {
            return ['erros' => ['geral' => 'Muitos pedidos em pouco tempo. Tente de novo daqui a uma hora.'], 'status' => 429];
        }

        $id = bin2hex(random_bytes(8));
        $referencia = AdocaoService::referencia($id);
        $hoje = ($this->relogio)();
        $link = null;

        try {
            $cliente = $this->asaas->criarCustomer($email, $cpfCnpj, $nome !== '' ? $nome : self::NOME_PADRAO);
            // Antes da cobrança: se a gravação falhar, ninguém recebe cobrança que o site desconhece
            $this->adocoes->registrar($id, $forma, $valorCentavos, $cliente);

            if ($forma === AdocaoService::CARTAO) {
                ['id' => $ref, 'link' => $link] = $this->asaas->criarCheckoutMensal(
                    $cliente,
                    $valorCentavos,
                    self::DESCRICAO,
                    $referencia,
                    $hoje,
                    "{$this->urlDaPagina}/{$id}",
                    $this->urlDaPagina
                );
            } elseif ($forma === AdocaoService::PIX_AUTOMATICO) {
                $ref = $this->asaas->criarAutorizacaoPix($cliente, $valorCentavos, self::DESCRICAO, $referencia, self::mesSeguinte($hoje));
            } else {
                $ref = $this->asaas->criarAssinatura($cliente, $valorCentavos, self::DESCRICAO, $referencia, $hoje->modify('+3 days'));
            }
        } catch (AsaasApiException) {
            return [
                'erros' => ['geral' => 'Não foi possível criar a doação mensal agora. Nada foi cobrado. Tente novamente em instantes.'],
                'status' => 503,
            ];
        }

        $this->adocoes->vincular($id, $ref);

        return ['erros' => [], 'status' => 303, 'id' => $id, 'link' => $link];
    }

    /**
     * Mesmo dia do mês seguinte, até o dia 28, para existir em todos os meses.
     */
    public static function mesSeguinte(DateTimeImmutable $hoje): DateTimeImmutable
    {
        return $hoje->setDate((int) $hoje->format('Y'), (int) $hoje->format('n') + 1, min(28, (int) $hoje->format('j')));
    }
}
