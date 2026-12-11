<?php
/* Módulo de Menús (tablas menus y menu_platillos de MySQL) */
require_once __DIR__ . '/includes/auth.php';

/* Configuración del módulo */
$titulo = 'Menús';
$paginaActiva = 'menus';
$usarTablas = true;

$usuario     = requiereSesion();
$puedeEditar = esEncargado();   // Director y Supervisor solo consultan
$idCentro    = idCentroActivo();
$pdo         = bd();

/* Tiempos de comida que acepta la base de datos */
$tiemposComida = [
    'DESAYUNO' => 'Desayuno',
    'ALMUERZO' => 'Almuerzo',
    'MERIENDA' => 'Merienda',
];

/* Platillos del catálogo (tabla platillos): id => nombre */
$platillos = [];
foreach ($pdo->query('SELECT id_platillo, nombre FROM platillos WHERE activo = 1 ORDER BY nombre') as $fila) {
    $platillos[(int) $fila['id_platillo']] = $fila['nombre'];
}

/* ¿El menú ya tiene raciones servidas? Entonces no se puede cambiar ni eliminar */
function menuTieneRaciones(PDO $pdo, int $idMenu): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM raciones_servidas WHERE id_menu = ?');
    $st->execute([$idMenu]);
    return (int) $st->fetchColumn() > 0;
}

/* ¿Ya existe un menú de este centro con la misma fecha y tiempo de comida? */
function menuRepetido(PDO $pdo, int $idCentro, string $fecha, string $tiempo, int $excluirId = 0): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM menus WHERE id_centro = ? AND fecha = ? AND tiempo_comida = ? AND id_menu <> ?'
    );
    $st->execute([$idCentro, $fecha, $tiempo, $excluirId]);
    return (int) $st->fetchColumn() > 0;
}

$mensaje = '';

/* Procesar formularios (solo el Encargado y con token CSRF válido) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $accion = $_POST['accion'] ?? '';

    if (!$puedeEditar) {
        $mensaje = 'Su rol solo permite consultar los menús.';
        $accion = '';
    } elseif (!csrfValido($_POST['csrf'] ?? null)) {
        $mensaje = 'La página expiró. Intente de nuevo.';
        $accion = '';
    }

    /* Registrar o actualizar menú */
    if ($accion === 'guardar') {

        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $fecha = trim($_POST['fecha'] ?? '');
        $tiempo = $_POST['tiempo_comida'] ?? '';
        $seleccionados = $_POST['platillos'] ?? [];

        if (!is_array($seleccionados)) {
            $seleccionados = [];
        }

        // Validar los platillos seleccionados.
        $seleccionados = array_values(array_unique(array_map('intval', array_filter(
            $seleccionados,
            function ($valor) use ($platillos) {
                $idPlatillo = filter_var($valor, FILTER_VALIDATE_INT);

                return $idPlatillo !== false &&
                    isset($platillos[$idPlatillo]);
            }
        ))));

        $esEdicion = isset($_POST['id']);
        $menuActual = null;

        if ($esEdicion && $id !== false) {
            $st = $pdo->prepare('SELECT id_menu FROM menus WHERE id_menu = ? AND id_centro = ?');
            $st->execute([$id, $idCentro]);
            $menuActual = $st->fetch();
        }

        if (!fechaValida($fecha) || !isset($tiemposComida[$tiempo])) {
            $mensaje = 'Debe ingresar una fecha válida y el tiempo de comida.';
        } elseif (count($seleccionados) === 0) {
            $mensaje = 'Debe seleccionar al menos un platillo.';
        } elseif ($esEdicion && !$menuActual) {
            $mensaje = 'No se encontró el menú que desea editar.';
        } elseif ($esEdicion && menuTieneRaciones($pdo, (int) $id)) {
            $mensaje = 'Este menú ya tiene raciones registradas y no se puede modificar.';
        } elseif (menuRepetido($pdo, $idCentro, $fecha, $tiempo, $esEdicion ? (int) $id : 0)) {
            $mensaje = 'Ya existe un menú de ' . mb_strtolower($tiemposComida[$tiempo]) . ' para esa fecha.';
        } else {

            // Menú y platillos se guardan juntos: si algo falla no queda nada a medias
            $guardado = false;
            $pdo->beginTransaction();
            try {
                if ($esEdicion) {
                    $idMenu = (int) $id;
                    $pdo->prepare('UPDATE menus SET fecha = ?, tiempo_comida = ? WHERE id_menu = ? AND id_centro = ?')
                        ->execute([$fecha, $tiempo, $idMenu, $idCentro]);
                    $pdo->prepare('DELETE FROM menu_platillos WHERE id_menu = ?')->execute([$idMenu]);
                } else {
                    $pdo->prepare('INSERT INTO menus (id_centro, fecha, tiempo_comida, id_usuario) VALUES (?, ?, ?, ?)')
                        ->execute([$idCentro, $fecha, $tiempo, $usuario['id']]);
                    $idMenu = (int) $pdo->lastInsertId();
                }

                $stPlatillo = $pdo->prepare('INSERT INTO menu_platillos (id_menu, id_platillo) VALUES (?, ?)');
                foreach ($seleccionados as $idPlatillo) {
                    $stPlatillo->execute([$idMenu, $idPlatillo]);
                }

                $pdo->commit();
                $guardado = true;
            } catch (Throwable $ex) {
                $pdo->rollBack();
                error_log('[Comedor] Guardar menú: ' . $ex->getMessage());
                $mensaje = 'No se pudo guardar el menú. Intente de nuevo.';
            }

            if ($guardado) {
                $_SESSION['mensaje_menus'] = $esEdicion
                    ? 'Menú actualizado correctamente.'
                    : 'Menú registrado correctamente.';

                header('Location: menus.php');
                exit;
            }
        }
    }

    /* Eliminar menú */
    if ($accion === 'eliminar') {

        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $st = $pdo->prepare('SELECT id_menu FROM menus WHERE id_menu = ? AND id_centro = ?');
        $st->execute([(int) $id, $idCentro]);

        if ($id === false || !$st->fetch()) {
            $mensaje = 'No se encontró el menú seleccionado.';
        } elseif (menuTieneRaciones($pdo, $id)) {
            $mensaje = 'Este menú ya tiene raciones registradas y no se puede eliminar.';
        } else {
            // menu_platillos se borra solo (ON DELETE CASCADE)
            $pdo->prepare('DELETE FROM menus WHERE id_menu = ? AND id_centro = ?')->execute([$id, $idCentro]);

            $_SESSION['mensaje_menus'] =
                'Menú eliminado correctamente.';

            header('Location: menus.php');
            exit;
        }
    }
}

