<?php
/*
 * INICIO COMÚN DE LOS ENDPOINTS DE LA API (devuelven JSON)
 *
 * Cada archivo de api/ hace:
 *     require __DIR__ . '/_inicio.php';
 *     $usuario = apiInicio();           // valida sesión (y rol + CSRF si es POST)
 *     ... responder(['ok' => true, ...]);
 *
 * Reglas:
 *   - GET  : cualquier usuario con sesión (consulta).
 *   - POST : solo ENCARGADO, con cabecera X-CSRF-Token válida y cuerpo JSON.
 *   - El centro SIEMPRE sale de la sesión (idCentroActivo()), nunca del navegador.
 */
define('ES_API', true);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function apiInicio(): array
{
    // Errores: los de regla de negocio se muestran al usuario; los técnicos solo van al log
    set_exception_handler(function (Throwable $ex) {
        if ($ex instanceof ReglaNegocio) {
            responder(['ok' => false, 'mensaje' => $ex->getMessage()], 422);
        }
        error_log('[Comedor API] ' . $ex->getMessage() . ' en ' . $ex->getFile() . ':' . $ex->getLine());
        responder(['ok' => false, 'mensaje' => 'Ocurrió un error en el servidor. Intente de nuevo.'], 500);
    });

    $usuario = requiereSesion();
    $metodo  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($metodo === 'POST') {
        if (!esEncargado()) {
            responder(['ok' => false, 'mensaje' => 'Su rol solo permite consultar información.'], 403);
        }
        if (!csrfValido($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
            responder(['ok' => false, 'mensaje' => 'Solicitud no válida. Recargue la página e intente de nuevo.'], 403);
        }
    } elseif ($metodo !== 'GET') {
        responder(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
    }

    return $usuario;
}

// Cuerpo JSON de una petición POST
function cuerpoJson(): array
{
    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) {
        throw new ReglaNegocio('La solicitud no tiene el formato esperado.');
    }
    return $datos;
}
