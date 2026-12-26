<?php
namespace Tests\Unit;

use App\Auth\Model\Roles;
use App\Auth\Model\Usuario;
use App\Shared\Exceptions\BusinessValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsuarioTest extends TestCase
{
    private function crear(string $password, string $email = 'ana@clinica.com'): Usuario
    {
        return Usuario::create('Ana', 'Suárez', Roles::PACIENTE, $email, '2914501234', $password);
    }

    public function testAceptaUnaPasswordQueCumpleLaPolitica(): void
    {
        $this->assertSame('Ana', $this->crear('Abcdef12')->getNombre());
    }

    #[DataProvider('passwordsInvalidas')]
    public function testRechazaPasswordsDebiles(string $password): void
    {
        $this->expectException(BusinessValidationException::class);
        $this->crear($password);
    }

    public static function passwordsInvalidas(): array
    {
        return [
            'corta' => ['Abc12'],
            'sin mayuscula' => ['abcdef12'],
            'sin minuscula' => ['ABCDEF12'],
            'sin digito' => ['Abcdefgh'],
            'mas de 72 bytes (bcrypt la truncaria)' => ['Aa1' . str_repeat('x', 70)],
        ];
    }

    public function testRechazaEmailMasLargoQueLaColumna(): void
    {
        $this->expectException(BusinessValidationException::class);
        $this->crear('Abcdef12', str_repeat('a', 145) . '@x.com');
    }
}
