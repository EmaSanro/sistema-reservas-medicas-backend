<?php
namespace Tests\Unit;

use App\Auditoria\Model\Actor;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AuditoriaServiceTest extends TestCase
{
    public function testDiferenciasSoloTraeLoQueCambioYNuncaDatosSensibles(): void
    {
        $cambios = AuditoriaService::diferencias(
            ['nombre' => 'Ana', 'email' => 'a@x.com', 'password' => 'vieja'],
            ['nombre' => 'Ana', 'email' => 'b@x.com', 'password' => 'nueva'],
        );

        $this->assertSame(['email' => ['antes' => 'a@x.com', 'despues' => 'b@x.com']], $cambios);
    }

    public function testElEventoDescartaSecretosYNormalizaLosUsuarios(): void
    {
        $repo = $this->createMock(AuditoriaRepository::class);
        $repo->expects($this->once())->method('insertar')->with($this->callback(function (array $evento): bool {
            $this->assertSame('usuario.alta', $evento['operacion']);
            $this->assertSame('usuario', $evento['entidad']);
            $this->assertSame('Admin General', $evento['actor_nombre']);
            $this->assertSame(['rol' => 'Paciente', 'usuarios' => [5]], json_decode($evento['detalle'], true));
            return true;
        }));

        (new AuditoriaService($repo))->registrar(
            Operacion::USUARIO_ALTA,
            5,
            ['rol' => 'Paciente', 'password' => 'Secreta1', 'token' => 'abc'],
            [5, 5],
            actor: new Actor(9, 'Admin General', 'Admin'),
        );
    }

    public function testSiNoSePuedeGuardarUnCambioLaOperacionSigue(): void
    {
        $previo = ini_set('error_log', '/dev/null');
        try {
            $this->servicioConBaseCaida()->registrar(Operacion::RESERVA_CANCELACION, 1);
            $this->addToAssertionCount(1);
        } finally {
            ini_set('error_log', (string) $previo);
        }
    }

    public function testSiNoSePuedeRegistrarUnaLecturaClinicaNoSeEntrega(): void
    {
        $this->expectException(RuntimeException::class);
        $this->servicioConBaseCaida()->registrarLectura(Operacion::NOTA_CONSULTA, 1);
    }

    private function servicioConBaseCaida(): AuditoriaService
    {
        $repo = $this->createStub(AuditoriaRepository::class);
        $repo->method('insertar')->willThrowException(new RuntimeException('sin base'));

        return new AuditoriaService($repo);
    }
}
