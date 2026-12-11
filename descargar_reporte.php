<?php
/*
 * Descarga un reporte .txt guardado en reportes_generados/.
 * Exige sesión y que el archivo sea del centro activo (la carpeta no se puede
 * abrir directamente desde el navegador: ver reportes_generados/.htaccess).
 */
require_once __DIR__ . '/includes/auth.php';
requiereSesion();

$archivo = basename((string) ($_GET['archivo'] ?? ''));
$ruta    = __DIR__ . '/reportes_generados/' . $archivo;

$formatoValido = preg_match('/^reporte_[a-z]+_c(\d+)_\d{8}_\d{6}_[a-f0-9]{8}\.txt$/', $archivo, $partes) === 1;

if (!$formatoValido || (int) $partes[1] !== idCentroActivo() || !is_file($ruta)) {
    http_response_code(404);
    exit('Reporte no encontrado.');
}

header('Content-Type: text/plain; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $archivo . '"');
header('Content-Length: ' . filesize($ruta));
readfile($ruta);
