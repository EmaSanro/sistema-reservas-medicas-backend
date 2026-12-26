<?php
namespace App\Security;

use App\Auth\Exceptions\InvalidTokenException;
use AppConfig\Env;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class JwtHandler {
    private const ALGORITMO = "HS256";
    private const DURACION_SEGUNDOS = 60 * 60;

    private static function getSecretKey(): string {
        return Env::require('SECRET_KEY');
    }

    public static function generateToken(mixed $data) {
        $time = time();

        $token = [
            "iat" => $time,
            "exp" => $time + self::DURACION_SEGUNDOS,
            "data" => $data
        ];

        return JWT::encode($token, self::getSecretKey(), self::ALGORITMO);
    }

    /**
     * Payload "data" de un token firmado por este backend, este vigente o
     * vencido; null si no hay token o la firma no es valida. No autoriza nada:
     * solo sirve para saber quien pregunta (ver AuthMiddleware::conoceRutaOculta).
     */
    public static function identificarToken(): ?object {
        $token = self::extraerBearerToken();
        if ($token === null) {
            return null;
        }

        $clave = new Key(self::getSecretKey(), self::ALGORITMO);

        try {
            $decoded = JWT::decode($token, $clave);
        } catch (ExpiredException $e) {
            // La firma se verifica antes que el vencimiento: el payload es legitimo.
            $decoded = $e->getPayload();
        } catch (\Throwable) {
            return null;
        }

        $data = $decoded->data ?? null;
        return is_object($data) && isset($data->id) && is_numeric($data->id) ? $data : null;
    }

    /**
     * Devuelve el payload "data" de un token valido y vigente.
     *
     * Solo prueba que el token fue emitido por este backend y no expiro: que
     * el usuario siga existiendo y activo lo verifica el AuthMiddleware.
     *
     * @throws InvalidTokenException
     */
    public static function validateToken(): object {
        $token = self::extraerBearerToken();
        if ($token === null) {
            throw new InvalidTokenException("Token no proporcionado");
        }

        // Fuera del try: una clave sin configurar es un error del servidor
        // (500), no un token invalido.
        $clave = new Key(self::getSecretKey(), self::ALGORITMO);

        try {
            $decoded = JWT::decode($token, $clave);
        } catch (\Throwable $e) {
            throw new InvalidTokenException("Token invalido o expirado");
        }

        $data = $decoded->data ?? null;
        if (!is_object($data) || !isset($data->id) || !is_numeric($data->id)) {
            throw new InvalidTokenException("Token invalido o expirado");
        }

        return $data;
    }

    /**
     * Los nombres de header HTTP no distinguen mayusculas (y HTTP/2 los manda
     * en minuscula), asi que no se puede buscar la clave "Authorization" tal cual.
     */
    private static function extraerBearerToken(): ?string {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;

        if ($header === null && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $nombre => $valor) {
                if (strcasecmp($nombre, 'Authorization') === 0) {
                    $header = $valor;
                    break;
                }
            }
        }

        if (!is_string($header) || !preg_match('/^Bearer\s+(\S+)$/i', trim($header), $coincidencia)) {
            return null;
        }

        return $coincidencia[1];
    }
}
