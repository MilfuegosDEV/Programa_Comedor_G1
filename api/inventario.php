<?php
/*
 * API de inventario
 *   GET  api/inventario.php  -> existencias (con alertas) y últimos movimientos
 *   POST api/inventario.php  -> registra un movimiento manual {id_producto, tipo, cantidad, vencimiento}
 */
require __DIR__ . '/_inicio.php';
require_once __DIR__ . '/../includes/modelos/inventario.php';

$usuario = apiInicio();
$centro  = idCentroActivo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = cuerpoJson();
    registrarMovimientoManual($centro, $usuario['id'], $d['id_producto'] ?? null, $d['tipo'] ?? '', $d['cantidad'] ?? null, $d['vencimiento'] ?? null);
}

responder([
    'ok'          => true,
    'mensaje'     => $_SERVER['REQUEST_METHOD'] === 'POST' ? 'Movimiento registrado correctamente.' : null,
    'existencias' => obtenerExistencias($centro),
    'movimientos' => obtenerUltimosMovimientos($centro, 10),
]);
