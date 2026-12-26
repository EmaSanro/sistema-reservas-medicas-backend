<?php
namespace App\Admin\Service;

use App\Admin\DTOs\Request\CrearUsuarioRequest;
use App\Admin\DTOs\Response\RespuestaUsuario;
use App\Admin\Exceptions\OperacionPropiaException;
use App\Admin\Mapper\AdminMapper;
use App\Admin\Repository\AdminUsuariosRepository;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Exceptions\UserAlreadyExistsException;
use App\Auth\Exceptions\UsuarioNotFoundException;
use App\Auth\Model\PasswordTemporal;
use App\Auth\Model\Roles;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\RateLimiter;
use App\Security\UsuarioAutenticado;
use App\Shared\Exceptions\ConflictException;
use App\Shared\Exceptions\DuplicatedEntryException;

/** Altas, consultas y gestion de cuentas desde el panel. La baja esta en BajaUsuarioService. */
class AdminUsuariosService {

    public function __construct(
        private AdminUsuariosRepository $repo,
        private AuthRepository $authRepo,
        private RateLimiter $rateLimiter,
        private AuditoriaService $auditoria,
    ) {}

    /**
     * @param array<string, string> $filtros
     * @return array{data: list<RespuestaUsuario>, total: int}
     */
    public function listar(array $filtros, int $page, int $limit): array {
        $paginado = $this->repo->listar($filtros, $page, $limit);
        $paginado['data'] = array_map(AdminMapper::toRespuestaUsuario(...), $paginado['data']);
        return $paginado;
    }

    public function obtener(int $id): RespuestaUsuario {
        $usuario = $this->buscar($id);
        if ($usuario->rol === Roles::PACIENTE) {
            $this->auditoria->registrarLectura(Operacion::PACIENTE_CONSULTA, $id, [$id]);
        }
        return $usuario;
    }

    /**
     * @return array{usuario: RespuestaUsuario, password_temporal: string}
     */
    public function crear(CrearUsuarioRequest $request): array {
        $password = PasswordTemporal::generar();
        $usuario = AdminMapper::toUsuario($request, $password);

        $this->verificarContactoDisponible($usuario->getEmail(), $usuario->getTelefono());

        try {
            $id = $this->repo->crear($usuario, password_hash($password, PASSWORD_BCRYPT));
        } catch (DuplicatedEntryException $e) {
            // Otro request tomo el contacto entre el chequeo y el INSERT.
            $this->verificarContactoDisponible($usuario->getEmail(), $usuario->getTelefono());
            throw $e;
        }

        $detalle = ["rol" => $request->rol, "email" => $request->email];
        if ($request->profesion !== null) {
            $detalle["profesion"] = $request->profesion;
        }
        $this->auditoria->registrar(Operacion::USUARIO_ALTA, $id, $detalle, [$id]);

        return ["usuario" => $this->buscar($id), "password_temporal" => $password];
    }

    public function reactivar(int $id): RespuestaUsuario {
        if (!$this->repo->reactivar($id)) {
            $this->buscar($id);
            throw new ConflictException("La cuenta ya se encuentra activa");
        }
        $this->auditoria->registrar(Operacion::USUARIO_REACTIVACION, $id, usuarios: [$id]);

        return $this->buscar($id);
    }

    /**
     * Reemplaza la contraseña por una temporal y cierra las sesiones abiertas.
     *
     * @return array{password_temporal: string}
     */
    public function restablecerPassword(int $id, UsuarioAutenticado $admin): array {
        if ($id === $admin->id) {
            throw new OperacionPropiaException("Para cambiar tu propia contraseña usá la opción de tu cuenta");
        }
        $usuario = $this->buscar($id);
        if (!$usuario->activo) {
            throw new ConflictException("La cuenta está dada de baja");
        }

        $password = PasswordTemporal::generar();
        $this->authRepo->actualizarPassword($id, password_hash($password, PASSWORD_BCRYPT), true);

        // Quien se bloqueo por olvidarla tiene que poder entrar con la nueva.
        $this->rateLimiter->clearLoginAttempts($usuario->email);
        $this->rateLimiter->clearLoginAttempts($usuario->telefono);

        $this->auditoria->registrar(Operacion::USUARIO_PASSWORD_TEMPORAL, $id, usuarios: [$id]);

        return ["password_temporal" => $password];
    }

    private function buscar(int $id): RespuestaUsuario {
        $fila = $this->repo->obtener($id);
        if ($fila === null) {
            throw new UsuarioNotFoundException($id);
        }
        return AdminMapper::toRespuestaUsuario($fila);
    }

    private function verificarContactoDisponible(string $email, string $telefono): void {
        if ($this->authRepo->emailEnUso($email)) {
            throw new UserAlreadyExistsException("email", $email);
        }
        if ($this->authRepo->telefonoEnUso($telefono)) {
            throw new UserAlreadyExistsException("telefono", $telefono);
        }
    }
}
