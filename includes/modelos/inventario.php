<?php
/*
 * MODELO DE INVENTARIO
 *
 * Regla del schema: cada vez que cambia el stock se inserta un movimiento en
 * movimientos_inventario Y se actualiza inventario.cantidad_actual, en la misma
 * transacción. Esa regla vive SOLO en aplicarMovimiento(): compras, raciones,
 * desperdicios y ajustes manuales pasan todos por ahí.
 */
require_once __DIR__ . '/../bd.php';
require_once __DIR__ . '/../funciones.php';

const DIAS_ALERTA_VENCIMIENTO = 7;
const CANTIDAD_MAXIMA = 99999999.99;

// Días que faltan para una fecha (negativo = ya pasó). null si no hay fecha.
function diasParaVencer(?string $fechaIso): ?int
{
    if ($fechaIso === null || $fechaIso === '') {
        return null;
    }
    $hoy   = new DateTime(date('Y-m-d'));
    $vence = new DateTime($fechaIso);
    return (int) $hoy->diff($vence)->format('%r%a');
}

// Alertas de un producto: "Stock bajo", "Vencido", "Por vencer (n días)"
function alertasDeProducto(float $cantidad, float $stockMinimo, ?string $vencimiento): array
{
    $alertas = [];

    if ($cantidad <= $stockMinimo) {
        $alertas[] = 'Stock bajo';
    }

    // Si no hay existencia no tiene sentido avisar que "vence"
    $dias = $cantidad > 0 ? diasParaVencer($vencimiento) : null;
    if ($dias !== null) {
        if ($dias < 0) {
            $alertas[] = 'Vencido';
        } elseif ($dias <= DIAS_ALERTA_VENCIMIENTO) {
            $alertas[] = 'Por vencer (' . $dias . ($dias === 1 ? ' día)' : ' días)');
        }
    }

    return $alertas;
}

// Existencias de TODOS los productos activos en el centro (los que nunca han entrado aparecen en 0)
function obtenerExistencias(int $idCentro): array
{
    $st = bd()->prepare(
        'SELECT p.id_producto, p.nombre, p.unidad_medida, p.stock_minimo,
                COALESCE(i.cantidad_actual, 0) AS cantidad_actual, i.fecha_vencimiento
         FROM productos p
         LEFT JOIN inventario i ON i.id_producto = p.id_producto AND i.id_centro = ?
         WHERE p.activo = 1
         ORDER BY p.nombre'
    );
    $st->execute([$idCentro]);

    $lista = [];
    foreach ($st->fetchAll() as $f) {
        $cantidad = (float) $f['cantidad_actual'];
        $minimo   = (float) $f['stock_minimo'];
        $lista[] = [
            'id_producto'       => (int) $f['id_producto'],
            'nombre'            => $f['nombre'],
            'unidad_medida'     => $f['unidad_medida'],
            'stock_minimo'      => $minimo,
            'cantidad_actual'   => $cantidad,
            'fecha_vencimiento' => $f['fecha_vencimiento'],
            'vencimiento_texto' => $f['fecha_vencimiento'] ? fechaCorta($f['fecha_vencimiento']) : null,
            'alertas'           => alertasDeProducto($cantidad, $minimo, $f['fecha_vencimiento']),
        ];
    }
    return $lista;
}

function obtenerUltimosMovimientos(int $idCentro, int $limite = 10): array
{
    $st = bd()->prepare(
        'SELECT m.fecha, p.nombre AS producto, p.unidad_medida, m.tipo, m.origen, m.cantidad
         FROM movimientos_inventario m
         JOIN productos p ON p.id_producto = m.id_producto
         WHERE m.id_centro = ?
         ORDER BY m.fecha DESC, m.id_movimiento DESC
         LIMIT ' . (int) $limite
    );
    $st->execute([$idCentro]);

    $nombresOrigen = ['COMPRA' => 'Compra', 'RACION' => 'Raciones', 'DESPERDICIO' => 'Desperdicio', 'AJUSTE' => 'Manual'];
    $lista = [];
    foreach ($st->fetchAll() as $f) {
        $lista[] = [
            'fecha'    => date('d/m/Y H:i', strtotime($f['fecha'])),
            'producto' => $f['producto'],
            'unidad'   => $f['unidad_medida'],
            'tipo'     => $f['tipo'] === 'ENTRADA' ? 'Entrada' : 'Salida',
            'origen'   => $nombresOrigen[$f['origen']] ?? $f['origen'],
            'cantidad' => (float) $f['cantidad'],
        ];
    }
    return $lista;
}

// Valida y redondea una cantidad (el schema guarda DECIMAL(10,2))
function validarCantidad($valor, string $nombreCampo = 'La cantidad'): float
{
    if (!is_numeric($valor)) {
        throw new ReglaNegocio($nombreCampo . ' debe ser un número.');
    }
    $cantidad = round((float) $valor, 2);
    if ($cantidad <= 0) {
        throw new ReglaNegocio($nombreCampo . ' debe ser un número mayor que cero.');
    }
    if ($cantidad > CANTIDAD_MAXIMA) {
        throw new ReglaNegocio($nombreCampo . ' es demasiado grande.');
    }
    return $cantidad;
}

