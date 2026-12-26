<?php
namespace App\Auth\Validators;

use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;

class AuthValidator {

    public static function validateInputLogin(array $input) {
        $errors = [];
        if(!isset($input['telefono']) && !isset($input['email'])) {
            $errors["telefono/email"] = 'Debes ingresar tu telefono o email para loguearte';
        }
        if(!isset($input['password'])) {
            $errors["password"] = 'Debes ingresar tu contraseña para loguearte';
        }

        if(!empty($errors)) {
            throw new ValidationException($errors);
        }

        Validador::validar($input, [
            "email" => Reglas::email(),
            "telefono" => Reglas::telefono(),
            "password" => Reglas::password(),
        ], ["password"]);
    }
}
