<?php
/* Módulo de Beneficiarios (guarda en la tabla beneficiarios de MySQL) */
require_once __DIR__ . '/includes/auth.php';

/* Configuración del módulo */
$titulo = 'Beneficiarios';
$paginaActiva = 'beneficiarios';
$usarTablas = true;

$usuario     = requiereSesion();
$puedeEditar = esEncargado();   // Director y Supervisor solo consultan
$idCentro    = idCentroActivo();
$pdo         = bd();

/* Niveles educativos permitidos */
$niveles = [];
for ($i = 1; $i <= 6; $i++) {
    $niveles[] = $i . '° grado';
}
for ($i = 7; $i <= 11; $i++) {
    $niveles[] = $i . '° año';
}

$mensaje = '';

/* Procesar las acciones (solo el Encargado y con token CSRF válido) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $accion = $_POST['accion'] ?? '';

    if (!$puedeEditar) {
        $mensaje = 'Su rol solo permite consultar los beneficiarios.';
        $accion = '';
    } elseif (!csrfValido($_POST['csrf'] ?? null)) {
        $mensaje = 'La página expiró. Intente de nuevo.';
        $accion = '';
    }

    /* Registrar beneficiario */
    if ($accion === 'registrar') {

        $nombre = trim($_POST['nombre'] ?? '');
        $identificacion = trim($_POST['identificacion'] ?? '');
        $nivel = trim($_POST['nivel'] ?? '');

        if ($nombre === '' || $identificacion === '' || $nivel === '') {
            $mensaje = 'Debe completar todos los campos.';
        } elseif (mb_strlen($nombre) > 100 || mb_strlen($identificacion) > 20) {
            $mensaje = 'El nombre o la identificación es demasiado largo.';
        } elseif (!in_array($nivel, $niveles, true)) {
            $mensaje = 'El nivel educativo no es válido.';
        } else {

            // La identificación es única en todo el sistema
            $st = $pdo->prepare('SELECT COUNT(*) FROM beneficiarios WHERE identificacion = ?');
            $st->execute([$identificacion]);

            if ((int) $st->fetchColumn() > 0) {
                $mensaje = 'La identificación ya está registrada.';
            } else {
                $pdo->prepare(
                    'INSERT INTO beneficiarios (id_centro, nombre, identificacion, nivel) VALUES (?, ?, ?, ?)'
                )->execute([$idCentro, $nombre, $identificacion, $nivel]);

                $_SESSION['mensaje_beneficiarios'] =
                    'Beneficiario registrado correctamente.';

                header('Location: beneficiarios.php');
                exit;
            }
        }
    }

    /* Editar beneficiario */
    if ($accion === 'editar') {

        $idEditar = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

        $nombre = trim($_POST['nombre'] ?? '');
        $identificacion = trim($_POST['identificacion'] ?? '');
        $nivel = trim($_POST['nivel'] ?? '');

        $st = $pdo->prepare('SELECT nivel FROM beneficiarios WHERE id_beneficiario = ? AND id_centro = ?');
        $st->execute([(int) $idEditar, $idCentro]);
        $nivelActual = $st->fetchColumn();

        if ($idEditar === false || $nivelActual === false) {
            $mensaje = 'Beneficiario no encontrado.';
        } elseif ($nombre === '' || $identificacion === '' || $nivel === '') {
            $mensaje = 'Debe completar todos los campos.';
        } elseif (mb_strlen($nombre) > 100 || mb_strlen($identificacion) > 20) {
            $mensaje = 'El nombre o la identificación es demasiado largo.';
        } elseif (!in_array($nivel, $niveles, true) && $nivel !== $nivelActual) {
            $mensaje = 'El nivel educativo no es válido.';
        } else {

            $st = $pdo->prepare('SELECT COUNT(*) FROM beneficiarios WHERE identificacion = ? AND id_beneficiario <> ?');
            $st->execute([$identificacion, $idEditar]);

            if ((int) $st->fetchColumn() > 0) {
                $mensaje = 'Esa identificación pertenece a otro estudiante.';
            } else {
                $pdo->prepare(
                    'UPDATE beneficiarios SET nombre = ?, identificacion = ?, nivel = ?
                     WHERE id_beneficiario = ? AND id_centro = ?'
                )->execute([$nombre, $identificacion, $nivel, $idEditar, $idCentro]);

                $_SESSION['mensaje_beneficiarios'] =
                    'Beneficiario actualizado correctamente.';

                header('Location: beneficiarios.php');
                exit;
            }
        }
    }

    /* Activar o desactivar */
    if ($accion === 'estado') {

        $idCambiar = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

        if ($idCambiar !== false) {
            $st = $pdo->prepare('UPDATE beneficiarios SET activo = NOT activo WHERE id_beneficiario = ? AND id_centro = ?');
            $st->execute([$idCambiar, $idCentro]);

            if ($st->rowCount() > 0) {
                $_SESSION['mensaje_beneficiarios'] =
                    'Estado del beneficiario actualizado.';

                header('Location: beneficiarios.php');
                exit;
            }
        }
        $mensaje = 'Beneficiario no encontrado.';
    }

    /* Cambiar estado de vacaciones */
    if ($accion === 'vacaciones') {

        $idCambiar = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

        if ($idCambiar !== false) {
            $st = $pdo->prepare('UPDATE beneficiarios SET participa_vacaciones = NOT participa_vacaciones WHERE id_beneficiario = ? AND id_centro = ?');
            $st->execute([$idCambiar, $idCentro]);

            if ($st->rowCount() > 0) {
                $_SESSION['mensaje_beneficiarios'] =
                    'Estado de vacaciones actualizado.';

                header('Location: beneficiarios.php');
                exit;
            }
        }
        $mensaje = 'Beneficiario no encontrado.';
    }
}

