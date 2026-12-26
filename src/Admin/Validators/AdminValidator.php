<?php
namespace App\Admin\Validators;

use App\Auth\Model\Roles;
use App\Auth\Validators\UsuarioReglas;
use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;
use AppConfig\SoporteConfig;

class AdminValidator {
    public const ASUNTO_MAX = 150;
    public const MENSAJE_MAX = 5000;

    public static function validarId(string $id): void {
        if (!NumberValidator::esEnteroPositivo($id)) {
            throw new ValidationException(["id" => "El ID debe ser un número entero positivo."]);
        }
    }

    public static function validarAlta(array $input): void {
        $roles = [Roles::PACIENTE, Roles::PROFESIONAL, Roles::ADMIN];
        $requeridos = ["rol", "nombre", "apellido", "email", "telefono"];
        if (($input["rol"] ?? null) === Roles::PROFESIONAL) {
            $requeridos[] = "profesion";
        }

        Validador::validar(
            $input,
            UsuarioReglas::datosPersonales() + ["rol" => Reglas::enLista($roles), "profesion" => Reglas::nombre(60)],
            $requeridos
        );

        if ($input["rol"] !== Roles::PROFESIONAL && isset($input["profesion"])) {
            throw new ValidationException(["profesion" => "La profesión solo corresponde a un profesional"]);
        }
    }

    public static function validarBaja(array $input): void {
        Validador::validar($input, UsuarioReglas::baja(), ["motivo"]);

        if (isset($input["cancelar_reservas"]) && !is_bool($input["cancelar_reservas"])) {
            throw new ValidationException(["cancelar_reservas" => "Debe ser true o false"]);
        }
    }

    public static function validarCorreo(array $input): void {
        Validador::validar($input, [
            "asunto" => Reglas::linea(self::ASUNTO_MAX),
            "mensaje" => Reglas::texto(self::MENSAJE_MAX),
        ], ["asunto", "mensaje"]);
    }

    /**
     * Los tres datos son opcionales: uno vacio o ausente deja de mostrarse.
     */
    public static function validarContacto(array $input): void {
        $errores = [];
        foreach (["email", "telefono", "horario"] as $campo) {
            $valor = $input[$campo] ?? "";
            if (!is_string($valor) || (trim($valor) !== "" && !SoporteConfig::esValido($campo, trim($valor)))) {
                $errores[$campo] = "El {$campo} no tiene un formato válido";
            }
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }
    }

    public static function validarSmtp(array $input): void {
        $puertos = [465, 587];
        Validador::validar($input, [
            "host" => static fn(mixed $v): ?string =>
                is_string($v) && strlen($v) <= 255 && filter_var(trim($v), FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                    ? null : "No es un nombre de servidor válido",
            "port" => static fn(mixed $v): ?string =>
                in_array($v, $puertos, true) ? null : "Los puertos permitidos son 465 (SSL) y 587 (TLS)",
            "from" => Reglas::email(150),
            "from_name" => Reglas::linea(100),
            "password_actual" => Reglas::password(),
        ], ["host", "port", "from", "from_name", "password_actual"]);

        // Usuario y contraseña SMTP son opcionales: vacios conservan los actuales.
        foreach (["usuario" => 254, "password" => 255] as $campo => $max) {
            $valor = $input[$campo] ?? "";
            if (!is_string($valor) || strlen($valor) > $max || preg_match('/\p{Cc}/u', $valor) !== 0) {
                throw new ValidationException([$campo => "El valor no es válido"]);
            }
        }
    }
}
