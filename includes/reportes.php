<?php
/*
 * Lógica del módulo de reportes.
 * Cada reporte se arma como una lista de SECCIONES (título, columnas, filas
 * y resumen). Con esa misma estructura se genera:
 *   - la vista en pantalla con tablas DataTables  -> reportes.php
 *   - el archivo de texto plano (.txt)             -> generar_reporte.php
 *
 * Los datos salen de MySQL y SIEMPRE del centro con el que se está trabajando
 * (idCentroActivo()): un encargado o director solo ve su centro; el supervisor
 * ve el centro que elija en el selector.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/modelos/inventario.php';
require_once __DIR__ . '/modelos/raciones.php';

const ANCHO_REPORTE = 90;

const TIPOS_REPORTE = [
    'consumo'       => 'Reporte de consumo',
    'existencias'   => 'Reporte de existencias',
    'compras'       => 'Reporte de compras',
    'desperdicio'   => 'Reporte de desperdicio',
    'beneficiarios' => 'Reporte de beneficiarios',
];

/* ---------------------------------------------------------------------
   Estructura de una sección
   --------------------------------------------------------------------- */

/*
 * $columnas = [['Título', ancho_en_txt, 'izq' | 'der'], ...]
 * $filas    = [[celda, celda, ...], ...]   (celda = texto o celdaNum())
 * $resumen  = ['Etiqueta' => 'valor', ...]
 */
function seccion(string $titulo, array $columnas, array $filas, array $resumen = [], ?string $nota = null): array
{
    return compact('titulo', 'columnas', 'filas', 'resumen', 'nota');
}

// Celda numérica: se muestra con formato, pero DataTables la ordena por su valor real
function celdaNum(string $texto, float $valor): array
{
    return ['texto' => $texto, 'orden' => $valor];
}

function celdaFecha(?string $fechaIso): array
{
    if ($fechaIso === null || $fechaIso === '') {
        return celdaNum('—', 0);
    }
    return celdaNum(fechaCorta($fechaIso), strtotime($fechaIso));
}

function textoCelda($celda): string
{
    return is_array($celda) ? $celda['texto'] : (string) $celda;
}

// Porcentaje seguro: si el total es 0 devuelve 0 en lugar de dividir entre cero
function porcentaje(float $parte, float $total): float
{
    return $total > 0 ? $parte / $total * 100 : 0.0;
}

/* ---------------------------------------------------------------------
   Reportes
   --------------------------------------------------------------------- */

