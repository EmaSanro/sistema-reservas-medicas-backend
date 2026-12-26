<?php
namespace App\Profesionales\Validators;

use App\Auth\Validators\UsuarioReglas;
use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;

class ProfesionalesValidator {

    public static function validarID(string $id) {
        $errors = [];
        if(!NumberValidator::esEnteroPositivo($id)) {
            $errors["id"] = ["El ID debe ser un número entero positivo."];
        }

        if(!empty($errors)) {
            throw new ValidationException($errors);
        }
    }

    public static function validarRequestActualizar(array $input) {
        Validador::validar($input, self::datosProfesional());
    }

    /**
     * @return array<string, callable(mixed): ?string>
     */
    private static function datosProfesional(): array {
        return UsuarioReglas::datosPersonales() + ["profesion" => Reglas::nombre(60)];
    }
}
