<?php
// login.php: recibe el formulario de inicio de sesión. No pinta nada, solo redirige.

session_start();
require_once 'modelo.php';
require_once 'controlador.php';
// El login solo va por POST. Si alguien entra escribiendo la URL, lo devuelvo al inicio.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location:index.php'); exit(); }

// Creo el modelo y el controlador (aquí no hace falta la vista porque no se pinta nada)
$modelo = new VelnoraModelo(__DIR__ . '/empresa.db');
$controlador = new VelnoraControlador($modelo);

// Mejora: el formulario de login también lleva el token CSRF
if (!$controlador->tokenValido()) {
    header('Location:index.php?error=1');
    exit();
}

// Si falla 5 veces seguidas, tiene que esperar 1 minuto (contra la fuerza bruta)
if (isset($_SESSION['bloqueado_hasta']) && time() < $_SESSION['bloqueado_hasta']) {
    header('Location:index.php?error=bloqueado');
    exit();
}

// Si los datos son correctos, pongo a 0 los intentos y entro al panel.
// Si no, sumo un intento; al quinto bloqueo durante 60 segundos (time() + 60)
if ($controlador->login($_POST['usuario'] ?? '', $_POST['contrasena'] ?? '')) {
    $_SESSION['intentos'] = 0;
    header('Location:index.php');
} else {
    $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
    if ($_SESSION['intentos'] >= 5) {
        $_SESSION['bloqueado_hasta'] = time() + 60;
        $_SESSION['intentos'] = 0;
    }
    header('Location:index.php?error=1');
}
exit();
