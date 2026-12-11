<?php
/* Cambia el centro con el que trabaja un SUPERVISOR (los demás roles tienen un centro fijo) */
require_once __DIR__ . '/includes/auth.php';
requiereSesion();

$paginasPermitidas = ['beneficiarios.php', 'menus.php', 'inventario.php', 'compras.php', 'raciones.php', 'reportes.php'];
$volver = basename((string) ($_POST['volver'] ?? ''));
if (!in_array($volver, $paginasPermitidas, true)) {
    $volver = 'beneficiarios.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrfValido($_POST['csrf'] ?? null)) {
    cambiarCentroActivo((int) ($_POST['id_centro'] ?? 0));
}

header('Location: ' . $volver);
exit;
