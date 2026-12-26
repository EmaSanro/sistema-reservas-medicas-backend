<?php
namespace Tests\Unit;

use App\Shared\Validators\Reglas;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReglasTest extends TestCase
{
    #[DataProvider('nombresValidos')]
    public function testNombreAceptaNombresReales(string $nombre): void
    {
        $this->assertNull(Reglas::nombre(50)($nombre));
    }

    public static function nombresValidos(): array
    {
        return [['Juan'], ['María José'], ['Muñoz'], ['Güemes'], ["O'Connor"], ['Pérez-Gómez'], ['  Ana  ']];
    }

    #[DataProvider('nombresInvalidos')]
    public function testNombreRechazaLoQueNoEsUnNombre(mixed $valor): void
    {
        $this->assertNotNull(Reglas::nombre(50)($valor));
    }

    public static function nombresInvalidos(): array
    {
        return [
            'digitos' => ['Juan2'],
            'html' => ['<b>Juan</b>'],
            'array' => [['Juan']],
            'numero' => [123],
            'bool' => [true],
            'doble espacio' => ['Juan  Carlos'],
            'muy largo' => [str_repeat('a', 51)],
        ];
    }

    public function testDireccionAceptaPuntuacionHabitual(): void
    {
        $regla = Reglas::direccion(100);

        $this->assertNull($regla('Av. San Martín 1250, Piso 2 - Of. 5'));
        $this->assertNull($regla('9 de Julio'));
        $this->assertNotNull($regla('Calle <script>'));
        $this->assertNotNull($regla(['Calle 1']));
    }

    public function testEmail(): void
    {
        $regla = Reglas::email(150);

        $this->assertNull($regla('ana@clinica.com'));
        $this->assertNotNull($regla('ana@'));
        $this->assertNotNull($regla(['ana@clinica.com']));
        // filter_var acepta hasta 254 caracteres; la columna, 150.
        $this->assertNotNull($regla(str_repeat('a', 60) . '@' . str_repeat('b', 60) . '.' . str_repeat('c', 60) . '.com'));
    }

    public function testTelefonoAceptaStringONumero(): void
    {
        $regla = Reglas::telefono();

        $this->assertNull($regla('2914501234'));
        $this->assertNull($regla(2914501234));
        $this->assertNotNull($regla('123'));
        $this->assertNotNull($regla('29145-01234'));
        $this->assertNotNull($regla(['2914501234']));
    }

    public function testPasswordSoloValidaTipoYLargoMaximo(): void
    {
        $regla = Reglas::password();

        $this->assertNull($regla('Abcdef12'));
        $this->assertNotNull($regla(12345678));
        $this->assertNotNull($regla(str_repeat('a', 73)));
    }

    public function testTextoRechazaCaracteresDeControlYExcesoDeBytes(): void
    {
        $this->assertNull(Reglas::texto(150)("Dolor crónico,\nrevisión"));
        $this->assertNotNull(Reglas::texto(150)("nulo\x00oculto"));
        $this->assertNotNull(Reglas::texto(150)(str_repeat('a', 151)));
        $this->assertNotNull(Reglas::texto(1000, 10)(str_repeat('ñ', 6)), '6 ñ son 12 bytes');
        $this->assertNotNull(Reglas::texto(150)(['x']));
    }

    public function testHorario(): void
    {
        $regla = Reglas::horario();

        $this->assertNull($regla('09:00'));
        $this->assertNotNull($regla('9:00'));
        $this->assertNotNull($regla('25:00'));
        $this->assertNotNull($regla('09:00:00'));
        $this->assertNotNull($regla(900));
        $this->assertNotNull($regla(['09:00']));
    }

    public function testFechaHoraFutura(): void
    {
        $regla = Reglas::fechaHoraFutura();
        $manana = date('Y-m-d', strtotime('+1 day'));

        $this->assertNull($regla("{$manana} 10:00:00"));
        $this->assertNull($regla("{$manana} 10:00"), 'los segundos son opcionales');
        $this->assertNotNull($regla("{$manana} 10:00:01"), 'no se aceptan segundos distintos de 00');
        $this->assertNotNull($regla('2020-01-01 10:00:00'), 'pasado');
        $this->assertNotNull($regla('2099-02-31 10:00:00'), 'createFromFormat desbordaria al 3 de marzo');
        $this->assertNotNull($regla('2099-01-01 25:61:00'));
        $this->assertNotNull($regla('mañana'));
        $this->assertNotNull($regla(20990101));
        $this->assertNotNull($regla(['2099-01-01 10:00:00']));
    }

    public function testFechaDesdeHoy(): void
    {
        $regla = Reglas::fechaDesdeHoy(180);

        $this->assertNull($regla(date('Y-m-d')), 'hoy');
        $this->assertNull($regla(date('Y-m-d', strtotime('+180 days'))));
        $this->assertNotNull($regla(date('Y-m-d', strtotime('+181 days'))));
        $this->assertNotNull($regla(date('Y-m-d', strtotime('-1 day'))));
        $this->assertNotNull($regla('2099-02-31'));
        $this->assertNotNull($regla('2026-12-24 10:00'));
        $this->assertNotNull($regla(['2026-12-24']));
    }

    public function testEnteroPositivoYEnLista(): void
    {
        $this->assertNull(Reglas::enteroPositivo()(7));
        $this->assertNull(Reglas::enteroPositivo()('7'));
        $this->assertNotNull(Reglas::enteroPositivo()(0));
        $this->assertNotNull(Reglas::enteroPositivo()(6.5));
        $this->assertNotNull(Reglas::enteroPositivo()('7 OR 1=1'));

        $this->assertNull(Reglas::enLista(['A', 'B'])('A'));
        $this->assertNotNull(Reglas::enLista(['A', 'B'])('a'));
        $this->assertNotNull(Reglas::enLista(['A', 'B'])(['A']));
    }
}
