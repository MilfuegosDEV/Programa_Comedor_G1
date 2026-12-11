<?php
/*
 * CONEXIÓN A LA BASE DE DATOS (MySQL / MariaDB con PDO)
 *
 * Los valores por defecto sirven para XAMPP: usuario root sin contraseña.
 * Si en su computadora son distintos NO edite este archivo (para no pisar el de
 * los compañeros): copie includes/config.local.php.ejemplo como
 * includes/config.local.php y cambie los valores allí. Ese archivo está en .gitignore.
 *
 * Uso en cualquier archivo:
 *     require_once __DIR__ . '/includes/bd.php';
 *     $filas = bd()->query('SELECT * FROM productos')->fetchAll();
 */
require_once __DIR__ . '/errores.php';

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('BD_HOST')    || define('BD_HOST', '127.0.0.1');
defined('BD_PUERTO')  || define('BD_PUERTO', '3306');
defined('BD_NOMBRE')  || define('BD_NOMBRE', 'comedor_g1');
defined('BD_USUARIO') || define('BD_USUARIO', 'root');
defined('BD_CLAVE')   || define('BD_CLAVE', '');

// Devuelve siempre la misma conexión (se crea la primera vez que se pide)
function bd(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . BD_HOST . ';port=' . BD_PUERTO . ';dbname=' . BD_NOMBRE . ';charset=utf8mb4',
                BD_USUARIO,
                BD_CLAVE,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // los errores de SQL lanzan excepción
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,                  // consultas preparadas reales
                ]
            );
            // Hora de Costa Rica (UTC-6, sin horario de verano): igual que PHP
            $pdo->exec("SET time_zone = '-06:00'");
        } catch (PDOException $ex) {
            error_log('[Comedor] Conexión fallida: ' . $ex->getMessage());
            falloFatal('No se pudo conectar con la base de datos. Verifique que MySQL esté iniciado en XAMPP '
                . 'y que haya importado database/schema.sql (base "comedor_g1").');
        }
    }

    return $pdo;
}
