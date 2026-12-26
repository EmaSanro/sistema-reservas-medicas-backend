<?php
namespace Tests\Unit;

use App\Admin\Validators\AdminValidator;
use App\Shared\Exceptions\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdminValidatorTest extends TestCase
{
    private const ALTA = ['rol' => 'Paciente', 'nombre' => 'Ana', 'apellido' => 'Sosa', 'email' => 'a@x.com', 'telefono' => '2915550000'];

    public function testAltaValida(): void
    {
        AdminValidator::validarAlta(self::ALTA);
        AdminValidator::validarAlta(['rol' => 'Profesional', 'profesion' => 'Cardiologa'] + self::ALTA);
        $this->addToAssertionCount(2);
    }

    public static function pedidosInvalidos(): iterable
    {
        yield 'profesional sin profesion' => ['validarAlta', ['rol' => 'Profesional'] + self::ALTA, 'profesion'];
        yield 'paciente con profesion' => ['validarAlta', ['profesion' => 'x'] + self::ALTA, 'profesion'];
        yield 'rol inexistente' => ['validarAlta', ['rol' => 'Root'] + self::ALTA, 'rol'];
        yield 'asunto con salto de linea' => ['validarCorreo', ['asunto' => "a\r\nBcc: b@x.com", 'mensaje' => 'm'], 'asunto'];
        yield 'baja sin motivo' => ['validarBaja', [], 'motivo'];
        yield 'cancelar_reservas como texto' => ['validarBaja', ['motivo' => 'x', 'cancelar_reservas' => 'true'], 'cancelar_reservas'];
        yield 'puerto SMTP sin cifrado' => ['validarSmtp', ['host' => 'smtp.x.com', 'port' => 25, 'from' => 'a@x.com', 'from_name' => 'X', 'password_actual' => 'p'], 'port'];
        yield 'host con esquema' => ['validarSmtp', ['host' => 'http://x.com/', 'port' => 465, 'from' => 'a@x.com', 'from_name' => 'X', 'password_actual' => 'p'], 'host'];
        yield 'contacto como array' => ['validarContacto', ['email' => ['x']], 'email'];
    }

    #[DataProvider('pedidosInvalidos')]
    public function testPedidoInvalidoSenalaElCampo(string $metodo, array $input, string $campo): void
    {
        try {
            AdminValidator::{$metodo}($input);
            $this->fail('Debia rechazarse');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campo, $e->getErrors());
        }
    }
}
