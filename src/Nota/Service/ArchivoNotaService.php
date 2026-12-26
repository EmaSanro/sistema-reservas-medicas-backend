<?php
namespace App\Nota\Service;

use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Exceptions\ForbiddenException;
use App\Nota\DTOs\Response\RespuestaArchivoNota;
use App\Nota\Exceptions\ArchivoNotFoundException;
use App\Nota\Exceptions\NotaNotFoundException;
use App\Nota\Exceptions\SubidaArchivoException;
use App\Nota\Mapper\ArchivoNotaMapper;
use App\Nota\Model\ArchivoNota;
use App\Nota\Model\Nota;
use App\Nota\Model\TiposArchivosPermitidos;
use App\Nota\Repository\ArchivoNotaRepository;
use App\Nota\Repository\NotaRepository;
use App\Nota\Validators\ArchivoNotaValidator;
use App\Reservas\Model\Reserva;
use App\Reservas\Repository\ReservasRepository;
use App\Security\UsuarioAutenticado;

class ArchivoNotaService {
    /** Fuera del DocumentRoot: los adjuntos solo salen por el endpoint autenticado. */
    private const RUTA_BASE = __DIR__ . '/../../../storage';

    private const NOMBRE_MAX_CARACTERES = 255;

    public function __construct(
        private ArchivoNotaRepository $repo,
        private ReservasRepository $reservaRepo,
        private NotaRepository $notaRepo,
        private AuditoriaService $auditoria,
    ) {}

    public function guardarArchivo(int $idNota, array $archivo): RespuestaArchivoNota {
        $tipo = ArchivoNotaValidator::validarArchivo($archivo);

        // El nombre en disco no deriva de nada que envie el cliente: es
        // aleatorio y su extension sale del tipo detectado.
        $nombreSistema = bin2hex(random_bytes(16)) . '.' . TiposArchivosPermitidos::extensionPrincipal($tipo);
        $rutaCompleta = $this->directorioDelMes() . DIRECTORY_SEPARATOR . $nombreSistema;

        if (!move_uploaded_file($archivo['tmp_name'], $rutaCompleta)) {
            throw new SubidaArchivoException("Error al subir el archivo");
        }

        try {
            $adjunto = ArchivoNotaMapper::toArchivoNota([
                "nombreOriginal" => self::sanitizarNombre($archivo["name"]),
                "nombreSistema" => $nombreSistema,
                "ruta" => $rutaCompleta,
                "tipo" => $tipo,
                "tamanio" => filesize($rutaCompleta),
                "fechaSubida" => date("Y-m-d H:i:s"),
                "idNota" => $idNota
            ]);

            $archivoGuardado = $this->repo->guardarArchivo($adjunto);
        } catch (\Throwable $e) {
            // Sin la fila en la base el archivo quedaria huerfano en disco.
            @unlink($rutaCompleta);
            throw $e;
        }

        return ArchivoNotaMapper::toResponse($archivoGuardado);
    }

    public function obtenerPorNotaId(int $idNota): array {
        $archivos = $this->repo->obtenerPorNotaId($idNota);
        if(!$archivos) {
            return [];
        }
        return array_map(fn($archivo): RespuestaArchivoNota => ArchivoNotaMapper::toResponse($archivo), $archivos);
    }

    public function obtenerArchivoNota(int $idNota, int $idArchivo, UsuarioAutenticado $usuario): ArchivoNota {
        [$archivo, $reserva] = $this->obtenerArchivoPropio($idNota, $idArchivo, $usuario, "No tienes permisos para descargar archivos que no son tuyos!");
        $this->auditoria->registrarLectura(
            Operacion::ADJUNTO_DESCARGA,
            $idArchivo,
            [$reserva->getIdPaciente(), $usuario->id],
            ["id_nota" => $idNota],
        );

        return $archivo;
    }

