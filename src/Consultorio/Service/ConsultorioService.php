<?php
namespace App\Consultorio\Service;

use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Exceptions\ForbiddenException;
use App\Consultorio\DTOs\Request\ActualizarConsultorioRequest;
use App\Consultorio\DTOs\Request\CrearConsultorioRequest;
use App\Consultorio\DTOs\Response\RespuestaConsultorio;
use App\Consultorio\Exceptions\ConsultorioAlreadyExistsException;
use App\Consultorio\Exceptions\ConsultorioNotFoundException;
use App\Consultorio\Mapper\ConsultorioMapper;
use App\Consultorio\Model\Consultorio;
use App\Consultorio\Repository\ConsultorioRepository;
use App\Profesionales\Exceptions\ProfesionalNotFoundException;
use App\Profesionales\Repository\ProfesionalesRepository;
use App\Security\UsuarioAutenticado;
use App\Shared\Exceptions\ConflictException;
use App\Shared\Exceptions\DuplicatedEntryException;

class ConsultorioService {

    private const MENSAJE_YA_TIENE_CONSULTORIO = "El profesional ya tiene un consultorio asignado";

    public function __construct(
        private ConsultorioRepository $repo,
        private ProfesionalesRepository $profesionalesRepo,
        private AuditoriaService $auditoria,
    ) { }

    public function listar(array $filtros = [], int $page = 1, int $limit = 10): array {
        $paginated = $this->repo->listar($filtros, $page, $limit);
        $paginated['data'] = array_map(fn($consultorio) => ConsultorioMapper::toResponse($consultorio), $paginated['data']);

        return $paginated;
    }

    public function obtenerConsultorio(int $id): RespuestaConsultorio {
        $consultorio = $this->repo->findById($id);
        if(!$consultorio) {
            throw new ConsultorioNotFoundException($id);
        }
        return ConsultorioMapper::toResponse($consultorio);
    }

    public function crearConsultorio(CrearConsultorioRequest $request, UsuarioAutenticado $usuario): RespuestaConsultorio {
        return $this->direccionesDeAUna(fn(): RespuestaConsultorio => $this->crear($request, $usuario));
    }

    private function crear(CrearConsultorioRequest $request, UsuarioAutenticado $usuario): RespuestaConsultorio {
        $consultorio = ConsultorioMapper::fromRequestCrear($request);

        if($this->repo->buscarPorCiudadDireccion($consultorio->getCiudad(), $consultorio->getDireccion())) {
            throw new ConsultorioAlreadyExistsException("direccion", $consultorio->getDireccion());
        }

        // Un profesional solo puede crear su propio consultorio: el
        // idProfesional del request se ignora. El admin puede asignarlo a un
        // profesional o dejarlo sin asignar.
        $idProfesional = $usuario->esProfesional() ? $usuario->id : $request->getIdProfesional();

        if($idProfesional !== null) {
            if(!$usuario->esProfesional() && !$this->profesionalesRepo->existePorId($idProfesional)) {
                throw new ProfesionalNotFoundException($idProfesional);
            }
            if($this->repo->existeParaProfesional($idProfesional)) {
                throw new ConflictException(self::MENSAJE_YA_TIENE_CONSULTORIO);
            }
        }

        $consultorio->setIdprofesional($idProfesional);

        try {
            $consultorioCreado = $this->repo->crearConsultorio($consultorio);
        } catch (DuplicatedEntryException) {
            // Carrera entre el chequeo de arriba y el INSERT: el unico indice
            // UNIQUE de la tabla es el de idprofesional.
            throw new ConflictException(self::MENSAJE_YA_TIENE_CONSULTORIO);
        }

        $this->auditar(Operacion::CONSULTORIO_CREACION, $consultorioCreado->getId(), $consultorio, self::datosAuditables($consultorio));

        return ConsultorioMapper::toResponse($consultorioCreado);
    }

    public function actualizarConsultorio(ActualizarConsultorioRequest $request, int $id, UsuarioAutenticado $usuario): RespuestaConsultorio {
        return $this->direccionesDeAUna(fn(): RespuestaConsultorio => $this->actualizar($request, $id, $usuario));
    }

    private function actualizar(ActualizarConsultorioRequest $request, int $id, UsuarioAutenticado $usuario): RespuestaConsultorio {
        $consultorio = $this->obtenerPropio($id, $usuario, "No tienes permisos para actualizar un consultorio que no es tuyo!");

        $antes = self::datosAuditables($consultorio);

        // Patch sobre la entidad cargada: los campos ausentes conservan su valor.
        ConsultorioMapper::aplicarActualizacion($consultorio, $request);

        /** @var Consultorio|null $coincidencia */
        $coincidencia = $this->repo->buscarPorCiudadDireccion($consultorio->getCiudad(), $consultorio->getDireccion());
        if($coincidencia && $coincidencia->getId() !== $id) {
            throw new ConsultorioAlreadyExistsException("direccion", $consultorio->getDireccion());
        }

        $consultorioActualizado = $this->repo->actualizarConsultorio($consultorio, $id);
        $this->auditar(Operacion::CONSULTORIO_ACTUALIZACION, $id, $consultorio, [
            "cambios" => AuditoriaService::diferencias($antes, self::datosAuditables($consultorio)),
        ]);

        return ConsultorioMapper::toResponse($consultorioActualizado);
    }

    public function borrarConsultorio(int $id, UsuarioAutenticado $usuario): void {
        $consultorio = $this->obtenerPropio($id, $usuario, "No puedes eliminar un consultorio ajeno!");

        $this->repo->borrarConsultorio($id);
        $this->auditar(Operacion::CONSULTORIO_ELIMINACION, $id, $consultorio, self::datosAuditables($consultorio));
    }

    /**
     * La direccion no tiene indice UNIQUE: que no se repita depende de que el
     * chequeo y la escritura no se crucen con los de otro request.
     */
    private function direccionesDeAUna(callable $operacion): RespuestaConsultorio {
        return $this->repo->enExclusiva("consultorios", $operacion);
    }

    /** @param array<string, mixed> $detalle */
    private function auditar(Operacion $operacion, int $id, Consultorio $consultorio, array $detalle): void {
        $profesional = $consultorio->getIdProfesional();
        $this->auditoria->registrar($operacion, $id, $detalle, $profesional === null ? [] : [$profesional]);
    }

    /** @return array<string, string|int|null> */
    private static function datosAuditables(Consultorio $consultorio): array {
        return [
            "ciudad" => $consultorio->getCiudad(),
            "direccion" => $consultorio->getDireccion(),
            "horario_apertura" => $consultorio->getHorarioApertura(),
            "horario_cierre" => $consultorio->getHorarioCierre(),
            "id_profesional" => $consultorio->getIdProfesional(),
        ];
    }

    /**
     * Carga el consultorio y verifica que el usuario pueda modificarlo: el
     * admin puede con cualquiera, el profesional solo con el suyo.
     */
    private function obtenerPropio(int $id, UsuarioAutenticado $usuario, string $mensajeSinPermiso): Consultorio {
        /** @var Consultorio|null $consultorio */
        $consultorio = $this->repo->findById($id);
        if(!$consultorio) {
            throw new ConsultorioNotFoundException($id);
        }

        if(!$usuario->esAdmin() && $consultorio->getIdProfesional() !== $usuario->id) {
            throw new ForbiddenException($mensajeSinPermiso);
        }

        return $consultorio;
    }
}
