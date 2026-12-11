<?php
/*
 * API de catálogos: productos activos (para llenar las listas desplegables).
 *   GET api/catalogos.php -> productos y proveedores
 */
require __DIR__ . '/_inicio.php';
require_once __DIR__ . '/../includes/modelos/compras.php';

apiInicio();

$productos = bd()->query('SELECT id_producto, nombre, unidad_medida FROM productos WHERE activo = 1 ORDER BY nombre')->fetchAll();
foreach ($productos as &$p) {
    $p['id_producto'] = (int) $p['id_producto'];
}

responder(['ok' => true, 'productos' => $productos, 'proveedores' => listarProveedores()]);
