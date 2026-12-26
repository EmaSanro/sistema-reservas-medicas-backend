<?php
namespace AppConfig;

/**
 * Datos de contacto de la clinica que se le muestran a un usuario cuando
 * necesita ayuda de la administracion (por ejemplo, una cuenta inactiva).
 *
 * Se configuran en el .env (SOPORTE_EMAIL, SOPORTE_TELEFONO, SOPORTE_HORARIO)
 * y todos son opcionales. Un valor mal cargado se descarta y se registra en el
 * log: es preferible no mostrar un contacto a mostrar uno roto.
 */
final class SoporteConfig {
    private const EMAIL_MAX = 150;
    private const TELEFONO_PATRON = '/^\+?[0-9][0-9 ()\-]{5,24}$/';
    private const HORARIO_MAX = 100;

    /**
     * @return array{email?: string, telefono?: string, horario?: string}
     */
    public static function contacto(): array {
        $contacto = [];

        $email = self::leer('SOPORTE_EMAIL');
        if ($email !== null) {
            if (strlen($email) <= self::EMAIL_MAX && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $contacto['email'] = $email;
            } else {
                self::descartar('SOPORTE_EMAIL');
            }
        }

        $telefono = self::leer('SOPORTE_TELEFONO');
        if ($telefono !== null) {
            if (preg_match(self::TELEFONO_PATRON, $telefono) === 1) {
                $contacto['telefono'] = $telefono;
            } else {
                self::descartar('SOPORTE_TELEFONO');
            }
        }

        $horario = self::leer('SOPORTE_HORARIO');
        if ($horario !== null) {
            if (mb_strlen($horario) <= self::HORARIO_MAX && preg_match('/\p{Cc}/u', $horario) === 0) {
                $contacto['horario'] = $horario;
            } else {
                self::descartar('SOPORTE_HORARIO');
            }
        }

        return $contacto;
    }

    private static function leer(string $clave): ?string {
        $valor = Env::get($clave);
        if ($valor === null) {
            return null;
        }

        $valor = trim($valor);
        return $valor === '' ? null : $valor;
    }

    private static function descartar(string $clave): void {
        // Solo el nombre: el valor puede ser cualquier cosa y no hace falta en el log.
        error_log("{$clave} tiene un formato invalido y no se muestra a los usuarios");
    }
}
