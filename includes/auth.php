<?php
/*
 * SESIÓN, ROLES Y PROTECCIÓN CSRF
 */
require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/bd.php';

const ROL_ENCARGADO  = 'ENCARGADO';
const ROL_DIRECTOR   = 'DIRECTOR';
const ROL_SUPERVISOR = 'SUPERVISOR';
const SESION_MAX_INACTIVIDAD = 7200; // 2 horas

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('comedor_g1');
    session_start();
}

function usuarioActual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function esEncargado(): bool
{
    return (usuarioActual()['rol'] ?? '') === ROL_ENCARGADO;
}

function esSupervisor(): bool
{
    return (usuarioActual()['rol'] ?? '') === ROL_SUPERVISOR;
}

function nombreRol(string $rol): string
{
    return ['ENCARGADO' => 'Encargado', 'DIRECTOR' => 'Director', 'SUPERVISOR' => 'Supervisor'][$rol] ?? $rol;
}

// Guarda al usuario en la sesión después de validar su contraseña
function iniciarSesionUsuario(array $fila): void
{
    session_regenerate_id(true); // evita fijación de sesión
    $_SESSION = [];
    $_SESSION['usuario'] = [
        'id'        => (int) $fila['id_usuario'],
        'nombre'    => $fila['nombre'],
        'correo'    => $fila['correo'],
        'rol'       => $fila['rol'],
        'id_centro' => $fila['id_centro'] !== null ? (int) $fila['id_centro'] : null,
    ];
    $_SESSION['ultima_actividad'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));

    if ($fila['id_centro'] === null) {
        // Supervisor: empieza en el primer centro activo
        $primero = bd()->query('SELECT id_centro FROM centros_educativos WHERE activo = 1 ORDER BY id_centro LIMIT 1')->fetchColumn();
        $_SESSION['id_centro'] = $primero !== false ? (int) $primero : 0;
    }
}

function cerrarSesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// Se llama al inicio de cada página protegida
function requiereSesion(): array
{
    $usuario = usuarioActual();
    $vencida = isset($_SESSION['ultima_actividad']) && (time() - $_SESSION['ultima_actividad']) > SESION_MAX_INACTIVIDAD;

    if ($usuario === null || $vencida) {
        if ($vencida) {
            cerrarSesion();
        }
        if (defined('ES_API')) {
            falloFatal('Su sesión terminó. Inicie sesión de nuevo.', 401);
        }
        header('Location: login.php');
        exit;
    }

    $_SESSION['ultima_actividad'] = time();
    return $usuario;
}

function idCentroActivo(): int
{
    $usuario = usuarioActual();
    if ($usuario === null) {
        return 0;
    }
    return $usuario['id_centro'] ?? (int) ($_SESSION['id_centro'] ?? 0);
}

// Datos del centro con el que se está trabajando
function centroActivo(): array
{
    static $centro = null;
    if ($centro === null || (int) $centro['id_centro'] !== idCentroActivo()) {
        $st = bd()->prepare('SELECT id_centro, codigo, nombre, regional FROM centros_educativos WHERE id_centro = ?');
        $st->execute([idCentroActivo()]);
        $centro = $st->fetch() ?: ['id_centro' => 0, 'codigo' => '', 'nombre' => '(sin centro)', 'regional' => ''];
    }
    return $centro;
}

function listaCentros(): array
{
    return bd()->query('SELECT id_centro, nombre FROM centros_educativos WHERE activo = 1 ORDER BY nombre')->fetchAll();
}

// Cambia el centro activo (solo supervisores)
function cambiarCentroActivo(int $idCentro): bool
{
    if (!esSupervisor()) {
        return false;
    }
    $st = bd()->prepare('SELECT COUNT(*) FROM centros_educativos WHERE id_centro = ? AND activo = 1');
    $st->execute([$idCentro]);
    if ((int) $st->fetchColumn() === 0) {
        return false;
    }
    $_SESSION['id_centro'] = $idCentro;
    return true;
}

/* ---------- CSRF ---------- */

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfValido(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals(csrfToken(), $token);
}

// Campo oculto para los formularios HTML normales (POST)
function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}