function reporteConsumo(string $desde, string $hasta): array
{
    $pdo = bd();
    $centro = idCentroActivo();

    // Raciones servidas en el periodo, con los platillos de cada menú
    $st = $pdo->prepare(
        "SELECT m.fecha, m.tiempo_comida, r.cantidad_raciones,
                GROUP_CONCAT(pl.nombre ORDER BY pl.nombre SEPARATOR ', ') AS platillos
         FROM raciones_servidas r
         JOIN menus m ON m.id_menu = r.id_menu
         LEFT JOIN menu_platillos mp ON mp.id_menu = m.id_menu
         LEFT JOIN platillos pl ON pl.id_platillo = mp.id_platillo
         WHERE m.id_centro = ? AND m.fecha BETWEEN ? AND ?
         GROUP BY r.id_racion, m.fecha, m.tiempo_comida, r.cantidad_raciones
         ORDER BY m.fecha, m.tiempo_comida"
    );
    $st->execute([$centro, $desde, $hasta]);

    $filas = [];
    $total = 0;
    $dias = [];
    foreach ($st->fetchAll() as $r) {
        $raciones = (int) $r['cantidad_raciones'];
        $filas[] = [celdaFecha($r['fecha']), TIEMPOS_COMIDA[$r['tiempo_comida']] ?? $r['tiempo_comida'],
                    $r['platillos'] ?? '—', celdaNum(numero($raciones, 0), $raciones)];
        $total += $raciones;
        $dias[$r['fecha']] = true;
    }

    // Productos usados: salidas de inventario por raciones (vista v_consumo_diario)
    $st = $pdo->prepare(
        'SELECT producto, unidad_medida, SUM(cantidad_consumida) AS cantidad
         FROM v_consumo_diario
         WHERE id_centro = ? AND fecha BETWEEN ? AND ?
         GROUP BY id_producto, producto, unidad_medida
         ORDER BY producto'
    );
    $st->execute([$centro, $desde, $hasta]);

    $filasProductos = [];
    foreach ($st->fetchAll() as $p) {
        $cantidad = (float) $p['cantidad'];
        $filasProductos[] = [$p['producto'], $p['unidad_medida'], celdaNum(numero($cantidad), $cantidad)];
    }

    return [
        seccion('Raciones servidas',
            [['Fecha', 10, 'izq'], ['Tiempo', 10, 'izq'], ['Platillos', 52, 'izq'], ['Raciones', 10, 'der']],
            $filas,
            [
                'Total de raciones servidas'  => numero($total, 0),
                'Días con servicio'           => (string) count($dias),
                'Promedio diario de raciones' => count($dias) ? numero($total / count($dias), 1) : '0',
            ]
        ),
        seccion('Consumo de productos',
            [['Producto', 30, 'izq'], ['Unidad', 10, 'izq'], ['Cantidad consumida', 20, 'der']],
            $filasProductos,
            [],
            'Cantidad descontada del inventario al registrar las raciones (receta de cada platillo x raciones servidas).'
        ),
    ];
}

function reporteExistencias(): array
{
    $hoy = date('Y-m-d');

    $filas = [];
    $alertas = 0;
    foreach (obtenerExistencias(idCentroActivo()) as $item) {
        $estado = $item['alertas'];
        $alertas += $estado ? 1 : 0;

        $filas[] = [$item['nombre'],
                    celdaNum(numero($item['cantidad_actual']) . ' ' . $item['unidad_medida'], $item['cantidad_actual']),
                    celdaNum(numero($item['stock_minimo']) . ' ' . $item['unidad_medida'], $item['stock_minimo']),
                    celdaFecha($item['fecha_vencimiento']),
                    $estado ? '** ' . implode(' / ', $estado) : 'Normal'];
    }

    return [seccion('Existencias al ' . fechaCorta($hoy),
        [['Producto', 14, 'izq'], ['Cantidad actual', 16, 'der'], ['Stock mínimo', 14, 'der'],
         ['Vencimiento', 12, 'izq'], ['Estado', 29, 'izq']],
        $filas,
        ['Productos con alerta' => (string) $alertas, 'Productos del catálogo' => (string) count($filas)],
        'Se marca "Por vencer" cuando faltan ' . DIAS_ALERTA_VENCIMIENTO . ' días o menos.'
    )];
}

