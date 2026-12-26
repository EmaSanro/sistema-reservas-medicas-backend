<?php
namespace App\Admin\Exceptions;

use App\Reservas\DTOs\Response\RespuestaReserva;
use App\Shared\Exceptions\AppException;

/**
 * La cuenta tiene turnos por delante. No es un error definitivo: el panel
 * muestra la lista y repite el pedido con cancelar_reservas = true.
 */
class ReservasFuturasException extends AppException {

    public const CODIGO = "RESERVAS_FUTURAS";

    /** @param list<RespuestaReserva> $reservas */
    public function __construct(private readonly array $reservas) {
        parent::__construct("La cuenta tiene reservas futuras. Confirmá si querés cancelarlas y darla de baja.");
    }

    public function getStatusCode(): int {
        return 409;
    }

    public function getSafeMessage(): string {
        return $this->message;
    }

    public function getErrorCode(): ?string {
        return self::CODIGO;
    }

    public function getExtra(): array {
        return ["reservas" => $this->reservas];
    }
}
