<?php
namespace App\Admin\DTOs\Request;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "BajaUsuarioRequest", required: ["motivo"])]
class BajaUsuarioRequest {
    public function __construct(
        #[OA\Property(description: "Queda registrado; no se le envia a la persona", example: "Dejó la clínica")]
        public readonly string $motivo,
        #[OA\Property(property: "cancelar_reservas", type: "boolean", description: "Confirma la cancelacion de sus reservas futuras", example: false)]
        public readonly bool $cancelarReservas = false,
    ) {}
}
