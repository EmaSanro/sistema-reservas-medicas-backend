<?php
namespace App\Middleware;

use App\Shared\Exceptions\DemasiadasSolicitudesException;
use AppConfig\Env;

/**
 * Tope de pedidos EN CURSO por usuario y por IP. Apache atiende una cantidad
 * fija de pedidos a la vez: sin esto, una sola persona (o un bug del frontend)
 * puede ocuparlos todos y dejar esperando al resto.
 *
 * Cada pedido toma un lugar bloqueando un archivo (flock). No hay contador que
 * se desincronice: el sistema operativo suelta el bloqueo cuando el pedido
 * termina, incluso si el proceso muere.
 *
 * El tope vale por servidor. Si no se puede usar el directorio, deja pasar.
 */
final class LimiteSimultaneo {
    private const POR_IP = 40;
    private const POR_USUARIO = 10;

    /** Acota la cantidad de archivos: dos claves pueden compartir grupo, y en ese caso comparten el tope. */
    private const GRUPOS = 4096;

    /** @var list<resource> abiertos hasta el fin del pedido: cerrarlos suelta el lugar */
    private static array $lugares = [];

    /** @throws DemasiadasSolicitudesException */
    public static function porIp(string $ip): void {
        self::exigir("ip-{$ip}", self::maximo('MAX_SIMULTANEAS_IP', self::POR_IP));
    }

    /** @throws DemasiadasSolicitudesException */
    public static function porUsuario(int $id): void {
        self::exigir("usuario-{$id}", self::maximo('MAX_SIMULTANEAS_USUARIO', self::POR_USUARIO));
    }

    /**
     * Toma uno de los $maximo lugares de $clave, sin esperar.
     *
     * @return resource|null|false el lugar, null si estan todos ocupados o false si no se pudo verificar
     */
    public static function tomarLugar(string $clave, int $maximo, string $directorio): mixed {
        if (!is_dir($directorio) && !@mkdir($directorio, 0700, true) && !is_dir($directorio)) {
            return false;
        }

        $grupo = crc32($clave) % self::GRUPOS;
        for ($i = 0; $i < $maximo; $i++) {
            $archivo = @fopen("{$directorio}/{$grupo}-{$i}", 'c');
            if ($archivo === false) {
                return false;
            }
            if (flock($archivo, LOCK_EX | LOCK_NB)) {
                return $archivo;
            }
            fclose($archivo);
        }

        return null;
    }

    private static function exigir(string $clave, int $maximo): void {
        if ($maximo === 0) {
            return;
        }

        $lugar = self::tomarLugar($clave, $maximo, sys_get_temp_dir() . '/api-simultaneas');
        if ($lugar === null) {
            throw new DemasiadasSolicitudesException();
        }
        if ($lugar === false) {
            error_log("No se pudo verificar el limite de solicitudes simultaneas");
            return;
        }
        self::$lugares[] = $lugar;
    }

    /** 0 desactiva el tope; un valor mal escrito usa el default. */
    private static function maximo(string $variable, int $default): int {
        $valor = Env::get($variable);
        return $valor !== null && ctype_digit($valor) ? (int) $valor : $default;
    }
}