function reporteCompras(string $desde, string $hasta): array
{
    $pdo = bd();
    $centro = idCentroActivo();

    // Total de cada compra aprobada (vista v_compras_totales)
    $st = $pdo->prepare(
        "SELECT t.id_compra, t.fecha, t.proveedor, t.total,
                (SELECT COUNT(*) FROM detalle_compras d WHERE d.id_compra = t.id_compra) AS productos
         FROM v_compras_totales t
         WHERE t.id_centro = ? AND t.estado = 'APROBADA' AND t.fecha BETWEEN ? AND ?
         ORDER BY t.fecha, t.id_compra"
    );
    $st->execute([$centro, $desde, $hasta]);

    $filas = [];
    $totalGeneral = 0;
    $porProveedor = [];
    foreach ($st->fetchAll() as $c) {
        $total = (float) $c['total'];
        $totalGeneral += $total;
        $porProveedor[$c['proveedor']] = ($porProveedor[$c['proveedor']] ?? 0) + $total;
        $filas[] = [celdaNum('#' . $c['id_compra'], (int) $c['id_compra']), celdaFecha($c['fecha']), $c['proveedor'],
                    celdaNum((string) $c['productos'], (int) $c['productos']), celdaNum(colones($total), $total)];
    }

    $filasProveedor = [];
    foreach ($porProveedor as $nombre => $monto) {
        $pct = porcentaje($monto, $totalGeneral);
        $filasProveedor[] = [$nombre, celdaNum(colones($monto), $monto), celdaNum(numero($pct, 1) . ' %', $pct)];
    }

    // Detalle producto por producto
    $st = $pdo->prepare(
        "SELECT co.id_compra, p.nombre, p.unidad_medida, dc.cantidad, dc.precio_unitario
         FROM compras co
         JOIN detalle_compras dc ON dc.id_compra = co.id_compra
         JOIN productos p ON p.id_producto = dc.id_producto
         WHERE co.id_centro = ? AND co.estado = 'APROBADA' AND co.fecha BETWEEN ? AND ?
         ORDER BY co.fecha, co.id_compra, p.nombre"
    );
    $st->execute([$centro, $desde, $hasta]);

    $detalle = [];
    foreach ($st->fetchAll() as $d) {
        $cantidad = (float) $d['cantidad'];
        $precio   = (float) $d['precio_unitario'];
        $detalle[] = [celdaNum('#' . $d['id_compra'], (int) $d['id_compra']), $d['nombre'],
                      celdaNum(numero($cantidad) . ' ' . $d['unidad_medida'], $cantidad),
                      celdaNum(colones($precio), $precio), celdaNum(colones($cantidad * $precio), $cantidad * $precio)];
    }

    return [
        seccion('Compras registradas',
            [['Compra', 7, 'izq'], ['Fecha', 10, 'izq'], ['Proveedor', 42, 'izq'], ['Productos', 10, 'der'], ['Total', 15, 'der']],
            $filas,
            ['Cantidad de compras' => (string) count($filas), 'Total gastado' => colones($totalGeneral)],
            'Solo se incluyen las compras en estado Aprobada.'
        ),
        seccion('Gasto por proveedor',
            [['Proveedor', 42, 'izq'], ['Total', 15, 'der'], ['Porcentaje', 12, 'der']],
            $filasProveedor
        ),
        seccion('Detalle de productos comprados',
            [['Compra', 7, 'izq'], ['Producto', 24, 'izq'], ['Cantidad', 16, 'der'], ['Precio unit.', 14, 'der'], ['Subtotal', 15, 'der']],
            $detalle
        ),
    ];
}

