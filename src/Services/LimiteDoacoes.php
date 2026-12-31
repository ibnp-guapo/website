<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Limita quantas cobranças PIX podem ser criadas por hora, para barrar robôs (Spec 27, seção 6.6).
 *
 * Guarda só um código do visitante (HMAC com chave aleatória do próprio arquivo), nunca o endereço IP.
 */
final class LimiteDoacoes
{
    public const POR_VISITANTE = 20;
    public const NO_SITE = 100;
    private const JANELA_SEGUNDOS = 3600;

    private string $arquivo;

    /** @var callable(): int */
    private $relogio;

    /**
     * @param (callable(): int)|null $relogio
     */
    public function __construct(?string $arquivo = null, ?callable $relogio = null)
    {
        $this->arquivo = $arquivo ?? dirname(__DIR__, 2) . '/storage/data/limite_doacoes.json';
        $this->relogio = $relogio ?? time(...);
    }

    /**
     * Conta mais um pedido e diz se ele pode seguir. Pedido recusado não é contado.
     */
    public function permitir(string $visitante): bool
    {
        $dir = dirname($this->arquivo);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar a pasta do limite de doações.');
        }

        $arquivo = @fopen($this->arquivo, 'c+');
        if ($arquivo === false || !flock($arquivo, LOCK_EX)) {
            throw new RuntimeException('Não foi possível abrir o limite de doações.');
        }

        try {
            // São só contadores de uma hora: conteúdo ilegível recomeça do zero
            $dados = json_decode((string) stream_get_contents($arquivo), true);
            $chave = is_string($dados['chave'] ?? null) ? $dados['chave'] : bin2hex(random_bytes(32));
            $agora = ($this->relogio)();
            $pedidos = array_values(array_filter(
                is_array($dados['pedidos'] ?? null) ? $dados['pedidos'] : [],
                static fn (mixed $p): bool => is_array($p) && ($p['em'] ?? 0) > $agora - self::JANELA_SEGUNDOS
            ));

            $codigo = hash_hmac('sha256', $visitante, $chave);
            $doVisitante = count(array_keys(array_column($pedidos, 'visitante'), $codigo, true));
            if ($doVisitante >= self::POR_VISITANTE || count($pedidos) >= self::NO_SITE) {
                return false;
            }

            $pedidos[] = ['visitante' => $codigo, 'em' => $agora];
            $json = json_encode(['chave' => $chave, 'pedidos' => $pedidos], JSON_THROW_ON_ERROR);
            if (!rewind($arquivo) || !ftruncate($arquivo, 0) || fwrite($arquivo, $json) !== strlen($json) || !fflush($arquivo)) {
                throw new RuntimeException('Não foi possível gravar o limite de doações.');
            }

            return true;
        } finally {
            flock($arquivo, LOCK_UN);
            fclose($arquivo);
        }
    }

    /**
     * Identifica o visitante. Atrás da CDN, REMOTE_ADDR pode ser o endereço dela, então entra junto
     * o último item de X-Forwarded-For. Se alguém falsificar o cabeçalho, o teto do site ainda vale.
     *
     * @param array<string, mixed> $servidor normalmente $_SERVER
     */
    public static function visitante(array $servidor): string
    {
        $encaminhados = explode(',', (string) ($servidor['HTTP_X_FORWARDED_FOR'] ?? ''));

        return ($servidor['REMOTE_ADDR'] ?? '') . '|' . trim((string) end($encaminhados));
    }
}
