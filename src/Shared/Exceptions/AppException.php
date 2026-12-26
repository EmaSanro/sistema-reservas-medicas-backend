<?php
namespace App\Shared\Exceptions;

use Exception;

abstract class AppException extends Exception {

    abstract public function getStatusCode(): int;

    abstract public function getSafeMessage(): string;

    /**
     * Headers HTTP adicionales que debe emitir la respuesta de error
     * (por ejemplo Retry-After en un 429).
     *
     * @return array<string, string>
     */
    public function getHeaders(): array {
        return [];
    }

    /**
     * Codigo estable y legible por maquina para que el cliente distinga casos
     * que comparten status (ej. 401 por token vencido vs. cuenta inactiva)
     * sin depender del texto del mensaje. null = sin codigo.
     */
    public function getErrorCode(): ?string {
        return null;
    }

    /**
     * Campos adicionales del cuerpo de la respuesta. Nunca pisan "message",
     * "code" ni "errors": el ErrorMiddleware los agrega despues.
     *
     * @return array<string, mixed>
     */
    public function getExtra(): array {
        return [];
    }
}