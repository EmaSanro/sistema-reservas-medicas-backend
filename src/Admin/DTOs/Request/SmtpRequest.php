<?php
namespace App\Admin\DTOs\Request;

use OpenApi\Attributes as OA;
use SensitiveParameter;

#[OA\Schema(schema: "SmtpRequest", required: ["host", "port", "from", "from_name", "password_actual"])]
class SmtpRequest {
    public function __construct(
        #[OA\Property(example: "smtp.gmail.com")]
        public readonly string $host,
        #[OA\Property(description: "465 usa SSL y 587 usa TLS", enum: [465, 587], example: 465)]
        public readonly int $port,
        #[OA\Property(example: "avisos@clinica.com")]
        public readonly string $from,
        #[OA\Property(property: "from_name", type: "string", example: "Clínica San Martín")]
        public readonly string $fromName,
        #[OA\Property(property: "password_actual", type: "string", description: "Contraseña del admin que hace el cambio")]
        #[SensitiveParameter] public readonly string $passwordActual,
        #[OA\Property(description: "Solo escritura. Vacio conserva el actual", writeOnly: true)]
        #[SensitiveParameter] public readonly string $usuario = '',
        #[OA\Property(description: "Solo escritura. Vacio conserva la actual; obligatoria si cambia el servidor, el puerto o el usuario", writeOnly: true)]
        #[SensitiveParameter] public readonly string $password = '',
    ) {}
}
