<?php
namespace App\Nota\Service;

use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Security\UsuarioAutenticado;
use App\Auth\Exceptions\ForbiddenException;
use App\Nota\DTOs\Request\ActualizarNotaRequest;
use App\Nota\DTOs\Request\CrearNotaRequest;
use App\Nota\DTOs\Response\AdjuntoFallidoInfo;
use App\Nota\DTOs\Response\RespuestaNota;
use App\Nota\DTOs\Response\ResultadoMutacionNota;
use App\Nota\Exceptions\NotaNotFoundException;
use App\Nota\Mapper\NotaMapper;
use App\Nota\Model\Nota;
use App\Nota\Repository\NotaRepository;
use App\Reservas\Exceptions\ReservaNotFoundException;
use App\Reservas\Model\Reserva;
use App\Reservas\Repository\ReservasRepository;
use App\Shared\Exceptions\AppException;
use Throwable;

class NotaService {

    private const MAX_ADJUNTOS_POR_SOLICITUD = 10;

    public function __construct(
        private NotaRepository $repo,
        private ReservasRepository $reservaRepo,
        private ArchivoNotaService $archivoService,
        private AuditoriaService $auditoria,
    ) {}

    public function obtenerNotaPorId(int $id, UsuarioAutenticado $usuario): RespuestaNota {
        [$nota, $reserva] = $this->validarPermisoNota($id, $usuario);
        $this->auditoria->registrarLectura(Operacion::NOTA_CONSULTA, $id, [$reserva->getIdPaciente(), $usuario->id]);
        $adjuntos = $this->archivoService->obtenerPorNotaId($id);
        return NotaMapper::toResponse($nota, $adjuntos);
    }

    public function crearNota(CrearNotaRequest $request, array $archivos, UsuarioAutenticado $usuario): ResultadoMutacionNota {
        $nota = NotaMapper::fromRequestCrear($request);

        /** @var Reserva|null $reserva */
        $reserva = $this->reservaRepo->findById($nota->getReservaId());
        if (!$reserva) {
            throw new ReservaNotFoundException($nota->getReservaId());
        }
        if ($usuario->id !== $reserva->getIdProfesional()) {
            throw new ForbiddenException("No tienes permisos de crear notas en una reserva ajena!");
        }

        $notaCreada = $this->repo->guardarNota($nota);
        $this->auditoria->registrar(
            Operacion::NOTA_CREACION,
            $notaCreada->getId(),
            ["id_reserva" => $reserva->getId()],
            [$reserva->getIdPaciente(), $usuario->id],
        );

        [$adjuntosGuardados, $adjuntosFallidos] = $this->procesarSubidas($notaCreada->getId(), $archivos, $reserva);

        return new ResultadoMutacionNota(
            NotaMapper::toResponse($notaCreada, $adjuntosGuardados),
            $adjuntosFallidos,
        );
    }

    public function actualizarNota(int $id, ActualizarNotaRequest $request, UsuarioAutenticado $usuario, array $archivos): ResultadoMutacionNota {
        [$nota, $reserva] = $this->validarPermisoNota($id, $usuario);

        NotaMapper::aplicarActualizacion($nota, $request);

        $notaActualizada = $this->repo->actualizarNota($id, $nota);
        // Solo que campos cambiaron: el contenido clinico no va a la auditoria.
        $this->auditoria->registrar(
            Operacion::NOTA_ACTUALIZACION,
            $id,
            ["campos" => array_keys(array_filter([
                "motivo_visita" => $request->getMotivoVisita() !== null,
                "texto_nota" => $request->getTextoNota() !== null,
            ]))],
            [$reserva->getIdPaciente(), $usuario->id],
        );

        [, $adjuntosFallidos] = $this->procesarSubidas($id, $archivos, $reserva);

        $adjuntosDeLaNota = $this->archivoService->obtenerPorNotaId($id);

        return new ResultadoMutacionNota(
            NotaMapper::toResponse($notaActualizada, $adjuntosDeLaNota),
            $adjuntosFallidos,
        );
    }

    /**
     * Guarda cada archivo de forma aislada. Un fallo en uno no interrumpe los demas.
     *
     * @return array{0: list<\App\Nota\DTOs\Response\RespuestaArchivoNota>, 1: list<AdjuntoFallidoInfo>}
     */
    private function procesarSubidas(int $notaId, array $archivos, Reserva $reserva): array {
        $guardados = [];
        $fallidos = [];

        foreach (array_values($archivos) as $posicion => $archivo) {
            $nombre = ArchivoNotaService::sanitizarNombre((string) ($archivo['name'] ?? ''));

            if ($posicion >= self::MAX_ADJUNTOS_POR_SOLICITUD) {
                $fallidos[] = new AdjuntoFallidoInfo($nombre, "Se superó el máximo de " . self::MAX_ADJUNTOS_POR_SOLICITUD . " archivos por solicitud");
                continue;
            }

            if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $fallidos[] = new AdjuntoFallidoInfo($nombre, $this->mensajeErrorSubida($archivo['error'] ?? UPLOAD_ERR_NO_FILE));
                continue;
            }

            try {
                $adjunto = $this->archivoService->guardarArchivo($notaId, $archivo);
                $guardados[] = $adjunto;
                // Sin el nombre del archivo: puede decir de que es el estudio.
                $this->auditoria->registrar(
                    Operacion::ADJUNTO_CARGA,
                    $adjunto->id,
                    ["id_nota" => $notaId, "tipo" => $adjunto->tipo_archivo, "peso" => $adjunto->peso],
                    [$reserva->getIdPaciente(), $reserva->getIdProfesional()],
                );
            } catch (AppException $e) {
                $fallidos[] = new AdjuntoFallidoInfo($nombre, $e->getSafeMessage());
            } catch (Throwable $e) {
                // El detalle de un error inesperado (SQL, rutas del servidor)
                // va al log; al cliente solo le llega un motivo generico.
                error_log("Error guardando adjunto de la nota {$notaId}: " . get_class($e) . ": {$e->getMessage()}");
                $fallidos[] = new AdjuntoFallidoInfo($nombre, "No se pudo guardar el archivo");
            }
        }

        return [$guardados, $fallidos];
    }

    private function mensajeErrorSubida(int $codigoUploadErr): string {
        return match ($codigoUploadErr) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "El archivo excede el tamaño máximo permitido",
            UPLOAD_ERR_PARTIAL => "El archivo se subió parcialmente",
            UPLOAD_ERR_NO_FILE => "No se recibió ningún archivo",
            UPLOAD_ERR_NO_TMP_DIR => "Falta el directorio temporal en el servidor",
            UPLOAD_ERR_CANT_WRITE => "No se pudo escribir el archivo en disco",
            UPLOAD_ERR_EXTENSION => "Una extensión de PHP bloqueó la subida",
            default => "Error desconocido en la subida",
        };
    }

    /** @return array{0: Nota, 1: Reserva} */
    private function validarPermisoNota(int $notaId, UsuarioAutenticado $usuario): array {
        /** @var Nota|null $nota */
        $nota = $this->repo->findById($notaId);
        if (!$nota) {
            throw new NotaNotFoundException($notaId);
        }

        /** @var Reserva|null $reserva */
        $reserva = $this->reservaRepo->findById($nota->getReservaId());
        if (!$reserva) {
            throw new ReservaNotFoundException($nota->getReservaId());
        }

        if ($reserva->getIdProfesional() !== $usuario->id) {
            throw new ForbiddenException("No tienes permisos sobre esta nota");
        }

        return [$nota, $reserva];
    }
}
