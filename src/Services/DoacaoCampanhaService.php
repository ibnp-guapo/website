<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Registro das doações de uma campanha (Spec 27, seções 4 e 6, e Spec 28).
 * Sem parâmetros, é a do Centro Educacional; cestasBasicas() dá a das cestas, e missoes(), as de missões.
 *
 * As barras são sempre calculadas a partir das alocações gravadas nas doações, sem contador
 * separado. O arquivo não guarda nome, e-mail nem CPF/CNPJ do doador.
 */
final class DoacaoCampanhaService
{
    public const PENDENTE = 'pendente';
    public const RECEBIDA = 'recebida';
    public const ESTORNADA_PARCIAL = 'estornada_parcial';
    public const ESTORNADA = 'estornada';

    /** Muda quando a ordem ou os materiais mudam: 2 = do mais barato para o mais caro; 3 = porta de alumínio, sem esmalte */
    private const VERSAO_RATEIO = 3;

    private ArquivoTravado $arquivo;
    private Rateio $rateio;

    public function __construct(?string $arquivo = null, ?Rateio $rateio = null)
    {
        $this->arquivo = new ArquivoTravado(
            $arquivo ?? dirname(__DIR__, 2) . '/storage/data/doacoes_centro_educacional.json',
            ['rateio' => self::VERSAO_RATEIO, 'doacoes' => [], 'eventos' => []],
            $this->atualizarRateio(...)
        );
        $this->rateio = $rateio ?? RateioCampanha::carregar();
    }

    public static function cestasBasicas(): self
    {
        return new self(dirname(__DIR__, 2) . '/storage/data/doacoes_cestas_basicas.json', RateioCestas::carregar());
    }

    /**
     * Cada ano tem o seu arquivo, para a campanha seguinte começar do zero sem perder a anterior (Spec 30).
     */
    public static function missoes(string $tipo): self
    {
        $rateio = RateioMissoes::carregar($tipo);

        return new self(self::arquivoMissoes($tipo, (string) $rateio->ano), $rateio);
    }

    /**
     * Campanhas de missões deste ano e as de outros anos que já receberam doações, para estornos e pagamentos atrasados.
     *
     * @return list<self>
     */
    public static function todasAsMissoes(): array
    {
        $campanhas = [];
        foreach (array_keys(RateioMissoes::NOMES) as $tipo) {
            $rateio = RateioMissoes::carregar($tipo);
            $arquivos = [self::arquivoMissoes($tipo, (string) $rateio->ano), ...(glob(self::arquivoMissoes($tipo, '*')) ?: [])];
            foreach (array_unique($arquivos) as $arquivo) {
                $campanhas[] = new self($arquivo, $rateio);
            }
        }

        return $campanhas;
    }

    private static function arquivoMissoes(string $tipo, string $ano): string
    {
        return dirname(__DIR__, 2) . "/storage/data/doacoes_missoes_{$tipo}_{$ano}.json";
    }

    /**
     * Grava a doação cuja cobrança acabou de ser criada no Asaas. Não altera as barras.
     *
     * @return array<string, mixed>
     */
    public function registrarPendente(
        string $id,
        string $tipoDestino,
        string $idDestino,
        int $valorCentavos,
        string $asaasCustomerId,
        string $asaasPaymentId
    ): array {
        if (!$this->rateio->destinoExiste($tipoDestino, $idDestino)) {
            throw new InvalidArgumentException("Destino de doação inexistente: {$tipoDestino}/{$idDestino}.");
        }
        if ($valorCentavos <= 0) {
            throw new InvalidArgumentException('O valor da doação deve ser maior que zero.');
        }

        $doacao = [
            'id' => $id,
            'destino' => ['tipo' => $tipoDestino, 'id' => $idDestino],
            'valor_centavos' => $valorCentavos,
            'liquido_centavos' => null,
            'estornado_centavos' => 0,
            'asaas_customer_id' => $asaasCustomerId,
            'asaas_payment_id' => $asaasPaymentId,
            'estado' => self::PENDENTE,
            'alocacao' => [],
            'sobra_centavos' => 0,
            'criado_em' => date('c'),
        ];

        $this->arquivo->alterar(function (array &$dados) use ($doacao): bool {
            foreach ($dados['doacoes'] as $existente) {
                if ($existente['id'] === $doacao['id'] || $existente['asaas_payment_id'] === $doacao['asaas_payment_id']) {
                    throw new InvalidArgumentException('Doação ou cobrança já registrada.');
                }
            }
            $dados['doacoes'][] = $doacao;

            return true;
        });

        return $doacao;
    }

    /**
     * Credita o valor que entrou na conta (PAYMENT_RECEIVED). O rateio é feito neste momento.
     *
     * @return bool false se o evento é repetido, a cobrança não é da campanha ou não há o que creditar
     */
    public function creditar(string $eventoId, string $asaasPaymentId, int $liquidoCentavos): bool
    {
        if ($liquidoCentavos < 0) {
            throw new InvalidArgumentException('O valor líquido não pode ser negativo.');
        }

        return $this->processarEvento(
            $eventoId,
            $asaasPaymentId,
            function (array &$doacao, array $doacoes) use ($liquidoCentavos): bool {
                if ($doacao['liquido_centavos'] !== null || $doacao['estado'] === self::ESTORNADA) {
                    return false;
                }

                $resultado = $this->rateio->alocar(
                    $this->creditos($doacoes),
                    $doacao['destino']['tipo'],
                    $doacao['destino']['id'],
                    max(0, $liquidoCentavos - $doacao['estornado_centavos'])
                );

                $doacao['liquido_centavos'] = $liquidoCentavos;
                $doacao['alocacao'] = $resultado['alocacao'];
                $doacao['sobra_centavos'] = $resultado['sobra'];
                if ($doacao['estado'] === self::PENDENTE) {
                    $doacao['estado'] = self::RECEBIDA;
                }

                return true;
            }
        );
    }

