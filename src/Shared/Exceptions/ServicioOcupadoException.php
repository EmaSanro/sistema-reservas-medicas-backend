<?php
namespace App\Shared\Exceptions;

use PDOException;
use Throwable;

/**
 * El sistema no pudo atender el pedido ahora, pero reintentar tiene sentido:
 * la base no responde, no acepta mas conexiones o un dato esta tomado por otra
 * operacion. Es un 503 con Retry-After y no un 500, que significa "hay un bug".
 */
class ServicioOcupadoException extends AppException {
    private const REINTENTAR_EN_SEGUNDOS = 3;

    /** Codigos de MySQL que se resuelven solos con el tiempo. */
    private const CODIGOS_TRANSITORIOS = [
        1040, // demasiadas conexiones
        1205, // se agoto la espera de un bloqueo
        1213, // deadlock
        2002, // no se pudo conectar
        2006, // el servidor cerro la conexion
        2013, // se perdio la conexion durante la consulta
        3024, // la consulta supero max_execution_time
    ];

    public function __construct(?Throwable $previous = null) {
        parent::__construct("El sistema está ocupado. Probá de nuevo en unos segundos.", 0, $previous);
    }

    /** Recorre tambien las causas: la excepcion de conexion envuelve a la original. */
    public static function esTransitorio(Throwable $e): bool {
        do {
            if ($e instanceof PDOException && in_array((int) ($e->errorInfo[1] ?? $e->getCode()), self::CODIGOS_TRANSITORIOS, true)) {
                return true;
            }
        } while ($e = $e->getPrevious());

        return false;
    }

    public function getStatusCode(): int {
        return 503;
    }

    public function getSafeMessage(): string {
        return $this->message;
    }

    public function getHeaders(): array {
        return ["Retry-After" => (string) self::REINTENTAR_EN_SEGUNDOS];
    }

    public function getErrorCode(): ?string {
        return "SERVICIO_OCUPADO";
    }
}
