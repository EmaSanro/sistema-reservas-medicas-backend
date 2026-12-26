<?php
namespace App\Auth\DTOs\Request;

use OpenApi\Attributes as OA;
use SensitiveParameter;

#[OA\Schema(
    schema: "CambiarPasswordRequest",
    required: ["password_actual", "password_nueva"]
)]
class CambiarPasswordRequest {
    public function __construct(
        #[OA\Property(property: "password_actual", type: "string", example: "Temporal123abc")]
        #[SensitiveParameter] public readonly string $passwordActual,
        #[OA\Property(property: "password_nueva", type: "string", description: "Minimo 8 caracteres, con mayuscula, minuscula y digito", example: "MiClaveNueva1")]
        #[SensitiveParameter] public readonly string $passwordNueva,
    ) {}
}
