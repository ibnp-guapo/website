<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Arquivo JSON de doações, lido e gravado sob trava (Spec 27, seção 6.3).
 */
final class ArquivoTravado
{
    /** @var (callable(array<string, mixed>): array<string, mixed>)|null */
    private $aoLer;

    /**
     * @param array<string, mixed> $vazio conteúdo inicial. As chaves com lista são obrigatórias no arquivo
     * @param (callable(array<string, mixed>): array<string, mixed>)|null $aoLer ajusta dados gravados em formato antigo
     */
    public function __construct(
        private readonly string $arquivo,
        private readonly array $vazio,
        ?callable $aoLer = null
    ) {
        $this->aoLer = $aoLer;
    }

    /**
     * @return array<string, mixed>
     */
    public function ler(): array
    {
        if (!file_exists($this->arquivo)) {
            return $this->vazio;
        }

        return $this->comTrava(LOCK_SH, fn (): array => $this->decodificar());
    }

    /**
     * Lê, altera e grava sob trava exclusiva. Se $alteracao devolver null, nada é gravado.
     *
     * @param callable $alteracao recebe os dados por referência
     */
    public function alterar(callable $alteracao): ?bool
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
     * @return array<string, mixed>
     */
    private function decodificar(): array
    {
        clearstatcache(true, $this->arquivo);
        if (!file_exists($this->arquivo)) {
            return $this->vazio;
        }

        $dados = json_decode((string) file_get_contents($this->arquivo), true);
        foreach (array_filter($this->vazio, is_array(...)) as $chave => $lista) {
            if (!is_array($dados) || !is_array($dados[$chave] ?? null)) {
                throw new RuntimeException('Arquivo de doações ilegível. Nada foi alterado.');
            }
        }

        return $this->aoLer === null ? $dados : ($this->aoLer)($dados);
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