/* Recuperar mensaje */
$mensajeExito = false;
if (isset($_SESSION['mensaje_menus'])) {
    $mensaje = $_SESSION['mensaje_menus'];
    $mensajeExito = true;
    unset($_SESSION['mensaje_menus']);
}

/* Preparar edición (solo si puede editar) */
$idEditar = filter_var(
    $_GET['editar'] ?? null,
    FILTER_VALIDATE_INT
);

$editando = false;
$datosEditar = [
    'fecha' => date('Y-m-d'),
    'tiempo_comida' => 'ALMUERZO',
    'platillos' => []
];

if ($puedeEditar && $idEditar !== false && $idEditar !== null) {
    $st = $pdo->prepare('SELECT fecha, tiempo_comida FROM menus WHERE id_menu = ? AND id_centro = ?');
    $st->execute([$idEditar, $idCentro]);
    $fila = $st->fetch();

    if ($fila && !menuTieneRaciones($pdo, $idEditar)) {
        $st = $pdo->prepare('SELECT id_platillo FROM menu_platillos WHERE id_menu = ?');
        $st->execute([$idEditar]);

        $editando = true;
        $datosEditar = [
            'fecha' => $fila['fecha'],
            'tiempo_comida' => $fila['tiempo_comida'],
            'platillos' => array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))
        ];
    } elseif ($fila) {
        $mensaje = 'Este menú ya tiene raciones registradas y no se puede modificar.';
    }
}

/* Menús del centro, con sus platillos */
$st = $pdo->prepare(
    "SELECT m.id_menu, m.fecha, m.tiempo_comida,
            GROUP_CONCAT(pl.nombre ORDER BY pl.nombre SEPARATOR ', ') AS platillos,
            EXISTS (SELECT 1 FROM raciones_servidas r WHERE r.id_menu = m.id_menu) AS con_raciones
     FROM menus m
     LEFT JOIN menu_platillos mp ON mp.id_menu = m.id_menu
     LEFT JOIN platillos pl ON pl.id_platillo = mp.id_platillo
     WHERE m.id_centro = ?
     GROUP BY m.id_menu, m.fecha, m.tiempo_comida
     ORDER BY m.fecha DESC, m.tiempo_comida"
);
$st->execute([$idCentro]);
$menus = $st->fetchAll();

require __DIR__ . '/includes/encabezado.php';
?>

