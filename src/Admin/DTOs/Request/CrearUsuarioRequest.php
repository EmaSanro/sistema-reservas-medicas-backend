<?php
namespace App\Admin\DTOs\Request;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "CrearUsuarioRequest", required: ["rol", "nombre", "apellido", "email", "telefono"])]
class CrearUsuarioRequest {
    public function __construct(
        #[OA\Property(enum: ["Paciente", "Profesional", "Admin"], example: "Profesional")]
        public readonly string $rol,
        #[OA\Property(example: "Roberto")]
        public readonly string $nombre,
        #[OA\Property(example: "Falcao")]
        public readonly string $apellido,
        #[OA\Property(example: "rfalcao@clinica.com")]
        public readonly string $email,
        #[OA\Property(example: "0984728910")]
        public readonly string $telefono,
        #[OA\Property(description: "Obligatoria para un profesional; no va en el resto", example: "Odontologo", nullable: true)]
        public readonly ?string $profesion = null,
    ) {}
}
