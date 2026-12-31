<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\BladeViewRenderer;

/**
 * Resposta HTTP das páginas de doação: sem cache e com o status devolvido a quem chamou.
 */
trait RespondePagina
{
    private BladeViewRenderer $renderer;

    /**
     * @param array<string, mixed> $dados
     */
    private function responder(int $status, string $view, array $dados): int
    {
        $html = $this->renderer->render($view, $dados + ['reais' => CampanhaController::reais(...)]);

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
}
