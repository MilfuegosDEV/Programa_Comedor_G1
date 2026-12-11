<?php
/*
 * MODELO DE RACIONES SERVIDAS Y DESPERDICIOS
 *
 * Al registrar las raciones de un menú se descuenta del inventario, según la
 * receta (platillo_ingredientes), la cantidad de cada ingrediente:
 *      ingrediente × raciones, sumado por todos los platillos del menú.
 * Cada descuento queda como movimiento SALIDA / RACION.
 * Las cantidades se redondean a 2 decimales (así guarda el schema el inventario).
 */
require_once __DIR__ . '/inventario.php';

const TIEMPOS_COMIDA = ['DESAYUNO' => 'Desayuno', 'ALMUERZO' => 'Almuerzo', 'MERIENDA' => 'Merienda'];
const MOTIVOS_DESPERDICIO = ['VENCIMIENTO' => 'Vencimiento', 'DETERIORO' => 'Deterioro', 'SOBRANTE' => 'Sobrante', 'OTRO' => 'Otro'];
const RACIONES_MAXIMAS = 100000;

// Menús del centro que ya pueden registrar raciones (fecha de hoy o anterior y sin raciones registradas)
function menusPendientesDeRaciones(int $idCentro): array
{
    $st = bd()->prepare(
        "SELECT m.id_menu, m.fecha, m.tiempo_comida,
                GROUP_CONCAT(pl.nombre ORDER BY pl.nombre SEPARATOR ', ') AS platillos
         FROM menus m
         LEFT JOIN menu_platillos mp ON mp.id_menu = m.id_menu
         LEFT JOIN platillos pl ON pl.id_platillo = mp.id_platillo
         WHERE m.id_centro = ? AND m.fecha <= CURDATE()
           AND NOT EXISTS (SELECT 1 FROM raciones_servidas r WHERE r.id_menu = m.id_menu)
         GROUP BY m.id_menu, m.fecha, m.tiempo_comida
         ORDER BY m.fecha DESC, m.tiempo_comida"
    );
    $st->execute([$idCentro]);

    $lista = [];
    foreach ($st->fetchAll() as $f) {
        $lista[] = [
            'id_menu' => (int) $f['id_menu'],
            'texto'   => fechaCorta($f['fecha']) . ' · ' . (TIEMPOS_COMIDA[$f['tiempo_comida']] ?? $f['tiempo_comida'])
                . ' · ' . ($f['platillos'] ?? '(sin platillos)'),
        ];
    }
    return $lista;
}

function listarRacionesDelCentro(int $idCentro, int $limite = 30): array
{
    $st = bd()->prepare(
        "SELECT m.fecha, m.tiempo_comida, r.cantidad_raciones, u.nombre AS registrado_por,
                GROUP_CONCAT(pl.nombre ORDER BY pl.nombre SEPARATOR ', ') AS platillos
         FROM raciones_servidas r
         JOIN menus m ON m.id_menu = r.id_menu
         JOIN usuarios u ON u.id_usuario = r.id_usuario
         LEFT JOIN menu_platillos mp ON mp.id_menu = m.id_menu
         LEFT JOIN platillos pl ON pl.id_platillo = mp.id_platillo
         WHERE m.id_centro = ?
         GROUP BY r.id_racion, m.fecha, m.tiempo_comida, r.cantidad_raciones, u.nombre
         ORDER BY m.fecha DESC, m.tiempo_comida DESC
         LIMIT " . (int) $limite
    );
    $st->execute([$idCentro]);

    $lista = [];
    foreach ($st->fetchAll() as $f) {
        $lista[] = [
            'fecha'     => fechaCorta($f['fecha']),
            'tiempo'    => TIEMPOS_COMIDA[$f['tiempo_comida']] ?? $f['tiempo_comida'],
            'platillos' => $f['platillos'] ?? '—',
            'raciones'  => (int) $f['cantidad_raciones'],
            'registro'  => $f['registrado_por'],
        ];
    }
    return $lista;
}

