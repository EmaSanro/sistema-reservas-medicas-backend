<?php
namespace App\Middleware;

use App\Shared\Exceptions\AlreadyExistsException;
use App\Shared\Exceptions\AppException;
use App\Shared\Exceptions\BusinessValidationException;
use App\Shared\Exceptions\ServicioOcupadoException;
use App\Shared\Exceptions\ValidationException;

class ErrorMiddleware {
    private const SEVERIDADES_NO_FATALES = E_DEPRECATED | E_USER_DEPRECATED;

    public static function handle(): void {
        set_exception_handler([self::class, 'handleException']);
        set_error_handler([self::class, 'handleError']);
    }

    public static function handleException(\Throwable $e): void {
        if (!$e instanceof AppException && ServicioOcupadoException::esTransitorio($e)) {
            self::logException($e);
            $e = new ServicioOcupadoException($e);
        }

        // Si es una excepción de la app
        if ($e instanceof AppException) {
            $body = [
                'message' => $e->getSafeMessage()
            ];

            if($e instanceof ValidationException) {
                $body["errors"] = $e->getErrors();
            }

            if($e instanceof BusinessValidationException && $e->getField() !== null) {
                $body["errors"] = [$e->getField() => $e->getSafeMessage()];
            }

            if($e instanceof AlreadyExistsException) {
                $body["errors"] = [$e->getField() => $e->getSafeMessage()];
            }

            if ($e->getErrorCode() !== null) {
                $body["code"] = $e->getErrorCode();
            }

            // "+=" conserva las claves ya presentes: un extra no puede pisar
            // el mensaje, el codigo ni los errores por campo.
            $body += $e->getExtra();

            self::jsonResponse($e->getStatusCode(), $body, $e->getHeaders());
            return;
        }

        // Excepciones no controladas: el detalle va solo al log, nunca al cliente.
        self::logException($e);
        self::jsonResponse(500, ['message' => 'Error interno del servidor']);
    }

    public static function handleError(int $severity, string $message, string $file, int $line): bool {
        // Respeta error_reporting y el operador @.
        if (!(error_reporting() & $severity)) {
            return false;
        }

        // Una deprecacion (propia o de una dependencia) no es motivo para
        // cortar el request: se registra y se sigue.
        if ($severity & self::SEVERIDADES_NO_FATALES) {
            error_log("Deprecated: {$message} en {$file}:{$line}");
            return true;
        }

        // Convertir errores PHP en excepciones
        throw new \ErrorException($message, 0, $severity, $file, $line);
    }

    private static function logException(\Throwable $e): void {
        do {
            error_log(sprintf(
                "%s: %s en %s:%d",
                get_class($e),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
        } while ($e = $e->getPrevious());
    }

    /**
     * @param array<string, mixed> $body Cuerpo de la respuesta, siempre con la clave "message"
     * @param array<string, string> $headers Headers adicionales (ej. Retry-After en un 429)
     */
    private static function jsonResponse(int $statusCode, array $body, array $headers = []): void {
        // Si ya se habia empezado a emitir otra respuesta (ej. la descarga de
        // un archivo) no se puede cambiar el status ni los headers.
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');

            foreach ($headers as $nombre => $valor) {
                header("{$nombre}: {$valor}");
            }
        }

        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
