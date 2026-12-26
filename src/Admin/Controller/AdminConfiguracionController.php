<?php
namespace App\Admin\Controller;

use App\Admin\Mapper\AdminMapper;
use App\Admin\Service\ConfiguracionService;
use App\Admin\Validators\AdminValidator;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AdminConfiguracionController extends BaseController {
    public function __construct(private ConfiguracionService $service) {}

    #[OA\Get(path: "/admin/configuracion/contacto", summary: "Contacto que ven los usuarios", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Response(response: 200, description: "Contacto vigente", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaContacto"))]
    public function obtenerContacto() {
        try {
            return $this->jsonResponse(200, $this->service->obtenerContacto());
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Put(path: "/admin/configuracion/contacto", summary: "Cambiar el contacto. Un dato vacio deja de mostrarse", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(properties: [new OA\Property(property: "email", type: "string"), new OA\Property(property: "telefono", type: "string"), new OA\Property(property: "horario", type: "string")]))]
    #[OA\Response(response: 200, description: "Guardado", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaContacto"))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    public function guardarContacto() {
        try {
            $input = $this->jsonBody();
            AdminValidator::validarContacto($input);

            return $this->jsonResponse(200, $this->service->guardarContacto($input, $this->usuarioAutenticado()));
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Get(path: "/admin/configuracion/smtp", summary: "Configuracion de envio. Nunca devuelve usuario ni contraseña", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Response(response: 200, description: "Configuracion vigente", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaSmtp"))]
    public function obtenerSmtp() {
        try {
            return $this->jsonResponse(200, $this->service->obtenerSmtp());
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Put(path: "/admin/configuracion/smtp", summary: "Cambiar la configuracion de envio", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: "#/components/schemas/SmtpRequest"))]
    #[OA\Response(response: 200, description: "Guardada", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaSmtp"))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    #[OA\Response(response: 422, description: "Contraseña del admin incorrecta, falta la contraseña SMTP, o no se pudo conectar")]
    #[OA\Response(response: 429, description: "Demasiados intentos")]
    public function guardarSmtp() {
        try {
            $input = $this->jsonBody();
            AdminValidator::validarSmtp($input);

            $guardada = $this->service->guardarSmtp(AdminMapper::toSmtpRequest($input), $this->usuarioAutenticado(), $this->clientIp());

            return $this->jsonResponse(200, $guardada);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}
