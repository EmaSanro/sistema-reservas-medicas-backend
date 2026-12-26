<?php
namespace App\Routing;

use App\Middleware\AuthMiddleware;
use App\Security\RequestContext;

class Router {
    private array $routes = [];

    /** @var array<string, list<string>> prefijo oculto => roles que pueden verlo */
    private array $ocultos = [];

    /**
     * Las rutas bajo $prefijo no existen para quien no tenga uno de esos roles:
     * responden el mismo 404 que una ruta inventada, con cualquier verbo.
     *
     * @param list<string> $roles
     */
    public function ocultar(string $prefijo, array $roles): void {
        $this->ocultos[$prefijo] = $roles;
    }

    /**
     * En todos los verbos, $rolesPermitidos define el acceso a la ruta:
     *   null  -> ruta publica, no se valida el token
     *   []    -> requiere token valido, cualquier rol
     *   [...] -> requiere token valido y alguno de esos roles
     *
     * $permitePasswordTemporal: la ruta se puede usar antes de cambiar la
     * contraseña temporal.
     */
    public function get(string $ruta, callable|array $operador, ?array $rolesPermitidos = null, bool $permitePasswordTemporal = false) {
        $this->addRoute("GET", $ruta, $operador, $rolesPermitidos, $permitePasswordTemporal);
    }
    public function post(string $ruta, callable|array $operador, ?array $rolesPermitidos = null, bool $permitePasswordTemporal = false) {
        $this->addRoute("POST", $ruta, $operador, $rolesPermitidos, $permitePasswordTemporal);
    }
    public function put(string $ruta, callable|array $operador, ?array $rolesPermitidos = null, bool $permitePasswordTemporal = false) {
        $this->addRoute("PUT", $ruta, $operador, $rolesPermitidos, $permitePasswordTemporal);
    }
    public function patch(string $ruta, callable|array $operador, ?array $rolesPermitidos = null, bool $permitePasswordTemporal = false) {
        $this->addRoute("PATCH", $ruta, $operador, $rolesPermitidos, $permitePasswordTemporal);
    }
    public function delete(string $ruta, callable|array $operador, ?array $rolesPermitidos = null, bool $permitePasswordTemporal = false) {
        $this->addRoute("DELETE", $ruta, $operador, $rolesPermitidos, $permitePasswordTemporal);
    }

    private function addRoute(string $verbo, string $ruta, callable|array $operador, ?array $rolesPermitidos, bool $permitePasswordTemporal) {
        $this->routes[] = [
            "verbo" => $verbo,
            "ruta" => $ruta,
            "operador" => $operador,
            "roles" => $rolesPermitidos,
            "passwordTemporal" => $permitePasswordTemporal
        ];
    }

    public function dispatch() {
        header('Content-Type: application/json; charset=utf-8');
        $verbo = $_SERVER['REQUEST_METHOD'];
        $URL = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
        if ($basePath !== '' && str_starts_with($URL, $basePath)) {
            $URL = substr($URL, strlen($basePath));
        }
        $URL = "/" . trim($URL, "/");

        foreach($this->ocultos as $prefijo => $roles) {
            if($URL === $prefijo || str_starts_with($URL, $prefijo . "/")) {
                if(!AuthMiddleware::conoceRutaOculta($roles)) {
                    $this->noEncontrada();
                    return;
                }
                // Ya sabe que existe: ahora valen los errores normales (401, 403).
                RequestContext::setUsuario(AuthMiddleware::handle($roles));
            }
        }
        
        foreach($this->routes as $route) {
            $pattern = "#^" . preg_replace("/:[a-zA-Z0-9]+/", '([^/]+)', $route["ruta"]) . "$#";

            if($verbo === $route["verbo"] && preg_match($pattern, $URL, $matches)) {
                // Quitamos el primer elemento (que es la URL completa) para quedarnos con los parámetros
                array_shift($matches);

                if($route["roles"] !== null) {
                    RequestContext::setUsuario(AuthMiddleware::handle($route["roles"], $route["passwordTemporal"]));
                }

                $operador = $route["operador"];

                if(is_array($operador)) {
                    [$controller, $method] = $operador;
                    // Pasamos los parámetros extraídos al método del controlador
                    $controller->$method(...$matches);
                } else {
                    // Si es una función anónima, también le pasamos los parámetros
                    $operador(...$matches);
                }
                return;
            }
        }
        $this->noEncontrada();
    }

    private function noEncontrada(): void {
        http_response_code(404);
        echo json_encode(["message" => "Ruta no encontrada"], JSON_UNESCAPED_UNICODE);
    }
}
