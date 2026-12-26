<?php
namespace App\Nota\Exceptions;

use App\Shared\Exceptions\BusinessValidationException;

class TipoArchivoInvalidoException extends BusinessValidationException {
    public function __construct(string $message = "Tipo de archivo no permitido")
    {
        parent::__construct($message);
    }
}
