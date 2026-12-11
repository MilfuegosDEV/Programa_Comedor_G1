<?php
/*
 * API de raciones servidas y desperdicios
 *   GET  api/raciones.php -> menús pendientes, raciones registradas, desperdicios, productos
 *   POST api/raciones.php {accion:'raciones',   id_menu, cantidad}
 *   POST api/raciones.php {accion:'desperdicio', id_producto, cantidad, fecha, motivo, detalle}
 */
require __DIR__ . '/_inicio.php';
require_once __DIR__ . '/../includes/modelos/raciones.php';

$usuario = apiInicio();
$centro  = idCentroActivo();
$mensaje = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = cuerpoJson();
    $accion = $d['accion'] ?? '';

    if ($accion === 'raciones') {
        $descontado = registrarRaciones($centro, $usuario['id'], $d['id_menu'] ?? null, $d['cantidad'] ?? null);
        $mensaje = 'Raciones registradas. Se descontó del inventario: '
            . ($descontado ? implode(', ', $descontado) : 'nada (el menú no tiene ingredientes en su receta)') . '.';
    } elseif ($accion === 'desperdicio') {
        registrarDesperdicio($centro, $usuario['id'], $d);
        $mensaje = 'Desperdicio registrado y descontado del inventario.';
    } else {
        throw new ReglaNegocio('Acción no reconocida.');
    }
}

$productos = [];
foreach (obtenerExistencias($centro) as $p) {
    $productos[] = ['id_producto' => $p['id_producto'], 'nombre' => $p['nombre'] . ' (' . $p['unidad_medida'] . ')'];
}

responder([
    'ok'          => true,
    'mensaje'     => $mensaje,
    'menus'       => menusPendientesDeRaciones($centro),
    'raciones'    => listarRacionesDelCentro($centro),
    'desperdicios' => listarDesperdicios($centro),
    'productos'   => $productos,
    'motivos'     => MOTIVOS_DESPERDICIO,
]);
