<?php
/* Inicio de sesión: valida correo y contraseña contra la tabla usuarios */
require_once __DIR__ . '/includes/auth.php';

// Si ya tiene sesión no necesita volver a iniciarla
if (usuarioActual() !== null) {
    header('Location: beneficiarios.php');
    exit;
}

const MAX_INTENTOS = 5;
const SEGUNDOS_BLOQUEO = 60;
// Hash de relleno: se compara cuando el correo no existe para tardar lo mismo y no revelar qué correos hay
const HASH_RELLENO = '$2y$10$aLBGQLnq/kDWDt3kZW2yhOOVctRYrtY/e2d3fgEs5ggxHQ9GNBu.C';

$error  = '';
$correo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo     = trim((string) ($_POST['correo'] ?? ''));
    $contrasena = (string) ($_POST['contrasena'] ?? '');

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $error = 'La página expiró. Intente de nuevo.';
    } elseif (($_SESSION['bloqueo_hasta'] ?? 0) > time()) {
        $error = 'Demasiados intentos fallidos. Espere un minuto e intente de nuevo.';
    } elseif ($correo === '' || $contrasena === '') {
        $error = 'Debe llenar el correo y la contraseña.';
    } else {
        $st = bd()->prepare(
            'SELECT u.id_usuario, u.id_centro, u.nombre, u.correo, u.contrasena_hash, r.nombre AS rol
             FROM usuarios u
             JOIN roles r ON r.id_rol = u.id_rol
             LEFT JOIN centros_educativos c ON c.id_centro = u.id_centro
             WHERE u.correo = ? AND u.activo = 1 AND (u.id_centro IS NULL OR c.activo = 1)'
        );
        $st->execute([$correo]);
        $usuario = $st->fetch();

        $claveCorrecta = password_verify($contrasena, $usuario['contrasena_hash'] ?? HASH_RELLENO);

        if ($usuario && $claveCorrecta) {
            bd()->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id_usuario = ?')->execute([$usuario['id_usuario']]);
            iniciarSesionUsuario($usuario);
            header('Location: beneficiarios.php');
            exit;
        }

        // Mismo mensaje para "correo no existe" y "contraseña incorrecta"
        $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
        if ($_SESSION['intentos'] >= MAX_INTENTOS) {
            $_SESSION['bloqueo_hasta'] = time() + SEGUNDOS_BLOQUEO;
            $_SESSION['intentos'] = 0;
        }
        usleep(300000);
        $error = 'Correo o contraseña incorrectos.';
    }
}

$titulo         = 'Iniciar sesión';
$mostrarMenu    = false;
$requiereSesion = false;

require __DIR__ . '/includes/encabezado.php';
?>

<div class="tarjeta">
    <h2>Iniciar sesión</h2>

    <form method="post" action="login.php" autocomplete="on">
        <?= campoCsrf() ?>

        <label for="correo">Correo electrónico</label>
        <br>
        <input type="email" id="correo" name="correo" value="<?= e($correo) ?>" maxlength="100" required autofocus>
        <br>

        <label for="contrasena">Contraseña</label>
        <br>
        <input type="password" id="contrasena" name="contrasena" maxlength="100" required autocomplete="current-password">
        <br>

        <button type="submit">Ingresar</button>
    </form>

    <p id="mensaje"><?= e($error) ?></p>
</div>

<?php require __DIR__ . '/includes/pie.php'; ?>
