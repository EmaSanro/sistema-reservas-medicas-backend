<?php
namespace App\Admin\DTOs\Request;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "CorreoRequest", required: ["asunto", "mensaje"])]
class CorreoRequest {
    public function __construct(
        #[OA\Property(example: "Cambio de horario", maxLength: 150)]
        public readonly string $asunto,
        #[OA\Property(description: "Texto plano", example: "Hola, ...", maxLength: 5000)]
        public readonly string $mensaje,
    ) {}
}
