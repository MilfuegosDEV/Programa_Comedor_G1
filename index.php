<?php
// Página de entrada: con sesión va al sistema, sin sesión al inicio de sesión
require_once __DIR__ . '/includes/auth.php';

header('Location: ' . (usuarioActual() !== null ? 'beneficiarios.php' : 'login.php'));
exit;
