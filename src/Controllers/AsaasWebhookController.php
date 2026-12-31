<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AsaasWebhookService;

/**
 * Endpoint HTTP POST /webhooks/asaas (Spec 27, seções 5.5 e 6.1).
 */
final class AsaasWebhookController
{
    private AsaasWebhookService $service;

    public function __construct(?AsaasWebhookService $service = null)
    {
        $this->service = $service ?? new AsaasWebhookService();
    }

    /**
     * Recebe o POST do Asaas, responde com JSON e devolve o status HTTP aplicado.
     */
    public function receber(?string $tokenRecebido = null, ?string $corpoBruto = null): int
    {
        $token = $tokenRecebido ?? $this->lerHeaderToken();
        $corpo = $corpoBruto ?? (string) file_get_contents('php://input');

        $resultado = $this->service->processar($token, $corpo);

        http_response_code($resultado['status']);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($resultado['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $resultado['status'];
    }

    private function lerHeaderToken(): ?string
    {
        if (isset($_SERVER['HTTP_ASAAS_ACCESS_TOKEN']) && is_string($_SERVER['HTTP_ASAAS_ACCESS_TOKEN'])) {
            return $_SERVER['HTTP_ASAAS_ACCESS_TOKEN'];
        }

        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $nome => $valor) {
                    if (is_string($nome) && strtolower($nome) === 'asaas-access-token' && is_string($valor)) {
                        return $valor;
                    }
                }
            }
        }

        return null;
    }
}
