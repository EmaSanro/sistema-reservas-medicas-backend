<?php
namespace Tests\Unit;

use AppConfig\SoporteConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SoporteConfigTest extends TestCase
{
    private const CLAVES = ['SOPORTE_EMAIL', 'SOPORTE_TELEFONO', 'SOPORTE_HORARIO'];

    /** @var array<string, mixed> */
    private array $envOriginal = [];

    protected function setUp(): void
    {
        foreach (self::CLAVES as $clave) {
            $this->envOriginal[$clave] = $_ENV[$clave] ?? null;
            unset($_ENV[$clave]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->envOriginal as $clave => $valor) {
            if ($valor === null) {
                unset($_ENV[$clave]);
            } else {
                $_ENV[$clave] = $valor;
            }
        }
    }

    public function testSinConfiguracionNoHayContacto(): void
    {
        $this->assertSame([], SoporteConfig::contacto());
    }

    public function testDevuelveLosDatosValidosRecortados(): void
    {
        $_ENV['SOPORTE_EMAIL'] = '  soporte@clinica.com ';
        $_ENV['SOPORTE_TELEFONO'] = '+54 291 450-0000';
        $_ENV['SOPORTE_HORARIO'] = 'Lunes a viernes de 8 a 18';

        $this->assertSame([
            'email' => 'soporte@clinica.com',
            'telefono' => '+54 291 450-0000',
            'horario' => 'Lunes a viernes de 8 a 18',
        ], SoporteConfig::contacto());
    }

    public function testIgnoraLosValoresVacios(): void
    {
        $_ENV['SOPORTE_EMAIL'] = '   ';
        $_ENV['SOPORTE_TELEFONO'] = '';
        $_ENV['SOPORTE_HORARIO'] = 'Lunes a viernes';

        $this->assertSame(['horario' => 'Lunes a viernes'], SoporteConfig::contacto());
    }

    #[DataProvider('valoresInvalidos')]
    public function testDescartaLosValoresConFormatoInvalido(string $clave, string $valor): void
    {
        $_ENV[$clave] = $valor;
        // El valor descartado queda registrado para quien opera el sistema.
        $this->expectErrorLog();

        $this->assertSame([], SoporteConfig::contacto());
    }

    public static function valoresInvalidos(): array
    {
        return [
            'email sin dominio' => ['SOPORTE_EMAIL', 'soporte@'],
            'email con html' => ['SOPORTE_EMAIL', '<script>@x.com'],
            'email demasiado largo' => ['SOPORTE_EMAIL', str_repeat('a', 150) . '@x.com'],
            'telefono con letras' => ['SOPORTE_TELEFONO', '0800-SOPORTE'],
            'telefono muy corto' => ['SOPORTE_TELEFONO', '123'],
            'telefono como link' => ['SOPORTE_TELEFONO', 'javascript:alert(1)'],
            'horario con salto de linea' => ['SOPORTE_HORARIO', "Lunes\nMartes"],
            'horario demasiado largo' => ['SOPORTE_HORARIO', str_repeat('a', 101)],
        ];
    }
}