/* Obtener mensaje de confirmación */
$mensajeExito = false;
if (isset($_SESSION['mensaje_beneficiarios'])) {
    $mensaje = $_SESSION['mensaje_beneficiarios'];
    $mensajeExito = true;
    unset($_SESSION['mensaje_beneficiarios']);
}

/* Preparar edición (solo si puede editar) */
$idEditar = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT);

$editando = false;
$datosEditar = [
    'nombre' => '',
    'identificacion' => '',
    'nivel' => ''
];

if ($puedeEditar && $idEditar !== false && $idEditar !== null) {
    $st = $pdo->prepare('SELECT nombre, identificacion, nivel FROM beneficiarios WHERE id_beneficiario = ? AND id_centro = ?');
    $st->execute([$idEditar, $idCentro]);
    $fila = $st->fetch();

    if ($fila) {
        $editando = true;
        $datosEditar = $fila;
        // Si el nivel guardado no está en la lista se agrega para no perderlo al editar
        if (!in_array($fila['nivel'], $niveles, true)) {
            $niveles[] = $fila['nivel'];
        }
    }
}

/* Buscar beneficiarios del centro */
$busqueda = trim($_GET['buscar'] ?? '');

$sql = 'SELECT id_beneficiario, nombre, identificacion, nivel, participa_vacaciones, activo
        FROM beneficiarios WHERE id_centro = ?';
$parametros = [$idCentro];

if ($busqueda !== '') {
    // Se escapan % y _ para que se busquen como texto normal
    $patron = '%' . addcslashes($busqueda, '%_\\') . '%';
    $sql .= ' AND (nombre LIKE ? OR identificacion LIKE ?)';
    $parametros[] = $patron;
    $parametros[] = $patron;
}

$st = $pdo->prepare($sql . ' ORDER BY nombre');
$st->execute($parametros);
$beneficiarios = $st->fetchAll();

require __DIR__ . '/includes/encabezado.php';
?>

<?php if ($mensaje !== '' && !$puedeEditar): ?>
    <div class="tarjeta tarjeta-ancha"><p class="mensaje<?= $mensajeExito ? ' exito' : '' ?>"><?= e($mensaje) ?></p></div>
<?php endif; ?>

