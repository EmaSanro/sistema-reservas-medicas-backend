<?php
namespace App\Pacientes\Service;

use App\Auditoria\Model\Actor;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Security\UsuarioAutenticado;
use App\Auth\Exceptions\ForbiddenException;
use App\Auth\Exceptions\UserAlreadyExistsException;
use App\Auth\Model\Usuario;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\RateLimiter;
use App\Pacientes\DTOs\Request\ActualizarPacienteRequest;
use App\Pacientes\DTOs\Request\CrearPacienteRequest;
use App\Pacientes\DTOs\Response\RespuestaPaciente;
use App\Pacientes\Exceptions\PacienteNotFoundException;
use App\Pacientes\Mapper\PacienteMapper;
use App\Pacientes\Repository\PacientesRepository;
use App\Shared\Exceptions\DuplicatedEntryException;

class PacientesService {

    public function __construct(
        private PacientesRepository $repo,
        private AuthRepository $authRepo,
        private RateLimiter $rateLimiter,
        private AuditoriaService $auditoria){ }

    public function listar(array $filtros, int $page, int $limit, UsuarioAutenticado $usuario): array {
        $paginated = $this->repo->listar($filtros, $page, $limit, self::alcance($usuario));
        $paginated['data'] = array_map(fn($paciente) => PacienteMapper::toResponse($paciente), $paginated['data']);
        return $paginated;
    }

    public function obtenerPorId(int $id, UsuarioAutenticado $usuario): RespuestaPaciente {
        // Un paciente que existe pero no fue atendido por este profesional da
        // el mismo 404 que uno inexistente: asi no se puede sondear que ids
        // corresponden a pacientes de la clinica.
        $paciente = $this->repo->obtenerPorId($id, self::alcance($usuario));
        if(!$paciente) {
            throw new PacienteNotFoundException($id);
        }
        if($id !== $usuario->id) {
            $this->auditoria->registrarLectura(Operacion::PACIENTE_CONSULTA, $id, [$id]);
        }
        return PacienteMapper::toResponse($paciente);
    }

    /**
     * Que pacientes puede ver el usuario: el admin, todos (null); cualquier
     * otro rol, solo los vinculados a el por una reserva. Por defecto se
     * restringe: un rol nuevo no hereda acceso a todos los pacientes.
     */
    private static function alcance(UsuarioAutenticado $usuario): ?int {
        return $usuario->esAdmin() ? null : $usuario->id;
    }

    public function registrarPaciente(CrearPacienteRequest $request, string $ip): RespuestaPaciente {
        $this->rateLimiter->checkRegistration($ip);

        // Se registra el intento antes de resolverlo: el abuso a frenar es el
        // sondeo de emails, que se hace justamente provocando el 409.
        $this->rateLimiter->recordRegistrationAttempt($ip);

        $paciente = PacienteMapper::fromRequestCrear($request);

        $this->verificarContactoDisponible($paciente->getEmail(), $paciente->getTelefono());

        $passwordHash = password_hash($request->getPassword(), PASSWORD_BCRYPT);

        try {
            $pacienteCreado = $this->repo->registrarPaciente($paciente, $passwordHash);
        } catch (DuplicatedEntryException $e) {
            // Perdimos una carrera: entre el chequeo de arriba y el INSERT otro
            // request tomo el mismo contacto. Ahora el SELECT si lo encuentra,
            // asi que se puede responder 409 con el campo exacto en vez de 500.
            $this->verificarContactoDisponible($paciente->getEmail(), $paciente->getTelefono());
            throw $e;
        }

        $id = $pacienteCreado->getId();
        $this->auditoria->registrar(
            Operacion::USUARIO_REGISTRO,
            $id,
            ["rol" => $pacienteCreado->getRol(), "email" => $pacienteCreado->getEmail()],
            [$id],
            actor: new Actor($id, "{$pacienteCreado->getNombre()} {$pacienteCreado->getApellido()}", $pacienteCreado->getRol()),
        );

        return PacienteMapper::toResponse($pacienteCreado);
    }

    public function actualizarPaciente(int $id, ActualizarPacienteRequest $request, UsuarioAutenticado $usuario): RespuestaPaciente {
        if($id !== $usuario->id && !$usuario->esAdmin()) {
            throw new ForbiddenException("No tienes permiso para actualizar datos de otra persona!");
        }

        $pacienteExistente = $this->repo->obtenerPorId($id);
        if(!$pacienteExistente) {
            throw new PacienteNotFoundException($id);
        }

        $antes = self::datosAuditables($pacienteExistente);
        PacienteMapper::fromRequestActualizar($pacienteExistente, $request);

        $this->verificarContactoDisponible(
            $pacienteExistente->getEmail(),
            $pacienteExistente->getTelefono(),
            $id
        );

        try {
            $pacienteActualizado = $this->repo->actualizarPaciente($id, $pacienteExistente);
        } catch (DuplicatedEntryException $e) {
            $this->verificarContactoDisponible(
                $pacienteExistente->getEmail(),
                $pacienteExistente->getTelefono(),
                $id
            );
            throw $e;
        }

        $this->auditoria->registrar(
            Operacion::USUARIO_ACTUALIZACION,
            $id,
            ["cambios" => AuditoriaService::diferencias($antes, self::datosAuditables($pacienteActualizado))],
            [$id],
        );

        return PacienteMapper::toResponse($pacienteActualizado);
    }

    /** @return array<string, string> */
    private static function datosAuditables(Usuario $paciente): array {
        return [
            "nombre" => $paciente->getNombre(),
            "apellido" => $paciente->getApellido(),
            "email" => $paciente->getEmail(),
            "telefono" => $paciente->getTelefono(),
        ];
    }

    /**
     * @param int|null $excluirId Id del propio usuario al actualizar, para que
     *                            reenviar sus datos actuales no cuente como duplicado.
     */
    private function verificarContactoDisponible(?string $email, ?string $telefono, ?int $excluirId = null): void {
        if ($email !== null && $this->authRepo->emailEnUso($email, $excluirId)) {
            throw new UserAlreadyExistsException("email", $email);
        }
        if ($telefono !== null && $this->authRepo->telefonoEnUso($telefono, $excluirId)) {
            throw new UserAlreadyExistsException("telefono", $telefono);
        }
    }
}