<?php
namespace App\Admin\Mapper;

use App\Admin\DTOs\Request\BajaUsuarioRequest;
use App\Admin\DTOs\Request\CorreoRequest;
use App\Admin\DTOs\Request\CrearUsuarioRequest;
use App\Admin\DTOs\Request\SmtpRequest;
use App\Admin\DTOs\Response\RespuestaCorreo;
use App\Admin\DTOs\Response\RespuestaEventoAuditoria;
use App\Admin\DTOs\Response\RespuestaUsuario;
use App\Auth\Model\Roles;
use App\Auth\Model\Usuario;
use App\Profesionales\Model\Profesional;

class AdminMapper {

    public static function toCrearUsuarioRequest(array $input): CrearUsuarioRequest {
        return new CrearUsuarioRequest(
            $input["rol"],
            trim($input["nombre"]),
            trim($input["apellido"]),
            trim($input["email"]),
            trim((string) $input["telefono"]),
            isset($input["profesion"]) ? trim($input["profesion"]) : null,
        );
    }

    public static function toBajaRequest(array $input): BajaUsuarioRequest {
        return new BajaUsuarioRequest(trim($input["motivo"]), $input["cancelar_reservas"] ?? false);
    }

    public static function toCorreoRequest(array $input): CorreoRequest {
        return new CorreoRequest(trim($input["asunto"]), trim($input["mensaje"]));
    }

    public static function toSmtpRequest(array $input): SmtpRequest {
        return new SmtpRequest(
            trim($input["host"]),
            $input["port"],
            trim($input["from"]),
            trim($input["from_name"]),
            $input["password_actual"],
            trim($input["usuario"] ?? ""),
            $input["password"] ?? "",
        );
    }

    /**
     * Arma la entidad que corresponde al rol, con sus reglas de dominio.
     */
    public static function toUsuario(CrearUsuarioRequest $request, string $password): Usuario {
        return $request->rol === Roles::PROFESIONAL
            ? Profesional::create($request->nombre, $request->apellido, $request->profesion, $request->email, $request->telefono, $password)
            : Usuario::create($request->nombre, $request->apellido, $request->rol, $request->email, $request->telefono, $password);
    }

    /** @param array<string, mixed> $fila */
    public static function toRespuestaUsuario(array $fila): RespuestaUsuario {
        return new RespuestaUsuario(
            (int) $fila["id"],
            $fila["nombre"],
            $fila["apellido"],
            $fila["rol"],
            $fila["email"],
            $fila["telefono"],
            (bool) $fila["activo"],
            $fila["profesion"],
            $fila["created_at"],
            $fila["fecha_baja"],
            $fila["motivo_baja"],
            (bool) $fila["debe_cambiar_password"],
        );
    }

    /** @param array<string, mixed> $fila */
    public static function toRespuestaCorreo(array $fila): RespuestaCorreo {
        return new RespuestaCorreo(
            (int) $fila["id"],
            (int) $fila["usuario_id"],
            $fila["usuario"],
            $fila["destinatario"],
            $fila["tipo"],
            $fila["asunto"],
            $fila["mensaje"],
            $fila["estado"],
            $fila["enviado_por"],
            $fila["created_at"],
            $fila["enviado_en"],
        );
    }

    /**
     * @param array<string, mixed> $fila
     * @param list<array{id: int, nombre: string, rol: string}> $personas
     */
    public static function toRespuestaEvento(array $fila, array $personas): RespuestaEventoAuditoria {
        return new RespuestaEventoAuditoria(
            (int) $fila["id"],
            $fila["operacion"],
            $fila["entidad"],
            $fila["entidad_id"] === null ? null : (int) $fila["entidad_id"],
            [
                "id" => $fila["actor_id"] === null ? null : (int) $fila["actor_id"],
                "nombre" => $fila["actor_nombre"],
                "rol" => $fila["actor_rol"],
            ],
            $personas,
            $fila["resultado"],
            $fila["detalle"] === null ? null : json_decode($fila["detalle"], true),
            $fila["ip"],
            $fila["created_at"],
        );
    }
}
