<?php
namespace App\Profesionales\Service;

use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Security\UsuarioAutenticado;
use App\Auth\Exceptions\ForbiddenException;
use App\Auth\Exceptions\UserAlreadyExistsException;
use App\Auth\Repository\AuthRepository;
use App\Profesionales\DTOs\Request\ActualizarProfesionalRequest;
use App\Profesionales\DTOs\Response\RespuestaProfesional;
use App\Profesionales\Exceptions\ProfesionalNotFoundException;
use App\Profesionales\Mapper\ProfesionalMapper;
use App\Profesionales\Model\Profesional;
use App\Profesionales\Repository\ProfesionalesRepository;
use App\Shared\Exceptions\DuplicatedEntryException;

class ProfesionalesService {

    public function __construct(
        private ProfesionalesRepository $repo,
        private AuthRepository $authRepository,
        private AuditoriaService $auditoria) { }

    public function listar(array $filtros = [], int $page = 1, int $limit = 10, bool $soloActivos = false): array {
        $paginated = $this->repo->listar($filtros, $page, $limit, $soloActivos);
        $paginated['data'] = array_map(fn($profesional) => ProfesionalMapper::toResponse($profesional), $paginated['data']);
        return $paginated;
    }

    public function obtenerPorId(int $id, bool $soloActivos = false): RespuestaProfesional {
        $profesional = $this->repo->obtenerPorId($id, $soloActivos);
        if(!$profesional) {
            throw new ProfesionalNotFoundException($id);
        }
        return ProfesionalMapper::toResponse($profesional);
    }

    public function actualizarProfesional(int $id, ActualizarProfesionalRequest $request, UsuarioAutenticado $usuario): RespuestaProfesional {
        // El permiso se evalua antes de buscar: asi un profesional no puede
        // usar el 404 para averiguar que ids existen.
        if($id !== $usuario->id && !$usuario->esAdmin()) {
           throw new ForbiddenException("No tienes permisos para actualizar un perfil que no sea el tuyo!");
        }
        $profesionalExistente = $this->repo->obtenerPorId($id);
        if(!$profesionalExistente) {
            throw new ProfesionalNotFoundException($id);
        }
        $antes = self::datosAuditables($profesionalExistente);
        ProfesionalMapper::fromRequestActualizar($profesionalExistente, $request);

        $this->verificarContactoDisponible(
            $profesionalExistente->getEmail(),
            $profesionalExistente->getTelefono(),
            $id
        );

        try {
            $profActualizado = $this->repo->actualizarProfesional($id, $profesionalExistente);
        } catch (DuplicatedEntryException $e) {
            $this->verificarContactoDisponible(
                $profesionalExistente->getEmail(),
                $profesionalExistente->getTelefono(),
                $id
            );
            throw $e;
        }

        $this->auditoria->registrar(
            Operacion::USUARIO_ACTUALIZACION,
            $id,
            ["cambios" => AuditoriaService::diferencias($antes, self::datosAuditables($profActualizado))],
            [$id],
        );

        return ProfesionalMapper::toResponse($profActualizado);
    }

    /** @return array<string, string> */
    private static function datosAuditables(Profesional $profesional): array {
        return [
            "nombre" => $profesional->getNombre(),
            "apellido" => $profesional->getApellido(),
            "profesion" => $profesional->getProfesion(),
            "email" => $profesional->getEmail(),
            "telefono" => $profesional->getTelefono(),
        ];
    }

    /**
     * @param int|null $excluirId Id del propio usuario al actualizar, para que
     *                            reenviar sus datos actuales no cuente como duplicado.
     */
    private function verificarContactoDisponible(?string $email, ?string $telefono, ?int $excluirId = null): void {
        if ($email !== null && $this->authRepository->emailEnUso($email, $excluirId)) {
            throw new UserAlreadyExistsException("email", $email);
        }
        if ($telefono !== null && $this->authRepository->telefonoEnUso($telefono, $excluirId)) {
            throw new UserAlreadyExistsException("telefono", $telefono);
        }
    }
}