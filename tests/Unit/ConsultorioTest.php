<?php
namespace Tests\Unit;

use App\Consultorio\Model\Consultorio;
use App\Shared\Exceptions\BusinessValidationException;
use PHPUnit\Framework\TestCase;

final class ConsultorioTest extends TestCase
{
    public function testNoSePuedeCrearConHorarioInvertido(): void
    {
        $this->expectException(BusinessValidationException::class);
        Consultorio::create('Tandil', 'Calle 1', '18:00', '09:00', null);
    }

    public function testUnaActualizacionParcialNoPuedeInvertirElHorario(): void
    {
        $consultorio = Consultorio::create('Tandil', 'Calle 1', '08:00', '16:00', null);
        $consultorio->setHorarioApertura('23:00');

        $this->expectException(BusinessValidationException::class);
        $consultorio->validarHorarios();
    }

    public function testRechazaHorariosMalFormados(): void
    {
        $this->expectException(BusinessValidationException::class);
        Consultorio::create('Tandil', 'Calle 1', '8am', '16:00', null);
    }

    public function testAtiendeEntre(): void
    {
        $consultorio = Consultorio::create('Tandil', 'Calle 1', '08:00', '16:00', 6);

        $this->assertTrue($consultorio->atiendeEntre('08:00', '08:30'));
        $this->assertTrue($consultorio->atiendeEntre('15:30', '16:00'), 'ultimo turno del dia');
        $this->assertFalse($consultorio->atiendeEntre('15:45', '16:15'), 'termina despues del cierre');
        $this->assertFalse($consultorio->atiendeEntre('07:45', '08:15'), 'empieza antes de abrir');
        $this->assertFalse($consultorio->atiendeEntre('03:17', '03:47'));
    }
}
