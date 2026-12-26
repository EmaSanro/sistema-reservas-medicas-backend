<?php
namespace Tests\Unit;

use App\Shared\Exceptions\ServicioOcupadoException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServicioOcupadoTest extends TestCase {

    /** @return array<string, array{int, bool}> */
    public static function codigos(): array {
        return [
            'demasiadas conexiones' => [1040, true],
            'espera de bloqueo agotada' => [1205, true],
            'deadlock' => [1213, true],
            'consulta demasiado larga' => [3024, true],
            'duplicado' => [1062, false],
            'credenciales de la base' => [1045, false],
            'error de sintaxis' => [1064, false],
        ];
    }

    #[DataProvider('codigos')]
    public function testSoloLoQueSeResuelveSoloEsTransitorio(int $codigo, bool $esperado): void {
        $e = new PDOException('x');
        $e->errorInfo = ['HY000', $codigo, 'x'];

        $this->assertSame($esperado, ServicioOcupadoException::esTransitorio($e));
    }

    public function testReconoceLaCausaDeUnErrorDeConexion(): void {
        $e = new PDOException('Error al conectar', 0, new PDOException('Connection refused', 2002));

        $this->assertTrue(ServicioOcupadoException::esTransitorio($e));
        $this->assertFalse(ServicioOcupadoException::esTransitorio(new RuntimeException('otro')));
    }
}
