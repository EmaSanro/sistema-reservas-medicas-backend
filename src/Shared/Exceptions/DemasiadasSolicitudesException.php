<?php
namespace App\Shared\Exceptions;

/** Un mismo usuario o IP tiene demasiados pedidos en curso a la vez. */
class DemasiadasSolicitudesException extends AppException {
    public function __construct() {
        parent::__construct("Hay demasiadas solicitudes tuyas en curso. Esperá un momento y probá de nuevo.");
    }

    public function getStatusCode(): int {
        return 429;
    }

    public function getSafeMessage(): string {
        return $this->message;
    }

    public function getHeaders(): array {
        // Sin keep-alive: un pedido rechazado no puede seguir ocupando un proceso.
        return ["Retry-After" => "1", "Connection" => "close"];
    }

    public function getErrorCode(): ?string {
        return "DEMASIADAS_SOLICITUDES";
    }
}
