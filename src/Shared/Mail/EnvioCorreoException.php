<?php
namespace App\Shared\Mail;

use App\Shared\Exceptions\AppException;
use Throwable;

/** El servidor de correo no acepto el envio. El detalle va al log, no al cliente. */
class EnvioCorreoException extends AppException {

    public function __construct(?Throwable $causa = null) {
        parent::__construct($causa?->getMessage() ?? "No se pudo enviar el correo", 0, $causa);
    }

    public function getStatusCode(): int {
        return 502;
    }

    public function getSafeMessage(): string {
        return "No se pudo enviar el correo. Revisá la configuración de correo.";
    }
}
