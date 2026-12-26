<?php

namespace AppConfig;

use Dotenv\Dotenv;

/**
 * Punto unico de carga de la configuracion del entorno.
 *
 * Lo invocan los puntos de entrada (public/index.php y los scripts de cron)
 * antes de tocar cualquier otra cosa, asi ninguna clase depende de que otra
 * haya cargado el .env primero.
 */
final class Env {
    private const TIMEZONE_DEFAULT = 'America/Argentina/Buenos_Aires';

    private static bool $loaded = false;

    public static function load(): void {
        if (self::$loaded) {
            return;
        }

        // safeLoad: en produccion las variables pueden venir del entorno real
        // y no de un archivo .env.
        Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

        // Las reglas de negocio comparan fechas contra "ahora" (reservas en el
        // pasado, cancelacion con 24hs), asi que PHP y MySQL tienen que
        // compartir la zona horaria de la clinica y no la del servidor.
        $timezone = self::get('APP_TIMEZONE', self::TIMEZONE_DEFAULT);
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw new \RuntimeException("APP_TIMEZONE invalida: {$timezone}");
        }
        date_default_timezone_set($timezone);

        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): ?string {
        $value = $_ENV[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        return $value;
    }

    /**
     * @throws \RuntimeException si la variable no esta definida
     */
    public static function require(string $key): string {
        $value = self::get($key);
        if ($value === null) {
            throw new \RuntimeException("Falta la variable de entorno {$key}");
        }
        return $value;
    }
}
