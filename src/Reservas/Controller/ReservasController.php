<?php
namespace App\Reservas\Controller;

use App\Middleware\ErrorMiddleware;
use App\Reservas\Mapper\ReservaMapper;
use App\Reservas\Service\ReservasService;
use App\Reservas\Validators\ReservaSearchValidator;
use App\Reservas\Validators\ReservaValidator;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class ReservasController extends BaseController {
    public function __construct(private ReservasService $service) {}

    #[OA\Get(
        path: "/reservas",
        summary: "Obtener todas las reservas. Opcionalmente se pueden pasar filtros como query params (idprofesional, idpaciente, estado, fecha)",
        tags: ["Reservas"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\Parameter(name: "idprofesional", in: "query", required: false, schema: new OA\Schema(type: "integer"))]
    #[OA\Parameter(name: "idpaciente", in: "query", required: false, schema: new OA\Schema(type: "integer"))]
    #[OA\Parameter(name: "estado", in: "query", required: false, description: "Confirmada | Completada | No asistio | Cancelada", schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "fecha_reserva", in: "query", required: false, description: "YYYY, YYYY-MM o YYYY-MM-DD", schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "integer"))]
    #[OA\Parameter(name: "limit", in: "query", required: false, schema: new OA\Schema(type: "integer"))]
    #[OA\Response(
        response: 200,
        description: "Lista paginada de reservas (opcionalmente filtrada)",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: "data",
                    type: "array",
                    items: new OA\Items(ref: "#/components/schemas/RespuestaReserva")
                ),
                new OA\Property(property: "total", type: "integer", example: 42),
                new OA\Property(property: "page", type: "integer", example: 1),
                new OA\Property(property: "limit", type: "integer", example: 10),
            ]
        )
    )]
    #[OA\Response(
        response: 400,
        description: "Filtro no permitido o valor invalido",
        content: new OA\JsonContent(example:["message" => "Filtro no permitido"])
    )]
    public function listar() {
        try {
            $filtros = ReservaSearchValidator::validar($this->extractFilterParams());
            ['page' => $page, 'limit' => $limit] = $this->extractPagination();

            $paginated = $this->service->listar($filtros, $page, $limit);

            return $this->paginatedResponse(200, $paginated['data'], $paginated['total'], $page, $limit);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
    #[OA\Get(
        path: "/reservas/mis-reservas",
        summary: "Obtener las reservas de un usuario ya sea profesional o paciente",
        tags: ["Reservas"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "integer"))]
    #[OA\Parameter(name: "limit", in: "query", required: false, schema: new OA\Schema(type: "integer"))]
    #[OA\Response(
        response: 200,
        description: "Lista paginada de las reservas del usuario autenticado",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: "data",
                    type: "array",
                    items: new OA\Items(ref: "#/components/schemas/RespuestaReserva")
                ),
                new OA\Property(property: "total", type: "integer", example: 42),
                new OA\Property(property: "page", type: "integer", example: 1),
                new OA\Property(property: "limit", type: "integer", example: 10),
            ]
        )
    )]
    #[OA\Response(
        response: 404,
        description: "No hay reservas",
        content: new OA\JsonContent(example:["message" => "No tienes reservas realizadas"])
    )]
    public function obtenerReservasPorUsuarioId() {
        try {
            $usuario = $this->usuarioAutenticado();

            ['page' => $page, 'limit' => $limit] = $this->extractPagination();

            $paginated = $this->service->obtenerReservasPorUsuarioId($usuario->id, $usuario->rol, $page, $limit);
            
            return $this->paginatedResponse(200, $paginated['data'], $paginated['total'], $page, $limit);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
    #[OA\Post(
        path: "/reservas",
        summary: "Realizar una reserva",
        description: "Cada turno dura 30 minutos. Se rechaza si se superpone con otra reserva confirmada del paciente o del profesional (409) o si cae fuera del horario del consultorio del profesional (422). La fecha no admite segundos.",
        tags: ["Reservas"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(ref: "#/components/schemas/CrearReservaRequest")
    )]
    #[OA\Response(
        response: 201,
        description: "Reserva realizada",
        content: new OA\JsonContent(ref: "#/components/schemas/RespuestaReserva")
    )]
    #[OA\Response(
        response: 404,
        description: "No hay resultado",
        content: new OA\JsonContent(example:["message" => "No se encontro un profesional con ese id"])
    )]
    #[OA\Response(
        response: 409,
        description: "Reserva superpuesta",
        content: new OA\JsonContent(example:["message" => "Este usuario ya tiene una reserva para esa misma fecha"])
    )]
    public function reservar() {
        try {
            $paciente = $this->usuarioAutenticado();

            $input = $this->jsonBody();
            ReservaValidator::validarRequestCrear($input);
    
            $reserva = $this->service->reservar(ReservaMapper::toRequestCrear($input, $paciente->id));
    
            return $this->jsonResponse(201, $reserva);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
    #[OA\Patch(
        path: "/reservas/{id}",
        summary: "Actualizar una reserva",
        description: "El admin puede modificar cualquier reserva; el profesional solo las de su agenda. Solo se reprograma una reserva Confirmada. Estados: Confirmada puede pasar a Completada o No asistio (una vez ocurrida) o a Cancelada; Completada y No asistio se pueden corregir entre sí; Cancelada es definitiva.",
        tags: ["Reservas"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\Parameter(
        name: "id",
        in: "path",
        required: true,
        schema: new OA\Schema(type:"integer")
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(ref: "#/components/schemas/ActualizarReservaRequest")
    )]
    #[OA\Response(
        response: 200,
        description: "Reserva actualizada",
        content: new OA\JsonContent(ref: "#/components/schemas/RespuestaReserva")
    )]
    #[OA\Response(
        response: 400,
        description: "Campos erroneos",
        content: new OA\JsonContent(example:["message" => "La fecha no puede ser en el pasado"])
    )]
    #[OA\Response(
        response: 404,
        description: "No hay resultado",
        content: new OA\JsonContent(example:["message" => "No se encontro una reserva con ese id"])
    )]
    public function actualizarReserva(string $id) {
        try {
            ReservaValidator::validarID($id);
            $input = $this->jsonBody();
            ReservaValidator::validarRequestActualizar($input);

            $reservaActualizada = $this->service->actualizarReserva((int) $id, ReservaMapper::toRequestActualizar($input), $this->usuarioAutenticado());

            return $this->jsonResponse(200, $reservaActualizada);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
    #[OA\Get(
        path: "/profesionales/{id}/disponibilidad",
        summary: "Turnos de un día de la agenda de un profesional",
        description: "Devuelve los turnos de 30 minutos del horario del consultorio y cuáles están libres. Si quien consulta es paciente, también se marcan ocupados los horarios en que él ya tiene otro turno. No expone quién tiene cada turno.",
        tags: ["Reservas"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    #[OA\Parameter(name: "fecha", in: "query", required: true, description: "YYYY-MM-DD, entre hoy y 180 días", schema: new OA\Schema(type: "string", format: "date"))]
    #[OA\Response(
        response: 200,
        description: "Agenda del día",
        content: new OA\JsonContent(ref: "#/components/schemas/RespuestaDisponibilidad")
    )]
    #[OA\Response(
        response: 400,
        description: "Fecha ausente, mal formada, pasada o demasiado lejana",
        content: new OA\JsonContent(example: ["message" => "Los datos ingresados no son válidos.", "errors" => ["fecha" => "La fecha no puede ser en el pasado"]])
    )]
    #[OA\Response(
        response: 404,
        description: "El profesional no existe o está dado de baja",
        content: new OA\JsonContent(example: ["message" => "Profesional con identificador '99' no encontrado"])
    )]
    #[OA\Response(
        response: 422,
        description: "El profesional no tiene horario de atención cargado",
        content: new OA\JsonContent(example: ["message" => "El profesional todavía no tiene un horario de atención cargado"])
    )]
    public function disponibilidad(string $id) {
        try {
            ReservaValidator::validarID($id);
            ReservaValidator::validarConsultaDisponibilidad($_GET);

            $agenda = $this->service->disponibilidad((int) $id, $_GET["fecha"], $this->usuarioAutenticado());

            return $this->jsonResponse(200, $agenda);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Put(
        path: "/reservas/cancelar/{id}",
        summary: "Cancelar una reserva",
        tags: ["Reservas"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\Parameter(
        name: "id",
        in: "path",
        required: true,
        schema: new OA\Schema(type:"integer")
    )]
    #[OA\Response(
        response: 200,
        description: "Reserva cancelada!",
        content: new OA\JsonContent(example:["message" => "Reserva cancelada!"])
    )]
    #[OA\Response(
        response: 400,
        description: "Cancelacion tardia",
        content: new OA\JsonContent(example:["message" => "Solo se puede cancelar una reserva con Xhs de anticipacion"])
    )]
    #[OA\Response(
        response: 409,
        description: "La reserva ya fue cancelada o completada",
        content: new OA\JsonContent(example:["message" => "La reserva ya fue cancelada!"])
    )]
    #[OA\Response(
        response: 500,
        description: "Error del servidor",
        content: new OA\JsonContent(example:["message" => "Error Interno del Servidor!"])
    )]
    public function cancelarReserva(string $id) {
        try {
            $paciente = $this->usuarioAutenticado();
            ReservaValidator::validarID($id);

            $this->service->cancelarReserva((int) $id, $paciente);
    
            return $this->jsonResponse(200, ["message" => "Reserva cancelada!"]);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}