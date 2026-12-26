<?php
namespace App\Auth\Exceptions;

use App\Shared\Exceptions\AppException;

/**
 * La cuenta todavia usa la contraseña temporal que le entrego un admin: hasta
 * que la cambie solo puede ver sus datos y elegir una nueva.
 */
class PasswordTemporalException extends AppException {

    public const CODIGO = "PASSWORD_TEMPORAL";

    public function __construct(string $message = "Tenés que cambiar tu contraseña temporal antes de continuar.") {
        parent::__construct($message);
    }

    public function getStatusCode(): int {
        return 403;
    }

    public function getSafeMessage(): string {
        return $this->message;
    }

    public function getErrorCode(): ?string {
        return self::CODIGO;
    }
}
