<?php
namespace App\Profesionales\Exceptions;

use App\Auth\Exceptions\UsuarioNotFoundException;

class ProfesionalNotFoundException extends UsuarioNotFoundException {
    public function __construct(mixed $identificador)
    {
        parent::__construct($identificador, "Profesional");
    }
}
