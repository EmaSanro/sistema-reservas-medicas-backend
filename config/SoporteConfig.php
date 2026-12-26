<?php
namespace AppConfig;

/**
 * Reglas de los datos de contacto de la clinica y su valor por defecto, el del
 * .env (SOPORTE_EMAIL, SOPORTE_TELEFONO, SOPORTE_HORARIO), todos opcionales.
 * Lo que se cargue desde el panel tiene prioridad (ver App\Soporte\ContactoSoporte).
 *
 * Un valor mal cargado se descarta y se registra en el log: es preferible no
 * mostrar un contacto a mostrar uno roto.
 */
final class SoporteConfig {
    public const EMAIL_MAX = 150;
    public const TELEFONO_PATRON = '/^\+?[0-9][0-9 ()\-]{5,24}$/';
    public const HORARIO_MAX = 100;

    /**
     * @return array{email?: string, telefono?: string, horario?: string}
     */
    public static function contacto(): array {
        return self::validar([
            'email' => Env::get('SOPORTE_EMAIL'),
            'telefono' => Env::get('SOPORTE_TELEFONO'),
            'horario' => Env::get('SOPORTE_HORARIO'),
        ]);
    }

    /**
     * Deja solo los datos presentes y con formato valido.
     *
     * @param array<string, mixed> $valores
     * @return array{email?: string, telefono?: string, horario?: string}
     */
    public static function validar(array $valores): array {
        $contacto = [];

        foreach (['email', 'telefono', 'horario'] as $campo) {
            $valor = $valores[$campo] ?? null;
            if (!is_string($valor) || trim($valor) === '') {
                continue;
            }
            $valor = trim($valor);

            if (self::esValido($campo, $valor)) {
                $contacto[$campo] = $valor;
            } else {
                // Solo el nombre: el valor puede ser cualquier cosa y no hace falta en el log.
                error_log("El {$campo} de soporte tiene un formato invalido y no se muestra a los usuarios");
            }
        }

        return $contacto;
    }

    public static function esValido(string $campo, string $valor): bool {
        return match ($campo) {
            'email' => strlen($valor) <= self::EMAIL_MAX && filter_var($valor, FILTER_VALIDATE_EMAIL) !== false,
            'telefono' => preg_match(self::TELEFONO_PATRON, $valor) === 1,
            'horario' => mb_strlen($valor) <= self::HORARIO_MAX && preg_match('/\p{Cc}/u', $valor) === 0,
            default => false,
        };
    }
}
