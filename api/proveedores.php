<?php
/*
 * API de proveedores
 *   GET  api/proveedores.php -> lista de proveedores
 *   POST api/proveedores.php -> registra uno {nombre, telefono}
 */
require __DIR__ . '/_inicio.php';
require_once __DIR__ . '/../includes/modelos/compras.php';

apiInicio();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = cuerpoJson();
    registrarProveedor((string) ($d['nombre'] ?? ''), (string) ($d['telefono'] ?? ''));
}

responder([
    'ok'          => true,
    'mensaje'     => $_SERVER['REQUEST_METHOD'] === 'POST' ? 'Proveedor registrado correctamente.' : null,
    'proveedores' => listarProveedores(),
]);
