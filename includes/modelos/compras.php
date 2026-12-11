<?php
/*
 * MODELO DE PROVEEDORES Y COMPRAS
 *
 * Flujo simplificado (acordado para esta entrega): la compra se registra
 * directamente como APROBADA y suma al inventario de inmediato. El flujo con
 * aprobación del director (estado PENDIENTE) queda para una etapa posterior;
 * el schema ya lo soporta.
 */
require_once __DIR__ . '/inventario.php';

function listarProveedores(): array
{
    return bd()->query('SELECT id_proveedor, nombre, telefono FROM proveedores WHERE activo = 1 ORDER BY nombre')->fetchAll();
}

function registrarProveedor(string $nombre, string $telefono): void
{
    $nombre   = trim(preg_replace('/\s+/', ' ', $nombre));
    $telefono = trim($telefono);

    if ($nombre === '' || $telefono === '') {
        throw new ReglaNegocio('Debe llenar el nombre y el teléfono del proveedor.');
    }
    if (mb_strlen($nombre) > 100) {
        throw new ReglaNegocio('El nombre del proveedor no puede pasar de 100 caracteres.');
    }
    if (!preg_match('/^[0-9]{8}$/', $telefono)) {
        throw new ReglaNegocio('El teléfono debe tener exactamente 8 dígitos.');
    }

    $pdo = bd();
    $st = $pdo->prepare('SELECT COUNT(*) FROM proveedores WHERE nombre = ?'); // el collation ignora mayúsculas/tildes
    $st->execute([$nombre]);
    if ((int) $st->fetchColumn() > 0) {
        throw new ReglaNegocio('Ya existe un proveedor con ese nombre.');
    }

    $pdo->prepare('INSERT INTO proveedores (nombre, telefono) VALUES (?, ?)')->execute([$nombre, $telefono]);
}

function listarComprasDelCentro(int $idCentro, int $limite = 50): array
{
    $st = bd()->prepare(
        'SELECT co.id_compra, co.fecha, co.numero_factura, co.estado, pr.nombre AS proveedor,
                COUNT(dc.id_detalle) AS productos,
                CAST(COALESCE(SUM(dc.cantidad * dc.precio_unitario), 0) AS DECIMAL(12,2)) AS total
         FROM compras co
         JOIN proveedores pr ON pr.id_proveedor = co.id_proveedor
         LEFT JOIN detalle_compras dc ON dc.id_compra = co.id_compra
         WHERE co.id_centro = ?
         GROUP BY co.id_compra, co.fecha, co.numero_factura, co.estado, pr.nombre
         ORDER BY co.fecha DESC, co.id_compra DESC
         LIMIT ' . (int) $limite
    );
    $st->execute([$idCentro]);

    $estados = ['APROBADA' => 'Aprobada', 'PENDIENTE' => 'Pendiente', 'RECHAZADA' => 'Rechazada'];
    $lista = [];
    foreach ($st->fetchAll() as $f) {
        $lista[] = [
            'id_compra' => (int) $f['id_compra'],
            'fecha'     => fechaCorta($f['fecha']),
            'proveedor' => $f['proveedor'],
            'factura'   => $f['numero_factura'],
            'productos' => (int) $f['productos'],
            'total'     => (float) $f['total'],
            'estado'    => $estados[$f['estado']] ?? $f['estado'],
        ];
    }
    return $lista;
}

/*
 * Registra la compra completa: encabezado + detalle + entradas de inventario.
 * $datos = ['id_proveedor', 'fecha', 'numero_factura', 'detalle' => [['id_producto','cantidad','precio_unitario','vencimiento'], ...]]
 */