    /**
     * Ruta en disco de un adjunto, verificando que exista y que este dentro
     * del directorio de almacenamiento. La ruta sale de la base, pero se
     * valida igual: si una fila se corrompe, este metodo no puede terminar
     * sirviendo un archivo arbitrario del servidor.
     *
     * @throws ArchivoNotFoundException
     */
    public function rutaFisica(ArchivoNota $archivo): string {
        $base = realpath(self::RUTA_BASE);
        $ruta = realpath($archivo->getRuta());

        if ($base === false || $ruta === false || !is_file($ruta) || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)) {
            throw new ArchivoNotFoundException($archivo->getId());
        }

        return $ruta;
    }

    public function eliminarArchivoNota(int $idArchivo, int $idNota, UsuarioAutenticado $usuario): void {
        [$archivo, $reserva] = $this->obtenerArchivoPropio($idNota, $idArchivo, $usuario, "No puedes eliminar archivos ajenos!");

        // Primero la fila: si el DELETE falla, el archivo sigue en disco y
        // nada queda apuntando a un adjunto que ya no existe.
        $this->repo->eliminarArchivo($idArchivo);
        $this->auditoria->registrar(
            Operacion::ADJUNTO_ELIMINACION,
            $idArchivo,
            ["id_nota" => $idNota],
            [$reserva->getIdPaciente(), $usuario->id],
        );

        try {
            @unlink($this->rutaFisica($archivo));
        } catch (ArchivoNotFoundException) {
            // Ya no estaba en disco: no hay nada mas que limpiar.
        }
    }

    /**
     * Resuelve el adjunto solo si pertenece a la nota indicada y esa nota es
     * de una reserva del profesional que hace el request.
     *
     * @return array{0: ArchivoNota, 1: Reserva}
     */
    private function obtenerArchivoPropio(int $idNota, int $idArchivo, UsuarioAutenticado $usuario, string $mensajeSinPermiso): array {
        /** @var Nota|null $nota */
        $nota = $this->notaRepo->findById($idNota);
        if(!$nota) {
            throw new NotaNotFoundException($idNota);
        }

        /** @var Reserva|null $reserva */
        $reserva = $this->reservaRepo->findById($nota->getReservaId());
        if(!$reserva || $reserva->getIdProfesional() !== $usuario->id) {
            throw new ForbiddenException($mensajeSinPermiso);
        }

        /** @var ArchivoNota|null $archivo */
        $archivo = $this->repo->findById($idArchivo);
        if(!$archivo || $archivo->getNotaId() !== $idNota) {
            throw new ArchivoNotFoundException($idArchivo);
        }

        return [$archivo, $reserva];
    }

    /**
     * Directorio año/mes donde se guardan las subidas, creado si hace falta.
     */
    private function directorioDelMes(): string {
        $directorio = self::RUTA_BASE . DIRECTORY_SEPARATOR . date('Y') . DIRECTORY_SEPARATOR . date('m');

        // Doble is_dir para tolerar que otro request lo cree entre medio.
        if (!is_dir($directorio) && !@mkdir($directorio, 0750, true) && !is_dir($directorio)) {
            throw new SubidaArchivoException("Error al subir el archivo");
        }

        return realpath($directorio);
    }

    /**
     * El nombre original solo se guarda para mostrarlo y proponerlo al
     * descargar. Se le quita cualquier ruta y caracter de control.
     */
    public static function sanitizarNombre(string $nombre): string {
        // Un cliente puede mandar el nombre en otra codificacion: los bytes
        // que no son UTF-8 valido romperian el JSON de la respuesta.
        $nombre = str_replace('\\', '/', mb_scrub($nombre, 'UTF-8'));

        // No se usa basename(): depende del locale y come caracteres multibyte.
        $ultimaBarra = strrpos($nombre, '/');
        if ($ultimaBarra !== false) {
            $nombre = substr($nombre, $ultimaBarra + 1);
        }
        $nombre = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $nombre) ?? '');

        if ($nombre === '') {
            return 'archivo';
        }

        return mb_substr($nombre, -self::NOMBRE_MAX_CARACTERES);
    }
}
