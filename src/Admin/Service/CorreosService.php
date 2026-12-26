<?php
namespace App\Admin\Service;

use App\Admin\DTOs\Request\CorreoRequest;
use App\Admin\DTOs\Response\RespuestaCorreo;
use App\Admin\DTOs\Response\RespuestaEnvios;
use App\Admin\Mapper\AdminMapper;
use App\Admin\Model\TipoCorreo;
use App\Admin\Repository\AdminUsuariosRepository;
use App\Admin\Repository\CorreosRepository;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Exceptions\UsuarioNotFoundException;
use App\Security\UsuarioAutenticado;
use App\Shared\Mail\EnvioCorreoException;
use App\Shared\Mail\Mailer;
use App\Shared\Mail\Plantilla;
use App\Soporte\ContactoSoporte;

class CorreosService {

    /** Una tanda no puede superar lo que aguanta un request. */
    public const POR_TANDA = 20;

    /** Pasado este tiempo no se empieza otro envio: lo que falta queda pendiente para la proxima tanda. */
    private const SEGUNDOS_POR_TANDA = 25;

    /** Con tantos fallos seguidos el problema es el servidor y no un destinatario. */
    private const FALLOS_SEGUIDOS_MAX = 3;

    public function __construct(
        private CorreosRepository $repo,
        private AdminUsuariosRepository $usuarios,
        private Mailer $mailer,
        private ContactoSoporte $contacto,
        private AuditoriaService $auditoria,
    ) {}

    /**
     * @param array<string, string> $filtros
     * @return array{data: list<RespuestaCorreo>, total: int}
     */
    public function listar(array $filtros, int $page, int $limit): array {
        $paginado = $this->repo->listar($filtros, $page, $limit);
        $paginado['data'] = array_map(AdminMapper::toRespuestaCorreo(...), $paginado['data']);
        return $paginado;
    }

    /**
     * Correo escrito por un admin a una cuenta. Si el servidor no lo acepta
     * queda "Fallido" en el historial y se informa el error.
     */
    public function enviarManual(int $usuarioId, CorreoRequest $request, UsuarioAutenticado $admin): RespuestaCorreo {
        if ($this->usuarios->obtener($usuarioId) === null) {
            throw new UsuarioNotFoundException($usuarioId);
        }

        $id = $this->repo->encolar($usuarioId, TipoCorreo::MANUAL, $request->asunto, $request->mensaje, $admin->id);
        $this->entregar($id);

        return AdminMapper::toRespuestaCorreo($this->repo->obtener($id));
    }

    public function enviarPendientes(): RespuestaEnvios {
        return $this->enviarTanda($this->repo->idsPorEnviar(self::POR_TANDA));
    }

    /**
     * @param list<int> $ids correos ya encolados
     */
    public function enviarTanda(array $ids): RespuestaEnvios {
        $enviados = 0;
        $fallidos = 0;
        $seguidos = 0;
        $limite = microtime(true) + self::SEGUNDOS_POR_TANDA;

        foreach (array_slice($ids, 0, self::POR_TANDA) as $id) {
            if (microtime(true) >= $limite) {
                break;
            }
            try {
                // false: ya lo tomo otro request, no se cuenta en este.
                if ($this->entregar($id)) {
                    $enviados++;
                    $seguidos = 0;
                }
            } catch (EnvioCorreoException) {
                $fallidos++;
                if (++$seguidos >= self::FALLOS_SEGUIDOS_MAX) {
                    break;
                }
            }
        }

        return new RespuestaEnvios($enviados, $fallidos, $this->repo->contarPorEnviar());
    }

    /**
     * Envia un correo encolado y deja el resultado en el historial y la auditoria.
     *
     * @return bool false si ya se habia enviado o lo tiene otro request
     * @throws EnvioCorreoException
     */
    private function entregar(int $id): bool {
        if (!$this->repo->reclamar($id)) {
            return false;
        }

        $correo = $this->repo->obtener($id);
        $error = null;
        try {
            $this->mailer->enviar(Plantilla::correo(
                $correo["destinatario"],
                $correo["asunto"],
                $correo["mensaje"],
                $this->contacto->obtener(),
            ));
        } catch (EnvioCorreoException $e) {
            error_log("No se pudo enviar el correo {$id}: {$e->getMessage()}");
            $error = $e;
        }

        $this->repo->marcarResultado($id, $error === null);
        $this->auditoria->registrar(
            Operacion::CORREO_ENVIO,
            $id,
            ["tipo" => $correo["tipo"], "asunto" => $correo["asunto"]],
            [(int) $correo["usuario_id"]],
            exito: $error === null,
        );

        if ($error !== null) {
            throw $error;
        }
        return true;
    }
}
