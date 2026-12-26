<?php
namespace App\Auth\Controller;

use App\Auth\Mapper\AuthMapper;
use App\Auth\Service\AuthService;
use App\Auth\Validators\AuthValidator;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AuthController extends BaseController {

    public function __construct(private AuthService $service) { }

    #[OA\Post(
        path: "/auth/login",
        summary: "Loguearse",
        tags:["Auth"]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(ref: "#/components/schemas/LoginRequest")
    )]
    #[OA\Response(
        response: 200,
        description: "Logueado correctamente",
        content: new OA\JsonContent(ref: "#/components/schemas/LoginResponse")
    )]
    #[OA\Response(
        response: 400,
        description: "JSON invalido o datos de logueo incompletos",
        content: new OA\JsonContent(example: "Json Invalido")
    )]
    #[OA\Response(
        response: 401,
        description: "Datos incorrectos",
        content: new OA\JsonContent(example:["message" => "Credenciales incorrectas"])
    )]
    #[OA\Response(
        response: 403,
        description: "La cuenta se encuentra dada de baja",
        content: new OA\JsonContent(example:["message" => "Este usuario se encuentra dado de baja"])
    )]
    #[OA\Response(
        response: 429,
        description: "Demasiados intentos. Incluye header Retry-After con los segundos restantes",
        content: new OA\JsonContent(example:["message" => "Demasiados intentos. Probá de nuevo más tarde."])
    )]
    public function login() {
        try {
            $input = $this->jsonBody();
            AuthValidator::validateInputLogin($input);

            $response = $this->service->login(AuthMapper::toLoginRequest($input), $this->clientIp());

            $this->jsonResponse(200, $response);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Get(
        path: "/auth/me",
        summary: "Datos del usuario autenticado",
        tags: ["Auth"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\Response(
        response: 200,
        description: "Datos actuales del usuario dueño del token",
        content: new OA\JsonContent(ref: "#/components/schemas/UsuarioActualResponse")
    )]
    #[OA\Response(
        response: 401,
        description: "Token no proporcionado, invalido o expirado",
        content: new OA\JsonContent(example:["message" => "Token invalido o expirado"])
    )]
    #[OA\Response(
        response: 403,
        description: "La cuenta se encuentra dada de baja",
        content: new OA\JsonContent(example:["message" => "Este usuario se encuentra dado de baja"])
    )]
    #[OA\Response(
        response: 404,
        description: "El usuario del token ya no existe",
        content: new OA\JsonContent(example:["message" => "Usuario con identificador '10' no encontrado"])
    )]
    public function me() {
        try {
            $usuario = $this->usuarioAutenticado();

            $response = $this->service->obtenerUsuarioActual((int) $usuario->id);

            $this->jsonResponse(200, $response);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}