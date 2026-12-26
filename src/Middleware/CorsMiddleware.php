<?php
namespace App\Middleware;

use AppConfig\Env;

/**
 * CORS con lista blanca de origenes.
 *
 * Los origenes permitidos salen de CORS_ALLOWED_ORIGINS (separados por coma).
 * Solo se refleja el Origin si coincide exactamente con uno de la lista: nunca
 * se responde "*" porque la API se consume con el header Authorization.
 */
final class CorsMiddleware {
    private const ORIGENES_DEFAULT = 'http://localhost:4200,http://localhost:5500';

    public static function handle(): void {
        // La respuesta depende del Origin: sin Vary un cache intermedio podria
        // servirle a un origen los headers calculados para otro.
        header('Vary: Origin');

        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if ($origin !== null && in_array($origin, self::origenesPermitidos(), true)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
            header('Access-Control-Expose-Headers: Retry-After, Content-Disposition');
            header('Access-Control-Max-Age: 600');
        }

        // El preflight no lleva credenciales ni llega al router: se responde
        // aca. Si el origen no esta permitido, la falta de headers lo bloquea.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    /**
     * @return list<string>
     */
    private static function origenesPermitidos(): array {
        $configurados = Env::get('CORS_ALLOWED_ORIGINS', self::ORIGENES_DEFAULT);

        return array_values(array_filter(array_map(
            static fn(string $origen): string => rtrim(trim($origen), '/'),
            explode(',', $configurados)
        )));
    }
}
