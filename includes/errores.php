<?php
/*
 * Errores comunes del sistema.
 *
 *  ReglaNegocio : mensaje pensado para el usuario ("No hay suficiente existencia...").
 *                 Las páginas y la API lo muestran tal cual.
 *  falloFatal() : error técnico (ej. MySQL apagado). Muestra un mensaje genérico
 *                 y guarda el detalle en el log de PHP (XAMPP: apache/logs/error.log).
 */

class ReglaNegocio extends Exception
{
}

function falloFatal(string $mensaje, int $codigo = 500): void
{
    http_response_code($codigo);

    if (defined('ES_API')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="es"><meta charset="UTF-8"><title>Error</title>'
            . '<body style="font-family:sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem">'
            . '<h1>Comedores Estudiantiles</h1><p>' . htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    }
    exit;
}