<?php if ($puedeEditar): ?>
<div class="tarjeta tarjeta-ancha">

    <h2><?= $editando ? 'Editar beneficiario' : 'Registrar beneficiario' ?></h2>

    <?php if ($mensaje !== ''): ?>
        <p class="mensaje<?= $mensajeExito ? ' exito' : '' ?>"><?= e($mensaje) ?></p>
    <?php endif; ?>

    <form method="POST">

        <?= campoCsrf() ?>

        <input
            type="hidden"
            name="accion"
            value="<?= $editando ? 'editar' : 'registrar' ?>"
        >

        <?php if ($editando): ?>
            <input
                type="hidden"
                name="id"
                value="<?= (int) $idEditar ?>"
            >
        <?php endif; ?>

        <label for="nombre">Nombre completo</label>
        <br>
        <input
            type="text"
            id="nombre"
            name="nombre"
            value="<?= e($datosEditar['nombre']) ?>"
            maxlength="100"
            required
        >
        <br>

        <label for="identificacion">Identificación</label>
        <br>
        <input
            type="text"
            id="identificacion"
            name="identificacion"
            value="<?= e($datosEditar['identificacion']) ?>"
            maxlength="20"
            required
        >
        <br>

        <label for="nivel">Nivel educativo</label>
        <br>
        <select id="nivel" name="nivel" required>
            <option value="">Seleccione un nivel</option>

            <?php foreach ($niveles as $opcion): ?>
                <option
                    value="<?= e($opcion) ?>"
                    <?= $datosEditar['nivel'] === $opcion ? 'selected' : '' ?>
                >
                    <?= e($opcion) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <br>

        <button type="submit">
            <?= $editando ? 'Guardar cambios' : 'Registrar beneficiario' ?>
        </button>

        <?php if ($editando): ?>
            <a href="beneficiarios.php">Cancelar edición</a>
        <?php endif; ?>

    </form>
</div>
<?php endif; ?>

<div class="tarjeta tarjeta-ancha">

    <h2>Consultar beneficiarios</h2>

    <form method="GET">
        <label for="buscar">Buscar por nombre o identificación</label>
        <br>
        <input
            type="text"
            id="buscar"
            name="buscar"
            value="<?= e($busqueda) ?>"
            placeholder="Escriba el nombre o identificación"
        >

        <button type="submit">Buscar</button>
        <a href="beneficiarios.php">Limpiar búsqueda</a>
    </form>

    <table class="tabla--datos">

        <thead>
            <tr>
                <th>Nombre</th>
                <th>Identificación</th>
                <th>Nivel</th>
                <th>Vacaciones</th>
                <th>Estado</th>
                <?php if ($puedeEditar): ?><th>Acciones</th><?php endif; ?>
            </tr>
        </thead>

        <tbody>

            <?php foreach ($beneficiarios as $beneficiario): ?>

                <tr>
                    <td><?= e($beneficiario['nombre']) ?></td>

                    <td><?= e($beneficiario['identificacion']) ?></td>

                    <td><?= e($beneficiario['nivel']) ?></td>

                    <td>
                        <?= $beneficiario['participa_vacaciones'] ? 'Sí' : 'No' ?>
                    </td>

                    <td>
                        <?= $beneficiario['activo'] ? 'Activo' : 'Inactivo' ?>
                    </td>

                    <?php if ($puedeEditar): ?>
                    <td>
                        <a href="beneficiarios.php?editar=<?= (int) $beneficiario['id_beneficiario'] ?>">
                            Editar
                        </a>

                        <form method="POST">
                            <?= campoCsrf() ?>
                            <input type="hidden" name="accion" value="estado">
                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int) $beneficiario['id_beneficiario'] ?>"
                            >
                            <button type="submit">
                                <?= $beneficiario['activo'] ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>

                        <form method="POST">
                            <?= campoCsrf() ?>
                            <input type="hidden" name="accion" value="vacaciones">
                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int) $beneficiario['id_beneficiario'] ?>"
                            >
                            <button type="submit">
                                Cambiar vacaciones
                            </button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>

            <?php endforeach; ?>

            <?php if (count($beneficiarios) === 0): ?>
                <tr>
                    <td colspan="<?= $puedeEditar ? 6 : 5 ?>">No se encontraron beneficiarios.</td>
                </tr>
            <?php endif; ?>

        </tbody>
    </table>

</div>

<?php require __DIR__ . '/includes/pie.php'; ?>
