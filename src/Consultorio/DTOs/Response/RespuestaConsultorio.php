<?php 

namespace App\Consultorio\DTOs\Response;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaConsultorio")]
class RespuestaConsultorio {
    #[OA\Property(example: 24)]
    public readonly int $id;
    #[OA\Property(example: "Avenida Lovamba 234")]
    public readonly string $direccion;
    #[OA\Property(example: "Santa fe")]
    public readonly string $ciudad;
    #[OA\Property(description: "Texto listo para mostrar. Para calcular con los horarios usar horario_apertura y horario_cierre.", example: "08:00 - 17:00")]
    public readonly string $horario;
    #[OA\Property(example: "08:00")]
    public readonly string $horario_apertura;
    #[OA\Property(example: "17:00")]
    public readonly string $horario_cierre;
    #[OA\Property(example: 12)]
    public readonly int|null $idprofesional;

    public function __construct(int $id, string $direccion, string $ciudad, string $horarioApertura, string $horarioCierre, int|null $idprofesional) {
        $this->id = $id;
        $this->direccion = $direccion;
        $this->ciudad = $ciudad;
        $this->horario = "{$horarioApertura} - {$horarioCierre}";
        $this->horario_apertura = $horarioApertura;
        $this->horario_cierre = $horarioCierre;
        $this->idprofesional = $idprofesional;
    }
}