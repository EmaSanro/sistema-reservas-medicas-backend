<?php
namespace Tests\Unit;

use App\Pacientes\Validators\PacienteSearchValidator;
use App\Reservas\Validators\ReservaSearchValidator;
use App\Shared\Exceptions\ValidationException;
use App\Shared\Search\LikeEscaper;
use App\Shared\Search\SearchQueryBuilder;
use PHPUnit\Framework\TestCase;

final class SearchTest extends TestCase
{
    public function testSoloSeAceptanFiltrosDeLaListaBlanca(): void
    {
        $this->expectException(ValidationException::class);
        PacienteSearchValidator::validar(['password' => 'x']);
    }

    public function testUnNombreDeColumnaInyectadoNoLlegaAlSql(): void
    {
        try {
            PacienteSearchValidator::validar(['nombre; DROP TABLE usuario' => 'x']);
            $this->fail('Debio rechazar el filtro');
        } catch (ValidationException $e) {
            $this->assertCount(1, $e->getErrors());
        }
    }

    public function testLosValoresNoStringSeRechazan(): void
    {
        $this->expectException(ValidationException::class);
        PacienteSearchValidator::validar(['nombre' => ['a', 'b']]);
    }

    public function testLosComodinesDeLikeSeEscapan(): void
    {
        $this->assertSame('50\\%\\_off\\\\', LikeEscaper::escape('50%_off\\'));
    }

    public function testElValorViajaComoParametroYNoEnElSql(): void
    {
        $filtros = PacienteSearchValidator::validar(['email' => "a' OR '1'='1"]);
        $built = SearchQueryBuilder::build(PacienteSearchValidator::definitions(), $filtros);

        $this->assertSame(['email LIKE :filtro_email'], $built['where']);
        $this->assertSame(["%a' OR '1'='1%"], array_values($built['params']));
    }

    public function testFiltrosDeReservaValidanSuFormato(): void
    {
        $this->assertSame(['estado' => 'Confirmada'], ReservaSearchValidator::validar(['estado' => 'Confirmada']));

        $this->expectException(ValidationException::class);
        ReservaSearchValidator::validar(['idprofesional' => '6 OR 1=1']);
    }
}
