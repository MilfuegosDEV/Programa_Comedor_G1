<?php
/*
 * API de compras
 *   GET  api/compras.php -> compras del centro
 *   POST api/compras.php -> registra una compra {id_proveedor, fecha, numero_factura, detalle[]}
 *                           (queda APROBADA y suma al inventario)
 */
require __DIR__ . '/_inicio.php';
require_once __DIR__ . '/../includes/modelos/compras.php';

$usuario = apiInicio();
$centro  = idCentroActivo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    registrarCompra($centro, $usuario['id'], cuerpoJson());
}

responder([
    'ok'      => true,
    'mensaje' => $_SERVER['REQUEST_METHOD'] === 'POST' ? 'Compra registrada correctamente. El inventario se actualizó.' : null,
    'compras' => listarComprasDelCentro($centro),
]);
