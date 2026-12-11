<?php
/*
 * ENCABEZADO COMÚN (se incluye al inicio de cada página)
 *
 * Variables que puede definir la página ANTES de incluir este archivo:
 *   $titulo       Texto de la pestaña del navegador.            Ej: 'Inventario'
 *   $paginaActiva Enlace del menú que se marca como activo.     Ej: 'inventario'
 *   $mostrarMenu  false para páginas sin menú (login).          Por defecto: true
 *   $usarTablas   true si la página usa jQuery + DataTables.    Por defecto: false
 *   $requiereSesion false para páginas públicas (login).        Por defecto: igual a $mostrarMenu
 *
 * Después de incluir este archivo la página puede usar:
 *   $usuario      datos del usuario con sesión (id, nombre, rol, id_centro)
 *   $puedeEditar  true solo para el rol ENCARGADO (Director y Supervisor solo consultan)
 */
require_once __DIR__ . '/auth.php';

$titulo         = $titulo ?? 'Inicio';
$paginaActiva   = $paginaActiva ?? '';
$mostrarMenu    = $mostrarMenu ?? true;
$usarTablas     = $usarTablas ?? false;
$requiereSesion = $requiereSesion ?? $mostrarMenu;

// Las páginas del sistema exigen sesión iniciada
$usuario     = $requiereSesion ? requiereSesion() : usuarioActual();
$puedeEditar = esEncargado();

// Menú: clave => [texto, archivo]
$menu = [
    'beneficiarios' => ['Beneficiarios',     'beneficiarios.php'],
    'menus'         => ['Menús',             'menus.php'],
    'inventario'    => ['Inventario',        'inventario.php'],
    'compras'       => ['Compras',           'compras.php'],
    'raciones'      => ['Raciones servidas', 'raciones.php'],
    'reportes'      => ['Reportes',          'reportes.php'],
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titulo) ?> | Comedores Estudiantiles</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,100..900;1,100..900&display=swap"
        rel="stylesheet">

    <?php if ($usarTablas): ?>
        <link rel="stylesheet" href="assets/vendor/datatables/dataTables.dataTables.min.css">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/css/estilo.css">
    <?php if ($usuario !== null): ?>
        <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <?php endif; ?>
</head>

<body data-puede-editar="<?= $puedeEditar ? '1' : '0' ?>">
    <h1>Comedores Estudiantiles</h1>

    <?php if ($mostrarMenu): ?>
        <nav id="menu" aria-label="Módulos del sistema">
            <?php foreach ($menu as $clave => [$texto, $archivo]): ?>
                <a href="<?= e($archivo) ?>"<?= $clave === $paginaActiva ? ' class="activo" aria-current="page"' : '' ?>><?= e($texto) ?></a>
            <?php endforeach; ?>
            <a href="logout.php">Cerrar sesión</a>
        </nav>
    <?php endif; ?>

    <?php if ($mostrarMenu && $usuario !== null): $centroActual = centroActivo(); ?>
        <!-- Quién está conectado y con qué centro trabaja -->
        <div class="sesion">
            <span>
                <strong><?= e($usuario['nombre']) ?></strong> · <?= e(nombreRol($usuario['rol'])) ?>
                <?= $puedeEditar ? '' : ' (solo consulta)' ?>
            </span>

            <?php if (esSupervisor()): ?>
                <form method="post" action="cambiar_centro.php">
                    <?= campoCsrf() ?>
                    <input type="hidden" name="volver" value="<?= e(basename($_SERVER['SCRIPT_NAME'])) ?>">
                    <label for="centro-activo">Centro:</label>
                    <select id="centro-activo" name="id_centro" onchange="this.form.submit()">
                        <?php foreach (listaCentros() as $c): ?>
                            <option value="<?= (int) $c['id_centro'] ?>"<?= (int) $c['id_centro'] === (int) $centroActual['id_centro'] ? ' selected' : '' ?>><?= e($c['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit">Cambiar</button></noscript>
                </form>
            <?php else: ?>
                <span>Centro: <strong><?= e($centroActual['nombre']) ?></strong></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <main>