function registrarCompra(int $idCentro, int $idUsuario, array $datos): int
{
    $pdo = bd();

    // ---- Validaciones (el navegador valida también, pero aquí es lo que cuenta) ----
    $idProveedor = $datos['id_proveedor'] ?? '';
    $fecha       = (string) ($datos['fecha'] ?? '');
    $factura     = trim((string) ($datos['numero_factura'] ?? ''));
    $detalle     = $datos['detalle'] ?? [];

    if (!is_numeric($idProveedor) || $fecha === '') {
        throw new ReglaNegocio('Debe seleccionar el proveedor y la fecha de la compra.');
    }
    if (!fechaValida($fecha)) {
        throw new ReglaNegocio('La fecha de la compra no es válida.');
    }
    if ($fecha > date('Y-m-d')) {
        throw new ReglaNegocio('La fecha de la compra no puede ser futura.');
    }
    if (mb_strlen($factura) > 50) {
        throw new ReglaNegocio('El número de factura no puede pasar de 50 caracteres.');
    }
    if (!is_array($detalle) || count($detalle) === 0) {
        throw new ReglaNegocio('Debe agregar al menos un producto a la compra.');
    }

    $st = $pdo->prepare('SELECT COUNT(*) FROM proveedores WHERE id_proveedor = ? AND activo = 1');
    $st->execute([(int) $idProveedor]);
    if ((int) $st->fetchColumn() === 0) {
        throw new ReglaNegocio('El proveedor seleccionado no existe.');
    }

    $lineas = [];
    $vistos = [];
    $stProd = $pdo->prepare('SELECT nombre FROM productos WHERE id_producto = ? AND activo = 1');
    foreach ($detalle as $linea) {
        $idProducto = $linea['id_producto'] ?? '';
        if (!is_numeric($idProducto)) {
            throw new ReglaNegocio('Hay un producto no válido en la compra.');
        }
        $idProducto = (int) $idProducto;

        $stProd->execute([$idProducto]);
        $nombre = $stProd->fetchColumn();
        if ($nombre === false) {
            throw new ReglaNegocio('Hay un producto que no existe en el catálogo.');
        }
        if (isset($vistos[$idProducto])) {
            // El schema solo permite una línea por producto en cada compra (UNIQUE id_compra + id_producto)
            throw new ReglaNegocio('El producto ' . $nombre . ' ya está en la compra. Quítelo para cambiar su cantidad.');
        }
        $vistos[$idProducto] = true;

        $cantidad = validarCantidad($linea['cantidad'] ?? null, 'La cantidad de ' . $nombre);
        $precio   = $linea['precio_unitario'] ?? null;
        if (!is_numeric($precio) || (float) $precio <= 0 || (float) $precio > CANTIDAD_MAXIMA) {
            throw new ReglaNegocio('El costo unitario de ' . $nombre . ' debe ser un número mayor que cero.');
        }

        $lineas[] = [
            'id_producto' => $idProducto,
            'cantidad'    => $cantidad,
            'precio'      => round((float) $precio, 2),
            'vencimiento' => validarVencimiento($linea['vencimiento'] ?? null),
        ];
    }

    // ---- Todo o nada: si algo falla no queda una compra a medias ----
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            "INSERT INTO compras (id_centro, id_proveedor, id_usuario, fecha, numero_factura, estado, observaciones)
             VALUES (?, ?, ?, ?, ?, 'APROBADA', 'Aprobada al registrar (flujo simplificado)')"
        )->execute([$idCentro, (int) $idProveedor, $idUsuario, $fecha, $factura !== '' ? $factura : null]);
        $idCompra = (int) $pdo->lastInsertId();

        $stDet = $pdo->prepare('INSERT INTO detalle_compras (id_compra, id_producto, cantidad, precio_unitario) VALUES (?, ?, ?, ?)');
        foreach ($lineas as $l) {
            $stDet->execute([$idCompra, $l['id_producto'], $l['cantidad'], $l['precio']]);
            aplicarMovimiento($pdo, $idCentro, $l['id_producto'], $idUsuario, 'ENTRADA', 'COMPRA', $idCompra,
                $l['cantidad'], 'Compra #' . $idCompra, $l['vencimiento']);
        }

        $pdo->commit();
        return $idCompra;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