/*
 * Registra un movimiento y actualiza el stock. DEBE llamarse dentro de una transacción.
 * Lanza ReglaNegocio si es una salida mayor que la existencia.
 */
function aplicarMovimiento(
    PDO $pdo,
    int $idCentro,
    int $idProducto,
    int $idUsuario,
    string $tipo,            // 'ENTRADA' | 'SALIDA'
    string $origen,          // 'COMPRA' | 'RACION' | 'DESPERDICIO' | 'AJUSTE'
    ?int $idReferencia,
    float $cantidad,
    ?string $observacion = null,
    ?string $vencimiento = null
): void {
    // La fila de inventario se crea en 0 la primera vez que entra el producto al centro
    $pdo->prepare('INSERT IGNORE INTO inventario (id_centro, id_producto, cantidad_actual) VALUES (?, ?, 0)')
        ->execute([$idCentro, $idProducto]);

    // FOR UPDATE: bloquea la fila para que dos personas no descuenten a la vez
    $st = $pdo->prepare(
        'SELECT i.cantidad_actual, i.fecha_vencimiento, p.nombre, p.unidad_medida
         FROM inventario i JOIN productos p ON p.id_producto = i.id_producto
         WHERE i.id_centro = ? AND i.id_producto = ? FOR UPDATE'
    );
    $st->execute([$idCentro, $idProducto]);
    $fila = $st->fetch();
    $actual = (float) $fila['cantidad_actual'];

    if ($tipo === 'SALIDA') {
        if ($cantidad > $actual + 0.00001) {
            throw new ReglaNegocio('No hay suficiente existencia de ' . $fila['nombre']
                . '. Disponible: ' . rtrim(rtrim(number_format($actual, 2, '.', ''), '0'), '.') . ' ' . $fila['unidad_medida'] . '.');
        }
        $nuevo = round($actual - $cantidad, 2);
        $nuevoVencimiento = $nuevo > 0 ? $fila['fecha_vencimiento'] : null; // sin existencia ya no hay vencimiento
    } else {
        $nuevo = round($actual + $cantidad, 2);
        $nuevoVencimiento = $fila['fecha_vencimiento'];
        // Se conserva el vencimiento MÁS PRÓXIMO (igual que la lógica anterior del módulo)
        if ($vencimiento !== null && ($actual <= 0 || $nuevoVencimiento === null || $vencimiento < $nuevoVencimiento)) {
            $nuevoVencimiento = $vencimiento;
        }
    }

    $pdo->prepare('UPDATE inventario SET cantidad_actual = ?, fecha_vencimiento = ? WHERE id_centro = ? AND id_producto = ?')
        ->execute([$nuevo, $nuevoVencimiento, $idCentro, $idProducto]);

    $pdo->prepare(
        'INSERT INTO movimientos_inventario (id_centro, id_producto, id_usuario, tipo, origen, id_referencia, cantidad, observacion)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$idCentro, $idProducto, $idUsuario, $tipo, $origen, $idReferencia, $cantidad, $observacion]);
}

// Valida que una fecha de vencimiento (opcional) sea correcta y no esté vencida
function validarVencimiento(?string $fecha): ?string
{
    if ($fecha === null || $fecha === '') {
        return null;
    }
    if (!fechaValida($fecha)) {
        throw new ReglaNegocio('La fecha de vencimiento no es válida.');
    }
    if ($fecha < date('Y-m-d')) {
        throw new ReglaNegocio('La fecha de vencimiento no puede ser anterior a hoy.');
    }
    return $fecha;
}

// Movimiento manual (origen AJUSTE): lo que hace el formulario "Registrar movimiento"
function registrarMovimientoManual(int $idCentro, int $idUsuario, $idProducto, $tipo, $cantidad, $vencimiento): void
{
    $tipo = strtoupper((string) $tipo);
    if (!in_array($tipo, ['ENTRADA', 'SALIDA'], true) || !is_numeric($idProducto)) {
        throw new ReglaNegocio('Debe seleccionar el producto, el tipo de movimiento y la cantidad.');
    }
    $cantidad = validarCantidad($cantidad);
    $vencimiento = $tipo === 'ENTRADA' ? validarVencimiento($vencimiento) : null;

    $pdo = bd();
    $st = $pdo->prepare('SELECT COUNT(*) FROM productos WHERE id_producto = ? AND activo = 1');
    $st->execute([(int) $idProducto]);
    if ((int) $st->fetchColumn() === 0) {
        throw new ReglaNegocio('El producto seleccionado no existe.');
    }

    $pdo->beginTransaction();
    try {
        aplicarMovimiento($pdo, $idCentro, (int) $idProducto, $idUsuario, $tipo, 'AJUSTE', null, $cantidad,
            'Movimiento manual desde Inventario', $vencimiento);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