<?php if ($mensaje !== '' && !$puedeEditar): ?>
    <div class="tarjeta tarjeta-ancha"><p class="mensaje<?= $mensajeExito ? ' exito' : '' ?>"><?= e($mensaje) ?></p></div>
<?php endif; ?>

<?php if ($puedeEditar): ?>
<!-- FORMULARIO DE MENÚS -->
<div class="tarjeta tarjeta-ancha">

    <h2><?= $editando ? 'Editar menú' : 'Registrar menú' ?></h2>

    <?php if ($mensaje !== ''): ?>
        <p class="mensaje<?= $mensajeExito ? ' exito' : '' ?>"><?= e($mensaje) ?></p>
    <?php endif; ?>

    <form method="POST">

        <?= campoCsrf() ?>
        <input type="hidden" name="accion" value="guardar">

        <?php if ($editando): ?>
            <input
                type="hidden"
                name="id"
                value="<?= (int) $idEditar ?>"
            >
        <?php endif; ?>

        <label for="fecha">Fecha del menú</label>
        <br>
        <input
            type="date"
            id="fecha"
            name="fecha"
            value="<?= e($datosEditar['fecha']) ?>"
            required
        >
        <br>

        <label for="tiempo_comida">Tiempo de comida</label>
        <br>
        <select id="tiempo_comida" name="tiempo_comida" required>
            <?php foreach ($tiemposComida as $clave => $texto): ?>
                <option
                    value="<?= e($clave) ?>"
                    <?= $datosEditar['tiempo_comida'] === $clave ? 'selected' : '' ?>
                >
                    <?= e($texto) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <br>

        <h2>Seleccionar platillos</h2>

        <div class="platillos-grid">
            <?php foreach ($platillos as $idPlatillo => $nombrePlatillo): ?>
                <label class="platillo-item">
                    <input
                        type="checkbox"
                        name="platillos[]"
                        value="<?= (int) $idPlatillo ?>"
                        <?= in_array($idPlatillo, $datosEditar['platillos'], true) ? 'checked' : '' ?>
                    >
                    <?= e($nombrePlatillo) ?>
                </label>
            <?php endforeach; ?>
        </div>

        <button type="submit">
            <?= $editando ? 'Guardar cambios' : 'Registrar menú' ?>
        </button>

        <?php if ($editando): ?>
            <a href="menus.php">Cancelar edición</a>
        <?php endif; ?>

    </form>

</div>
<?php endif; ?>

<!-- LISTADO DE MENÚS -->
<div class="tarjeta tarjeta-ancha">

    <h2>Menús registrados</h2>

    <table class="tabla--datos" data-orden-columna="0" data-orden="desc">

        <thead>
            <tr>
                <th>Fecha</th>
                <th>Tiempo de comida</th>
                <th>Platillos</th>
                <th>Raciones</th>
                <?php if ($puedeEditar): ?><th class="sin-orden">Acciones</th><?php endif; ?>
            </tr>
        </thead>

        <tbody>

            <?php foreach ($menus as $menu): ?>

                <tr>

                    <!-- data-order: fecha real para que DataTables ordene bien -->
                    <td data-order="<?= e($menu['fecha']) ?>"><?= e(fechaCorta($menu['fecha'])) ?></td>

                    <td><?= e($tiemposComida[$menu['tiempo_comida']] ?? $menu['tiempo_comida']) ?></td>

                    <td><?= e($menu['platillos'] ?? '—') ?></td>

                    <td><?= $menu['con_raciones'] ? 'Registradas' : 'Pendientes' ?></td>

                    <?php if ($puedeEditar): ?>
                    <td>
                        <?php if ($menu['con_raciones']): ?>
                            —
                        <?php else: ?>
                            <a href="menus.php?editar=<?= (int) $menu['id_menu'] ?>">
                                Editar
                            </a>

                            <form method="POST" class="inline"
                                  onsubmit="return confirm('¿Está seguro de eliminar este menú?');">

                                <?= campoCsrf() ?>
                                <input
                                    type="hidden"
                                    name="accion"
                                    value="eliminar"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int) $menu['id_menu'] ?>"
                                >

                                <button type="submit">
                                    Eliminar
                                </button>

                            </form>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>

                </tr>

            <?php endforeach; ?>

            <?php if (count($menus) === 0): ?>
                <tr>
                    <td colspan="<?= $puedeEditar ? 5 : 4 ?>">
                        Todavía no hay menús registrados.
                    </td>
                </tr>
            <?php endif; ?>

        </tbody>

    </table>

</div>

<?php require __DIR__ . '/includes/pie.php'; ?>
