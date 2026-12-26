<?php
namespace App\Auth\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "UsuarioActualResponse")]
class UsuarioActualResponse {
    #[OA\Property(example: 10)]
    public readonly int $id;
    #[OA\Property(example: "Alonso")]
    public readonly string $nombre;
    #[OA\Property(example: "Martinez")]
    public readonly string $apellido;
    #[OA\Property(example: "Paciente")]
    public readonly string $rol;
    #[OA\Property(example: "aMartinez@gmail.com")]
    public readonly string $email;
    #[OA\Property(example: "1234567890")]
    public readonly string $telefono;
    #[OA\Property(example: true)]
    public readonly bool $activo;
    #[OA\Property(description: "Solo para profesionales; null en el resto de los roles", example: null)]
    public readonly string|null $profesion;
    #[OA\Property(description: "true: la contraseña es temporal y hay que cambiarla antes de usar el resto de la API", example: false)]
    public readonly bool $debe_cambiar_password;

    public function __construct(int $id, string $nombre, string $apellido, string $rol, string $email, string $telefono, bool $activo, string|null $profesion, bool $debe_cambiar_password = false) {
        $this->id = $id;
        $this->nombre = $nombre;
        $this->apellido = $apellido;
        $this->rol = $rol;
        $this->email = $email;
        $this->telefono = $telefono;
        $this->activo = $activo;
        $this->profesion = $profesion;
        $this->debe_cambiar_password = $debe_cambiar_password;
    }
}
