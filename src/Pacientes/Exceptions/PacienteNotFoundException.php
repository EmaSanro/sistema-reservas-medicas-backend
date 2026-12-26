<?php
namespace App\Pacientes\Exceptions;

use App\Auth\Exceptions\UsuarioNotFoundException;

class PacienteNotFoundException extends UsuarioNotFoundException {
    public function __construct(mixed $identificador)
    {
        parent::__construct($identificador, "Paciente");
    }
}