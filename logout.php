<?php
/* Cierra la sesión y vuelve al inicio de sesión */
require_once __DIR__ . '/includes/auth.php';

cerrarSesion();
header('Location: login.php');
exit;
