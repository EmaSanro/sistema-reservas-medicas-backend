<?php
namespace App\Auth\Controller;

use App\Auth\Mapper\AuthMapper;
use App\Auth\Service\AuthService;
use App\Auth\Validators\AuthValidator;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AuthController extends BaseController {

    private const EJEMPLO_CUENTA_INACTIVA = [
        "message" => "Tu cuenta está inactiva. Para reactivarla, comunicate con la administración de la clínica.",
        "code" => "USUARIO_INACTIVO",
        "contacto" => ["email" => "soporte@clinica.com", "telefono" => "+54 291 450-0000", "horario" => "Lunes a viernes de 8 a 18"],
    ];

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
        description: "Credenciales incorrectas, o credenciales correctas de una cuenta dada de baja. El segundo caso trae code USUARIO_INACTIVO y, si estan configurados, los datos de contacto de la clinica para reactivarla. Con credenciales incorrectas nunca se informa el estado de la cuenta.",
        content: new OA\JsonContent(ref: "#/components/schemas/ErrorAutenticacion", examples: [
            new OA\Examples(example: "credenciales", summary: "Credenciales incorrectas", value: ["message" => "Las credenciales proporcionadas son incorrectas. Por favor, verifica tu email/telefono y contraseña."]),
            new OA\Examples(example: "inactiva", summary: "Cuenta dada de baja", value: self::EJEMPLO_CUENTA_INACTIVA),
        ])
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

    #[OA\Patch(
        path: "/auth/password",
        summary: "Cambiar la propia contraseña",
        description: "Invalida todos los tokens anteriores y devuelve uno nuevo. Es la unica escritura permitida mientras la contraseña es temporal.",
        tags: ["Auth"],
        security: [ ["bearerAuth" => []] ]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(ref: "#/components/schemas/CambiarPasswordRequest")
    )]
    #[OA\Response(response: 200, description: "Contraseña cambiada", content: new OA\JsonContent(ref: "#/components/schemas/LoginResponse"))]
    #[OA\Response(response: 400, description: "Faltan campos o tienen un formato invalido")]
    #[OA\Response(response: 401, description: "Token invalido o expirado, o cuenta dada de baja")]
    #[OA\Response(response: 422, description: "La contraseña actual no es correcta (campo password_actual) o la nueva no cumple la politica (campo password_nueva)")]
    #[OA\Response(response: 429, description: "Demasiados intentos")]
    public function cambiarPassword() {
        try {
            $input = $this->jsonBody();
            AuthValidator::validateInputCambiarPassword($input);

            $response = $this->service->cambiarPassword(
                $this->usuarioAutenticado(),
                AuthMapper::toCambiarPasswordRequest($input),
                $this->clientIp()
            );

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
        description: "Token no proporcionado, invalido o expirado, o cuenta dada de baja (code USUARIO_INACTIVO, con los datos de contacto de la clinica)",
        content: new OA\JsonContent(ref: "#/components/schemas/ErrorAutenticacion", examples: [
            new OA\Examples(example: "token", summary: "Token invalido o expirado", value: ["message" => "Token invalido o expirado"]),
            new OA\Examples(example: "inactiva", summary: "Cuenta dada de baja", value: self::EJEMPLO_CUENTA_INACTIVA),
        ])
    )]
    #[OA\Response(
        response: 404,
        description: "El usuario del token ya no existe",
        content: new OA\JsonContent(example:["message" => "Usuario con identificador '10' no encontrado"])
    )]
    public function me() {
        try {
            $usuario = $this->usuarioAutenticado();

            $response = $this->service->obtenerUsuarioActual($usuario->id, $usuario->debeCambiarPassword);

            $this->jsonResponse(200, $response);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}