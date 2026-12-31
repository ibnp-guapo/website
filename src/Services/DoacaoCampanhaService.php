<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Registro das doações de uma campanha (Spec 27, seções 4 e 6, e Spec 28).
 * Sem parâmetros, é a do Centro Educacional; cestasBasicas() dá a das cestas.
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

    /** Muda quando a ordem do rateio muda: 2 = do material mais barato para o mais caro */
    private const VERSAO_RATEIO = 2;

    private string $arquivo;
    private Rateio $rateio;

    public function __construct(?string $arquivo = null, ?Rateio $rateio = null)
    {
        $this->arquivo = $arquivo ?? dirname(__DIR__, 2) . '/storage/data/doacoes_centro_educacional.json';
        $this->rateio = $rateio ?? RateioCampanha::carregar();
    }

    public static function cestasBasicas(): self
    {
        return new self(dirname(__DIR__, 2) . '/storage/data/doacoes_cestas_basicas.json', RateioCestas::carregar());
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

        $this->alterar(function (array &$dados) use ($doacao): bool {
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
        foreach ($this->ler()['doacoes'] as $doacao) {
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
        foreach ($this->ler()['doacoes'] as $doacao) {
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
        $doacoes = $this->ler()['doacoes'];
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
        return $this->alterar(function (array &$dados) use ($eventoId, $asaasPaymentId, $aplicar): ?bool {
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
     * Lê, altera e grava sob trava exclusiva. Se $alteracao devolver null, nada é gravado.
     */
    private function alterar(callable $alteracao): ?bool
    {
        return $this->comTrava(LOCK_EX, function () use ($alteracao): ?bool {
            $dados = $this->decodificar();
            $resultado = $alteracao($dados);

            if ($resultado !== null) {
                $this->gravar($dados);
            }

            return $resultado;
        });
    }

    /**
     * @return array{doacoes: list<array<string, mixed>>, eventos: list<string>}
     */
    private function ler(): array
    {
        if (!file_exists($this->arquivo)) {
            return ['doacoes' => [], 'eventos' => []];
        }

        return $this->comTrava(LOCK_SH, fn (): array => $this->decodificar());
    }

    /**
     * A trava fica em um arquivo próprio porque o de dados é substituído a cada gravação.
     */
    private function comTrava(int $modo, callable $acao): mixed
    {
        $dir = dirname($this->arquivo);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar a pasta das doações.');
        }

        $trava = @fopen($this->arquivo . '.lock', 'c');
        if ($trava === false || !flock($trava, $modo)) {
            throw new RuntimeException('Não foi possível travar o arquivo de doações.');
        }

        try {
            return $acao();
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }

    /**
     * Um arquivo ilegível interrompe a operação: nunca é tratado como vazio.
     *
     * @return array{doacoes: list<array<string, mixed>>, eventos: list<string>}
     */
    private function decodificar(): array
    {
        clearstatcache(true, $this->arquivo);
        if (!file_exists($this->arquivo)) {
            return ['rateio' => self::VERSAO_RATEIO, 'doacoes' => [], 'eventos' => []];
        }

        $dados = json_decode((string) file_get_contents($this->arquivo), true);
        if (!is_array($dados) || !is_array($dados['doacoes'] ?? null) || !is_array($dados['eventos'] ?? null)) {
            throw new RuntimeException('Arquivo de doações ilegível. Nada foi alterado.');
        }

        return $this->atualizarRateio($dados);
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

    /**
     * Grava em arquivo temporário e troca de uma vez, para uma queda no meio não corromper os dados.
     *
     * @param array<string, mixed> $dados
     */
    private function gravar(array $dados): void
    {
        $json = json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $temporario = $this->arquivo . '.tmp';

        if (@file_put_contents($temporario, $json) !== strlen($json) || !@rename($temporario, $this->arquivo)) {
            throw new RuntimeException('Não foi possível gravar as doações.');
        }
    }
}
