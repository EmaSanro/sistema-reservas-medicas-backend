<?php
namespace App\Admin\Service;

use App\Admin\DTOs\Request\BajaUsuarioRequest;
use App\Admin\DTOs\Response\RespuestaBaja;
use App\Admin\Exceptions\OperacionPropiaException;
use App\Admin\Exceptions\ReservasFuturasException;
use App\Admin\Mapper\AdminMapper;
use App\Admin\Model\TipoCorreo;
use App\Admin\Repository\AdminUsuariosRepository;
use App\Admin\Repository\CorreosRepository;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Exceptions\UserAlreadyInactiveException;
use App\Auth\Exceptions\UsuarioNotFoundException;
use App\Auth\Model\Roles;
use App\Reservas\Mapper\ReservaMapper;
use App\Reservas\Model\ReservaConParticipantes;
use App\Reservas\Repository\ReservasRepository;
use App\Security\UsuarioAutenticado;
use App\Shared\Exceptions\ConflictException;

/**
 * Baja de una cuenta. Si tiene turnos por delante no hace nada hasta que el
 * admin lo confirme; confirmada, cancela los turnos, desactiva la cuenta y deja
 * los avisos encolados en una sola transaccion. Los correos salen despues:
 * que fallen no deshace la baja.
 */
class BajaUsuarioService {

    public function __construct(
        private AdminUsuariosRepository $repo,
        private ReservasRepository $reservas,
        private CorreosRepository $correosRepo,
        private CorreosService $correos,
        private AuditoriaService $auditoria,
    ) {}

    public function darDeBaja(int $id, BajaUsuarioRequest $request, UsuarioAutenticado $admin): RespuestaBaja {
        if ($id === $admin->id) {
            throw new OperacionPropiaException("No podés dar de baja tu propia cuenta");
        }

        $previo = $this->repo->obtener($id);
        if ($previo === null) {
            throw new UsuarioNotFoundException($id);
        }

        [$canceladas, $avisos] = $this->repo->enTransaccion(fn(): array => $this->aplicar($id, $previo["rol"], $request, $admin));

        $this->auditar($id, $previo["rol"], $request, $canceladas);
        $envios = $this->correos->enviarTanda($avisos);

        return new RespuestaBaja(
            AdminMapper::toRespuestaUsuario($this->repo->obtener($id)),
            count($canceladas),
            $envios,
        );
    }

    /**
     * @return array{0: list<ReservaConParticipantes>, 1: list<int>} turnos cancelados e ids de correos encolados
     */
    private function aplicar(int $id, string $rol, BajaUsuarioRequest $request, UsuarioAutenticado $admin): array {
        // Los admins se bloquean antes que la cuenta, siempre en el mismo orden:
        // dos admins dandose de baja entre si no pueden trabarse.
        if ($rol === Roles::ADMIN) {
            $activos = $this->repo->bloquearAdminsActivos();
            if (!in_array($admin->id, $activos, true) || array_diff($activos, [$id]) === []) {
                throw new ConflictException("Tiene que quedar al menos un administrador activo");
            }
        }

        $usuario = $this->repo->bloquear($id);
        if ($usuario === null) {
            throw new UsuarioNotFoundException($id);
        }
        if (!$usuario["activo"]) {
            throw new UserAlreadyInactiveException("La cuenta ya se encuentra inactiva");
        }

        // Con la fila bloqueada nadie puede sumarle turnos a esta lista.
        $futuras = $this->reservas->confirmadasFuturasDe($id);
        if ($futuras !== [] && !$request->cancelarReservas) {
            throw new ReservasFuturasException(array_map(ReservaMapper::toResponse(...), $futuras));
        }

        $canceladas = array_values(array_filter(
            $futuras,
            fn(ReservaConParticipantes $r): bool => $this->reservas->cancelarReserva($r->id)
        ));
        $this->repo->desactivar($id, $request->motivo);

        return [$canceladas, $this->encolarAvisos($id, $usuario["nombre"], $canceladas, $admin)];
    }

    /**
     * @param list<ReservaConParticipantes> $canceladas
     * @return list<int>
     */
    private function encolarAvisos(int $id, string $nombre, array $canceladas, UsuarioAutenticado $admin): array {
        $avisos = [$this->correosRepo->encolar(
            $id,
            TipoCorreo::BAJA,
            AvisosBaja::ASUNTO_BAJA,
            AvisosBaja::paraLaCuenta($id, $nombre, $canceladas),
            $admin->id,
        )];

        // Si la baja es de un profesional, cada paciente afectado se entera.
        $porPaciente = [];
        foreach ($canceladas as $reserva) {
            if ($reserva->idProfesional === $id) {
                $porPaciente[$reserva->idPaciente][] = $reserva;
            }
        }
        foreach ($porPaciente as $idPaciente => $turnos) {
            $avisos[] = $this->correosRepo->encolar(
                $idPaciente,
                TipoCorreo::TURNO_CANCELADO,
                AvisosBaja::ASUNTO_TURNOS,
                AvisosBaja::paraElPaciente($turnos),
                $admin->id,
            );
        }

        return $avisos;
    }

    /**
     * @param list<ReservaConParticipantes> $canceladas
     */
    private function auditar(int $id, string $rol, BajaUsuarioRequest $request, array $canceladas): void {
        $this->auditoria->registrar(Operacion::USUARIO_BAJA, $id, [
            "rol" => $rol,
            "motivo" => $request->motivo,
            "reservas_canceladas" => count($canceladas),
        ], [$id]);

        foreach ($canceladas as $reserva) {
            $this->auditoria->registrar(Operacion::RESERVA_CANCELACION, $reserva->id, [
                "fecha_reserva" => $reserva->fechaReserva,
                "motivo" => "baja de usuario",
            ], [$reserva->idPaciente, $reserva->idProfesional]);
        }
    }
}