    /**
     * Desfaz todo o crédito da doação (PAYMENT_REFUNDED).
     */
    public function estornar(string $eventoId, string $asaasPaymentId): bool
    {
        return $this->processarEvento($eventoId, $asaasPaymentId, function (array &$doacao): bool {
            if ($doacao['estado'] === self::ESTORNADA) {
                return false;
            }

            $doacao['estado'] = self::ESTORNADA;
            $doacao['estornado_centavos'] = $doacao['valor_centavos'];
            $doacao['alocacao'] = [];
            $doacao['sobra_centavos'] = 0;

            return true;
        });
    }

    /**
     * Desfaz parte do crédito (PAYMENT_PARTIALLY_REFUNDED), do fim da alocação para o começo.
     *
     * @param int $totalEstornadoCentavos soma de todos os estornos já feitos nesta cobrança
     */
    public function estornarParcial(string $eventoId, string $asaasPaymentId, int $totalEstornadoCentavos): bool
    {
        return $this->processarEvento(
            $eventoId,
            $asaasPaymentId,
            function (array &$doacao) use ($totalEstornadoCentavos): bool {
                $retirar = $totalEstornadoCentavos - $doacao['estornado_centavos'];
                if ($retirar <= 0 || $doacao['estado'] === self::ESTORNADA) {
                    return false;
                }

                $doacao['estado'] = self::ESTORNADA_PARCIAL;
                $doacao['estornado_centavos'] = $totalEstornadoCentavos;

                // A sobra é a última parte do rateio, então sai primeiro
                $daSobra = min($retirar, $doacao['sobra_centavos']);
                $doacao['sobra_centavos'] -= $daSobra;
                $retirar -= $daSobra;

                while ($retirar > 0 && $doacao['alocacao'] !== []) {
                    $ultimo = array_key_last($doacao['alocacao']);
                    $valor = min($retirar, $doacao['alocacao'][$ultimo]['centavos']);
                    $doacao['alocacao'][$ultimo]['centavos'] -= $valor;
                    $retirar -= $valor;
                    if ($doacao['alocacao'][$ultimo]['centavos'] === 0) {
                        array_pop($doacao['alocacao']);
                    }
                }

                return true;
            }
        );
    }

    /**
     * Localiza uma doação pelo id gerado no site.
     *
     * @return array<string, mixed>|null
     */
    public function buscar(string $id): ?array
    {
        foreach ($this->arquivo->ler()['doacoes'] as $doacao) {
            if ($doacao['id'] === $id) {
                return $doacao;
            }
        }

        return null;
    }

    /**
     * Indica se existe uma cobrança pendente desta campanha para o payment_id informado.
     */
    public function existeCobrancaPendente(string $asaasPaymentId): bool
    {
        foreach ($this->arquivo->ler()['doacoes'] as $doacao) {
            if ($doacao['asaas_payment_id'] === $asaasPaymentId && $doacao['estado'] === self::PENDENTE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Barras da campanha, sobra e indicação de meta atingida. Não expõe doações individuais.
     *
     * @return array<string, mixed>
     */
    public function progresso(): array
    {
        $doacoes = $this->arquivo->ler()['doacoes'];
        $progresso = $this->rateio->progresso($this->creditos($doacoes));

        return $progresso + [
            'sobra' => array_sum(array_column($doacoes, 'sobra_centavos')),
            'meta_atingida' => $progresso['total']['creditado'] >= $progresso['total']['meta'],
        ];
    }

    /**
     * Aplica um evento do Asaas uma única vez. Evento e doação são gravados juntos.
     *
     * @param callable $aplicar recebe a doação por referência e a lista de doações
     */
    private function processarEvento(string $eventoId, string $asaasPaymentId, callable $aplicar): bool
    {
        return $this->arquivo->alterar(function (array &$dados) use ($eventoId, $asaasPaymentId, $aplicar): ?bool {
            $indice = array_search($asaasPaymentId, array_column($dados['doacoes'], 'asaas_payment_id'), true);
            if ($indice === false || in_array($eventoId, $dados['eventos'], true)) {
                return null;
            }

            $aplicado = $aplicar($dados['doacoes'][$indice], $dados['doacoes']);
            $dados['eventos'][] = $eventoId;

            return $aplicado;
        }) ?? false;
    }

    /**
     * @param list<array<string, mixed>> $doacoes
     * @return list<array{ambiente: string, material: string, centavos: int}>
     */
    private function creditos(array $doacoes): array
    {
        return array_merge(...array_column($doacoes, 'alocacao'));
    }

    /**
     * Refaz, na ordem atual, o rateio gravado com a ordem antiga. O valor creditado de cada doação não muda.
     * O resultado fica gravado na próxima alteração do arquivo.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function atualizarRateio(array $dados): array
    {
        if (($dados['rateio'] ?? 1) === self::VERSAO_RATEIO) {
            return $dados;
        }

        $creditos = [];
        foreach ($dados['doacoes'] as &$doacao) {
            $creditado = array_sum(array_column($doacao['alocacao'], 'centavos')) + $doacao['sobra_centavos'];
            if ($creditado > 0) {
                $resultado = $this->rateio->alocar($creditos, $doacao['destino']['tipo'], $doacao['destino']['id'], $creditado);
                $doacao['alocacao'] = $resultado['alocacao'];
                $doacao['sobra_centavos'] = $resultado['sobra'];
                $creditos = [...$creditos, ...$resultado['alocacao']];
            }
        }
        unset($doacao);

        return ['rateio' => self::VERSAO_RATEIO] + $dados;
    }
}
