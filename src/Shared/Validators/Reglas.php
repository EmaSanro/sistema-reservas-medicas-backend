<?php
namespace App\Shared\Validators;

use Closure;
use DateTimeImmutable;

/**
 * Catalogo de reglas reutilizables para {@see Validador}.
 *
 * Cada metodo devuelve un closure `fn(mixed $valor): ?string` que responde
 * null si el valor es valido o el mensaje de error. Todas toleran cualquier
 * tipo de entrada: un JSON puede traer un array o un numero donde se espera
 * texto, y eso tiene que terminar en un 400 y no en un TypeError.
 */
final class Reglas {
    /** Letras de cualquier alfabeto (ñ, tildes, ü) en palabras separadas por espacio, apostrofe o guion. */
    private const PATRON_NOMBRE = "/^\p{L}+(?:[ '\-]\p{L}+)*$/u";

    /** Direccion postal: letras, numeros y la puntuacion habitual (Av. España 123, Piso 2 - Of. 5). */
    private const PATRON_DIRECCION = "/^[\p{L}\p{N} .,#°º\/\-]+$/u";

    /** Caracteres de control, salvo tab y saltos de linea. */
    private const PATRON_CONTROL = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    private const FORMATOS_FECHA_HORA = ['Y-m-d H:i:s', 'Y-m-d H:i'];

    /** bcrypt ignora en silencio todo lo que pase de 72 bytes. */
    public const PASSWORD_MAX_BYTES = 72;

    public static function nombre(int $max): Closure {
        return self::textoConPatron($max, self::PATRON_NOMBRE, "Solo puede contener letras y espacios");
    }

    public static function direccion(int $max): Closure {
        return self::textoConPatron($max, self::PATRON_DIRECCION, "Solo puede contener letras, números, espacios y . , # - /");
    }

    /**
     * Texto libre de una linea o varias. $maxBytes cubre las columnas TEXT de
     * MySQL, cuyo limite es en bytes y no en caracteres.
     */
    public static function texto(int $max, ?int $maxBytes = null): Closure {
        return static function (mixed $valor) use ($max, $maxBytes): ?string {
            if (!is_string($valor)) {
                return "Debe ser una cadena de texto";
            }
            if (!mb_check_encoding($valor, 'UTF-8') || preg_match(self::PATRON_CONTROL, $valor)) {
                return "Contiene caracteres no permitidos";
            }
            if (mb_strlen(trim($valor)) > $max || ($maxBytes !== null && strlen($valor) > $maxBytes)) {
                return "No puede contener más de {$max} caracteres";
            }
            return null;
        };
    }

    /**
     * Texto de una sola linea: para lo que termina en un encabezado de correo,
     * donde un salto de linea permitiria inyectar otros.
     */
    public static function linea(int $max): Closure {
        $texto = self::texto($max);
        return static function (mixed $valor) use ($texto): ?string {
            return $texto($valor) ?? (preg_match('/[\r\n\t]/', $valor) ? "No puede tener saltos de línea" : null);
        };
    }

    public static function email(int $max = 150): Closure {
        return static function (mixed $valor) use ($max): ?string {
            if (!is_string($valor) || filter_var(trim($valor), FILTER_VALIDATE_EMAIL) === false) {
                return "El email no tiene un formato válido";
            }
            if (mb_strlen(trim($valor)) > $max) {
                return "El email no puede contener más de {$max} caracteres";
            }
            return null;
        };
    }

    /** Acepta el telefono como string o como numero JSON. */
    public static function telefono(): Closure {
        return static function (mixed $valor): ?string {
            if (is_int($valor)) {
                $valor = (string) $valor;
            }
            if (!is_string($valor) || !preg_match('/^\d{7,15}$/', trim($valor))) {
                return "El teléfono debe contener solo dígitos y tener entre 7 y 15 caracteres";
            }
            return null;
        };
    }

