<?php
namespace Tests\Unit;

use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;
use PHPUnit\Framework\TestCase;

final class ValidadorTest extends TestCase
{
    private function errores(array $input, array $requeridos = []): array
    {
        try {
            Validador::validar($input, ['nombre' => Reglas::nombre(50), 'email' => Reglas::email()], $requeridos);
            return [];
        } catch (ValidationException $e) {
            return $e->getErrors();
        }
    }

    public function testCampoRequeridoAusenteNuloOEnBlanco(): void
    {
        foreach ([[], ['nombre' => null], ['nombre' => ''], ['nombre' => '   ']] as $input) {
            $this->assertArrayHasKey('nombre', $this->errores($input, ['nombre']));
        }
    }

    public function testCampoOpcionalAusenteNoEsError(): void
    {
        $this->assertSame([], $this->errores([]));
        $this->assertSame([], $this->errores(['email' => null]));
    }

    public function testCampoOpcionalEnBlancoEsError(): void
    {
        // En un PATCH, "nombre": "" pisaria el nombre guardado con vacio.
        $this->assertArrayHasKey('nombre', $this->errores(['nombre' => '  ']));
    }

    public function testTiposInesperadosNoRompen(): void
    {
        $errores = $this->errores(['nombre' => ['a'], 'email' => 5], ['nombre', 'email']);

        $this->assertSame(['nombre', 'email'], array_keys($errores));
    }

    public function testCamposSinReglaSeIgnoran(): void
    {
        $this->assertSame([], $this->errores(['rol' => 'Admin', 'nombre' => 'Ana']));
    }
}