function registrarRaciones(int $idCentro, int $idUsuario, $idMenu, $cantidad): array
{
    if (!is_numeric($idMenu) || !is_numeric($cantidad)) {
        throw new ReglaNegocio('Debe seleccionar el menú e indicar la cantidad de raciones servidas.');
    }
    if (floor((float) $cantidad) !== (float) $cantidad) {
        throw new ReglaNegocio('La cantidad de raciones debe ser un número entero.');
    }
    $cantidad = (int) $cantidad;
    if ($cantidad < 1 || $cantidad > RACIONES_MAXIMAS) {
        throw new ReglaNegocio('La cantidad de raciones debe estar entre 1 y ' . RACIONES_MAXIMAS . '.');
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        // El menú debe ser de ESTE centro y no tener raciones aún (se bloquea para evitar doble registro)
        $st = $pdo->prepare('SELECT id_menu, fecha FROM menus WHERE id_menu = ? AND id_centro = ? FOR UPDATE');
        $st->execute([(int) $idMenu, $idCentro]);
        $menu = $st->fetch();
        if (!$menu) {
            throw new ReglaNegocio('El menú seleccionado no existe.');
        }
        if ($menu['fecha'] > date('Y-m-d')) {
            throw new ReglaNegocio('No se pueden registrar raciones de un menú con fecha futura.');
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM raciones_servidas WHERE id_menu = ?');
        $st->execute([$menu['id_menu']]);
        if ((int) $st->fetchColumn() > 0) {
            throw new ReglaNegocio('Ese menú ya tiene sus raciones registradas.');
        }

        // Ingredientes de todos los platillos del menú, sumados por producto
        $st = $pdo->prepare(
            'SELECT p.id_producto, p.nombre, p.unidad_medida, SUM(pi.cantidad_por_racion) AS por_racion
             FROM menu_platillos mp
             JOIN platillo_ingredientes pi ON pi.id_platillo = mp.id_platillo
             JOIN productos p ON p.id_producto = pi.id_producto
             WHERE mp.id_menu = ?
             GROUP BY p.id_producto, p.nombre, p.unidad_medida
             ORDER BY p.nombre'
        );
        $st->execute([$menu['id_menu']]);
        $ingredientes = $st->fetchAll();

        $pdo->prepare('INSERT INTO raciones_servidas (id_menu, id_usuario, cantidad_raciones) VALUES (?, ?, ?)')
            ->execute([$menu['id_menu'], $idUsuario, $cantidad]);
        $idRacion = (int) $pdo->lastInsertId();

        $descontado = [];
        foreach ($ingredientes as $ing) {
            $total = round((float) $ing['por_racion'] * $cantidad, 2);
            if ($total <= 0) {
                continue; // cantidad tan pequeña que redondea a 0
            }
            aplicarMovimiento($pdo, $idCentro, (int) $ing['id_producto'], $idUsuario, 'SALIDA', 'RACION', $idRacion,
                $total, 'Raciones del menú #' . $menu['id_menu']);
            $descontado[] = $ing['nombre'] . ' ' . rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.') . ' ' . $ing['unidad_medida'];
        }

        $pdo->commit();
        return $descontado;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function listarDesperdicios(int $idCentro, int $limite = 20): array
{
    $st = bd()->prepare(
        'SELECT d.fecha, p.nombre AS producto, p.unidad_medida, d.cantidad, d.motivo, d.detalle
         FROM desperdicios d JOIN productos p ON p.id_producto = d.id_producto
         WHERE d.id_centro = ?
         ORDER BY d.fecha DESC, d.id_desperdicio DESC
         LIMIT ' . (int) $limite
    );
    $st->execute([$idCentro]);

    $lista = [];
    foreach ($st->fetchAll() as $f) {
        $lista[] = [
            'fecha'    => fechaCorta($f['fecha']),
            'producto' => $f['producto'],
            'cantidad' => (float) $f['cantidad'],
            'unidad'   => $f['unidad_medida'],
            'motivo'   => MOTIVOS_DESPERDICIO[$f['motivo']] ?? $f['motivo'],
            'detalle'  => $f['detalle'],
        ];
    }
    return $lista;
}

function registrarDesperdicio(int $idCentro, int $idUsuario, array $d): void
{
    $idProducto = $d['id_producto'] ?? '';
    $fecha      = (string) ($d['fecha'] ?? '');
    $motivo     = strtoupper((string) ($d['motivo'] ?? ''));
    $detalle    = trim((string) ($d['detalle'] ?? ''));

    if (!is_numeric($idProducto) || $fecha === '' || $motivo === '') {
        throw new ReglaNegocio('Debe seleccionar el producto, la fecha, la cantidad y el motivo.');
    }
    if (!isset(MOTIVOS_DESPERDICIO[$motivo])) {
        throw new ReglaNegocio('El motivo seleccionado no es válido.');
    }
    if (!fechaValida($fecha) || $fecha > date('Y-m-d')) {
        throw new ReglaNegocio('La fecha debe ser válida y no puede ser futura.');
    }
    if (mb_strlen($detalle) > 255) {
        throw new ReglaNegocio('El detalle no puede pasar de 255 caracteres.');
    }
    $cantidad = validarCantidad($d['cantidad'] ?? null);

    $pdo = bd();
    $st = $pdo->prepare('SELECT COUNT(*) FROM productos WHERE id_producto = ? AND activo = 1');
    $st->execute([(int) $idProducto]);
    if ((int) $st->fetchColumn() === 0) {
        throw new ReglaNegocio('El producto seleccionado no existe.');
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO desperdicios (id_centro, id_producto, id_usuario, fecha, cantidad, motivo, detalle) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$idCentro, (int) $idProducto, $idUsuario, $fecha, $cantidad, $motivo, $detalle !== '' ? $detalle : null]);
        $idDesperdicio = (int) $pdo->lastInsertId();

        aplicarMovimiento($pdo, $idCentro, (int) $idProducto, $idUsuario, 'SALIDA', 'DESPERDICIO', $idDesperdicio,
            $cantidad, 'Desperdicio: ' . MOTIVOS_DESPERDICIO[$motivo]);

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