    /**
     * Solo tipo y largo maximo: las reglas de complejidad viven en la entidad
     * (Usuario::setPassword), que es la que conoce la politica.
     */
    public static function password(): Closure {
        return static function (mixed $valor): ?string {
            if (!is_string($valor)) {
                return "La contraseña debe ser una cadena de texto";
            }
            if (strlen($valor) > self::PASSWORD_MAX_BYTES) {
                return "La contraseña no puede superar los " . self::PASSWORD_MAX_BYTES . " caracteres";
            }
            return null;
        };
    }

    public static function enteroPositivo(): Closure {
        return static fn(mixed $valor): ?string =>
            NumberValidator::esEnteroPositivo($valor) ? null : "Debe ser un número entero positivo";
    }

    /** Hora en formato HH:MM de 24hs. */
    public static function horario(): Closure {
        return static fn(mixed $valor): ?string =>
            self::esHorario($valor) ? null : "Debe tener formato HH:MM (24hs)";
    }

    /** Fecha y hora futura, en formato 'Y-m-d H:i' o 'Y-m-d H:i:s' con segundos en 00. */
    public static function fechaHoraFutura(): Closure {
        return static function (mixed $valor): ?string {
            $fecha = self::parsearFechaHora($valor);
            if ($fecha === null) {
                return "La fecha debe tener el formato 'Y-m-d H:i:s'";
            }
            if ((int) $fecha->format('s') !== 0) {
                return "La fecha no puede incluir segundos";
            }
            if ($fecha <= new DateTimeImmutable()) {
                return "La fecha no puede ser en el pasado";
            }
            return null;
        };
    }

    /**
     * Fecha 'Y-m-d' entre hoy y hoy + $diasMaximos, ambos incluidos.
     */
    public static function fechaDesdeHoy(int $diasMaximos): Closure {
        return static function (mixed $valor) use ($diasMaximos): ?string {
            $fecha = self::parsearFecha($valor);
            if ($fecha === null) {
                return "La fecha debe tener el formato 'Y-m-d'";
            }
            $hoy = new DateTimeImmutable('today');
            if ($fecha < $hoy) {
                return "La fecha no puede ser en el pasado";
            }
            if ($fecha > $hoy->modify("+{$diasMaximos} days")) {
                return "La fecha no puede estar a más de {$diasMaximos} días";
            }
            return null;
        };
    }

    /**
     * @param list<string> $permitidos
     */
    public static function enLista(array $permitidos): Closure {
        return static fn(mixed $valor): ?string =>
            is_string($valor) && in_array($valor, $permitidos, true)
                ? null
                : "Valores permitidos: " . implode(", ", $permitidos);
    }

    public static function esHorario(mixed $valor): bool {
        if (!is_string($valor)) {
            return false;
        }
        $hora = DateTimeImmutable::createFromFormat('!H:i', $valor);
        return $hora !== false && $hora->format('H:i') === $valor;
    }

    /** Fecha sin hora, con el mismo parseo estricto que parsearFechaHora(). */
    public static function parsearFecha(mixed $valor): ?DateTimeImmutable {
        if (!is_string($valor)) {
            return null;
        }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        return $fecha !== false && $fecha->format('Y-m-d') === $valor ? $fecha : null;
    }

    /**
     * Parseo estricto: createFromFormat acepta "2027-02-31 25:61:61" y lo
     * desborda al mes siguiente, asi que se exige que el valor sobreviva al
     * ida y vuelta.
     */
    public static function parsearFechaHora(mixed $valor): ?DateTimeImmutable {
        if (!is_string($valor)) {
            return null;
        }
        foreach (self::FORMATOS_FECHA_HORA as $formato) {
            $fecha = DateTimeImmutable::createFromFormat('!' . $formato, $valor);
            if ($fecha !== false && $fecha->format($formato) === $valor) {
                return $fecha;
            }
        }
        return null;
    }

    private static function textoConPatron(int $max, string $patron, string $mensaje): Closure {
        return static function (mixed $valor) use ($max, $patron, $mensaje): ?string {
            if (!is_string($valor)) {
                return "Debe ser una cadena de texto";
            }
            $valor = trim($valor);
            if (mb_strlen($valor) > $max) {
                return "No puede contener más de {$max} caracteres";
            }
            return preg_match($patron, $valor) === 1 ? null : $mensaje;
        };
    }
}