function reporteDesperdicio(string $desde, string $hasta): array
{
    // Costo estimado = cantidad x precio promedio de las compras aprobadas (misma regla de la vista v_desperdicio)
    $st = bd()->prepare(
        "SELECT d.fecha, p.nombre, p.unidad_medida, d.cantidad, d.motivo, d.detalle,
                ROUND(d.cantidad * COALESCE(pp.precio_promedio, 0), 2) AS costo
         FROM desperdicios d
         JOIN productos p ON p.id_producto = d.id_producto
         LEFT JOIN (
             SELECT dc.id_producto, AVG(dc.precio_unitario) AS precio_promedio
             FROM detalle_compras dc
             JOIN compras co ON co.id_compra = dc.id_compra AND co.estado = 'APROBADA'
             GROUP BY dc.id_producto
         ) pp ON pp.id_producto = d.id_producto
         WHERE d.id_centro = ? AND d.fecha BETWEEN ? AND ?
         ORDER BY d.fecha, d.id_desperdicio"
    );
    $st->execute([idCentroActivo(), $desde, $hasta]);

    $filas = [];
    $porMotivo = [];
    $costoTotal = 0;
    foreach ($st->fetchAll() as $d) {
        $cantidad = (float) $d['cantidad'];
        $costo    = (float) $d['costo'];
        $motivo   = MOTIVOS_DESPERDICIO[$d['motivo']] ?? $d['motivo'];
        $costoTotal += $costo;
        $porMotivo[$motivo] = ($porMotivo[$motivo] ?? 0) + $costo;
        $filas[] = [celdaFecha($d['fecha']), $d['nombre'], celdaNum(numero($cantidad) . ' ' . $d['unidad_medida'], $cantidad),
                    $motivo, celdaNum(colones($costo), $costo), $d['detalle'] ?? ''];
    }

    $resumen = [];
    foreach ($porMotivo as $motivo => $costo) {
        $pct = porcentaje($costo, $costoTotal);
        $resumen[] = [$motivo, celdaNum(colones($costo), $costo), celdaNum(numero($pct, 1) . ' %', $pct)];
    }

    return [
        seccion('Alimentos desperdiciados',
            [['Fecha', 10, 'izq'], ['Producto', 12, 'izq'], ['Cantidad', 10, 'der'], ['Motivo', 11, 'izq'],
             ['Costo est.', 11, 'der'], ['Detalle', 31, 'izq']],
            $filas,
            ['Costo total estimado' => colones($costoTotal)],
            'El costo se estima con el precio promedio de las compras aprobadas de cada producto.'
        ),
        seccion('Costo por motivo',
            [['Motivo', 15, 'izq'], ['Costo', 15, 'der'], ['Porcentaje', 12, 'der']],
            $resumen
        ),
    ];
}

function reporteBeneficiarios(): array
{
    $st = bd()->prepare(
        'SELECT identificacion, nombre, nivel, participa_vacaciones, activo
         FROM beneficiarios WHERE id_centro = ? ORDER BY nombre'
    );
    $st->execute([idCentroActivo()]);
    $lista = $st->fetchAll();

    $filas = [];
    $activos = 0;
    $vacaciones = 0;
    foreach ($lista as $b) {
        $activos += $b['activo'] ? 1 : 0;
        $vacaciones += ($b['activo'] && $b['participa_vacaciones']) ? 1 : 0;
        $filas[] = [$b['identificacion'], $b['nombre'], $b['nivel'], $b['participa_vacaciones'] ? 'Sí' : 'No',
                    $b['activo'] ? 'Activo' : 'Dado de baja'];
    }

    return [seccion('Beneficiarios registrados',
        [['Identificación', 14, 'izq'], ['Nombre', 30, 'izq'], ['Nivel', 10, 'izq'], ['Vacaciones', 10, 'izq'], ['Estado', 12, 'izq']],
        $filas,
        [
            'Beneficiarios activos'      => (string) $activos,
            'Asisten durante vacaciones' => (string) $vacaciones,
            'Dados de baja'              => (string) (count($lista) - $activos),
        ]
    )];
}

/* ---------------------------------------------------------------------
   Punto de entrada
   --------------------------------------------------------------------- */

/*
 * Devuelve ['titulo', 'periodo', 'secciones', 'archivo'].
 * Lanza InvalidArgumentException si los filtros no son válidos.
 */
function generarReporte(string $tipo, string $desde, string $hasta): array
{
    if (!isset(TIPOS_REPORTE[$tipo])) {
        throw new InvalidArgumentException('Tipo de reporte no válido.');
    }
    $usaPeriodo = in_array($tipo, ['consumo', 'compras', 'desperdicio'], true);
    if ($usaPeriodo) {
        if (!fechaValida($desde) || !fechaValida($hasta)) {
            throw new InvalidArgumentException('Las fechas deben tener el formato AAAA-MM-DD.');
        }
        if ($desde > $hasta) {
            throw new InvalidArgumentException('La fecha "Desde" no puede ser mayor que la fecha "Hasta".');
        }
    }

    $periodo = $usaPeriodo ? 'Del ' . fechaCorta($desde) . ' al ' . fechaCorta($hasta) : null;

    switch ($tipo) {
        case 'consumo':
            $secciones = reporteConsumo($desde, $hasta);
            break;
        case 'existencias':
            $periodo = 'Existencias actuales al ' . date('d/m/Y');
            $secciones = reporteExistencias();
            break;
        case 'compras':
            $secciones = reporteCompras($desde, $hasta);
            break;
        case 'desperdicio':
            $secciones = reporteDesperdicio($desde, $hasta);
            break;
        default:
            $periodo = null;
            $secciones = reporteBeneficiarios();
    }

    return [
        'titulo'    => TIPOS_REPORTE[$tipo],
        'periodo'   => $periodo,
        'secciones' => $secciones,
        // El número de centro va en el nombre para que cada centro solo vea sus archivos
        'archivo'   => 'reporte_' . $tipo . '_c' . idCentroActivo() . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.txt',
    ];
}

