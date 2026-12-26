<?php
namespace Tests\Unit;

use App\Admin\Repository\AuditoriaConsultaRepository;
use App\Admin\Service\AuditoriaConsultaService;
use PHPUnit\Framework\TestCase;

final class AuditoriaConsultaServiceTest extends TestCase {

    private static function fila(int $id, ?string $detalle): array {
        return [
            "id" => $id, "operacion" => "paciente.consulta", "entidad" => "usuario", "entidad_id" => 3,
            "actor_id" => 9, "actor_nombre" => "Admin", "actor_rol" => "Admin", "resultado" => "exito",
            "detalle" => $detalle, "ip" => null, "created_at" => "2026-12-26 10:00:00",
        ];
    }

    public function testResuelveLosNombresEnUnaSolaConsulta(): void {
        $ana = ["id" => 3, "nombre" => "Ana Gómez", "rol" => "Paciente"];
        $luis = ["id" => 6, "nombre" => "Luis Paz", "rol" => "Profesional"];

        $repo = $this->createMock(AuditoriaConsultaRepository::class);
        $repo->method('listar')->willReturn(["total" => 3, "data" => [
            self::fila(3, '{"usuarios":[3,6]}'),
            self::fila(2, '{"usuarios":[3,99]}'),
            self::fila(1, null),
        ]]);
        $repo->expects($this->once())->method('personas')->with([3, 6, 99])->willReturn([3 => $ana, 6 => $luis]);

        $eventos = (new AuditoriaConsultaService($repo))->listar([], 1, 10)['data'];

        $this->assertSame([$ana, $luis], $eventos[0]->personas);
        $this->assertSame([$ana], $eventos[1]->personas, 'un id sin cuenta se omite');
        $this->assertSame([], $eventos[2]->personas);
    }

    public function testSinEventosNoFalla(): void {
        $repo = $this->createStub(AuditoriaConsultaRepository::class);
        $repo->method('listar')->willReturn(["total" => 0, "data" => []]);
        $repo->method('personas')->willReturn([]);

        $this->assertSame([], (new AuditoriaConsultaService($repo))->listar([], 1, 10)['data']);
    }
}
