<?php
namespace App\Pacientes\Validators;

use App\Auth\Validators\UsuarioReglas;
use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;

class PacienteValidator {

    private const CAMPOS_REQUERIDOS = ["nombre", "apellido", "email", "telefono", "password"];

    public static function validarID(string $id) {
        $errors = [];
        if(!NumberValidator::esEnteroPositivo($id)) {
            $errors["id"] = ["El ID debe ser un número entero positivo."];
        }

        if(!empty($errors)) {
            throw new ValidationException($errors);
        }
    }

    public static function validarRequestCrear(array $input) {
        Validador::validar(
            $input,
            UsuarioReglas::datosPersonales() + ["password" => Reglas::password()],
            self::CAMPOS_REQUERIDOS
        );
    }

    public static function validarRequestActualizar(array $input) {
        Validador::validar($input, UsuarioReglas::datosPersonales());
    }

    public static function validarInputBajaPaciente(array $input) {
        Validador::validar($input, UsuarioReglas::baja(), ["motivo"]);
    }
}