/* ---------------------------------------------------------------------
   Conversión a texto plano (.txt)
   --------------------------------------------------------------------- */

function lineaTxt(string $caracter = '-'): string
{
    return str_repeat($caracter, ANCHO_REPORTE);
}

function centrarTxt(string $texto): string
{
    return str_repeat(' ', max(intdiv(ANCHO_REPORTE - mb_strlen($texto), 2), 0)) . $texto;
}

function tablaTxt(array $columnas, array $filas): array
{
    $unir = function (array $valores) use ($columnas): string {
        $partes = [];
        foreach ($columnas as $i => [, $ancho, $alinear]) {
            $partes[] = rellenar(textoCelda($valores[$i]), $ancho, $alinear === 'der');
        }
        return rtrim(implode(' ', $partes));
    };

    $anchoTotal = array_sum(array_column($columnas, 1)) + count($columnas) - 1;
    $lineas = [$unir(array_column($columnas, 0)), str_repeat('-', $anchoTotal)];
    if (empty($filas)) {
        $lineas[] = '(Sin registros para el periodo seleccionado)';
    }
    foreach ($filas as $fila) {
        $lineas[] = $unir($fila);
    }
    return $lineas;
}

function reporteATexto(array $reporte, string $usuario): string
{
    $centro = centroActivo();
    $lineas = [
        lineaTxt('='),
        centrarTxt('PROGRAMA DE COMEDORES ESTUDIANTILES - PANEA'),
        centrarTxt(mb_strtoupper($reporte['titulo'])),
        lineaTxt('='),
        'Centro educativo  : ' . $centro['nombre'] . ' (código ' . $centro['codigo'] . ')',
        'Dirección regional: ' . $centro['regional'],
    ];
    if ($reporte['periodo'] !== null) {
        $lineas[] = 'Periodo           : ' . $reporte['periodo'];
    }
    $lineas[] = 'Generado por      : ' . $usuario;
    $lineas[] = 'Fecha de emisión  : ' . date('d/m/Y H:i');
    $lineas[] = lineaTxt('=');

    foreach ($reporte['secciones'] as $s) {
        $lineas[] = '';
        $lineas[] = mb_strtoupper($s['titulo']);
        $lineas[] = lineaTxt('-');
        $lineas = array_merge($lineas, tablaTxt($s['columnas'], $s['filas']));

        if ($s['resumen']) {
            $lineas[] = '';
            $anchoEtiqueta = max(array_map('mb_strlen', array_keys($s['resumen'])));
            foreach ($s['resumen'] as $etiqueta => $valor) {
                $lineas[] = rellenar($etiqueta, $anchoEtiqueta) . ' : ' . $valor;
            }
        }
        if ($s['nota']) {
            $lineas[] = 'Nota: ' . $s['nota'];
        }
    }

    $lineas[] = '';
    $lineas[] = lineaTxt('=');
    $lineas[] = centrarTxt('Fin del reporte');
    $lineas[] = lineaTxt('=');

    return implode(PHP_EOL, $lineas) . PHP_EOL;
}
