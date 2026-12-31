<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Erro na comunicação ou resposta da API Asaas (Spec 27, seções 5 e 9).
 * Nunca deve carregar a chave da API nem dados pessoais do doador na mensagem.
 */
final class AsaasApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?int $httpStatus = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }
}
