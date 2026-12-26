<?php
namespace App\Auth\DTOs\Response;

use OpenApi\Attributes as OA;

/**
 * Solo documentacion: describe el cuerpo de un 401 tal como lo arma el
 * ErrorMiddleware. No se instancia.
 */
#[OA\Schema(
    schema: "ErrorAutenticacion",
    required: ["message"],
    description: "Cuerpo de un 401. Si la cuenta esta dada de baja trae code USUARIO_INACTIVO y, si la clinica los configuro, sus datos de contacto para reactivarla."
)]
final class ErrorAutenticacion {
    #[OA\Property(example: "Token invalido o expirado")]
    public string $message;

    #[OA\Property(
        description: "Presente solo cuando la cuenta esta dada de baja",
        enum: ["USUARIO_INACTIVO"],
        example: "USUARIO_INACTIVO"
    )]
    public ?string $code;

    #[OA\Property(
        description: "Contacto de la clinica. Cada dato es opcional y la clave se omite si no hay ninguno configurado.",
        properties: [
            new OA\Property(property: "email", type: "string", format: "email", example: "soporte@clinica.com"),
            new OA\Property(property: "telefono", type: "string", example: "+54 291 450-0000"),
            new OA\Property(property: "horario", type: "string", example: "Lunes a viernes de 8 a 18"),
        ],
        type: "object"
    )]
    public ?array $contacto;

    private function __construct() { }
}
