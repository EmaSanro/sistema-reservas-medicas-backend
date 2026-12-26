<?php
namespace App\Shared\Exceptions;

/**
 * El cuerpo del request no se pudo interpretar (JSON mal formado, un valor
 * que no es un objeto, multipart invalido). Es anterior a la validacion de
 * campos: por eso no lleva errores por campo.
 */
class InvalidRequestBodyException extends AppException {

    public function __construct(private string $safeMessage = "El cuerpo de la solicitud no es válido")
    {
        parent::__construct($safeMessage);
    }

    public function getStatusCode(): int
    {
        return 400;
    }

    public function getSafeMessage(): string
    {
        return $this->safeMessage;
    }
}
