<?php
// login.php: recibe el formulario de inicio de sesión. No pinta nada, solo redirige.

session_start();                                    // necesito la sesión para guardar que ha entrado
require_once 'modelo.php';
require_once 'controlador.php';
// Si alguien entra escribiendo la URL (GET) lo devuelvo al inicio; el login solo va por POST.
// exit() después de header() para que no se ejecute nada más.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location:index.php'); exit(); }

// Mejora: si falla 5 veces seguidas, tiene que esperar 1 minuto (contra la fuerza bruta)
// time() son los segundos actuales; si todavía no ha llegado la hora de desbloqueo, no le dejo probar
if (isset($_SESSION['bloqueado_hasta']) && time() < $_SESSION['bloqueado_hasta']) {
    header('Location:index.php?error=bloqueado');   // vuelve al login con el aviso de bloqueo
    exit();
}

$modelo = new VelnoraModelo(__DIR__.'/empresa.db');
$controlador = new VelnoraControlador($modelo);
// Compruebo el usuario y la contraseña. ?? '' por si no llega alguno de los dos campos
if ($controlador->login($_POST['usuario'] ?? '', $_POST['contrasena'] ?? '')) {
    $_SESSION['intentos'] = 0;                 // ha acertado: pongo los fallos a 0
    header('Location:index.php');              // y lo mando al panel
} else {
    $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;   // sumo un fallo
    if ($_SESSION['intentos'] >= 5) {
        $_SESSION['bloqueado_hasta'] = time() + 60;              // bloqueo 60 segundos
        $_SESSION['intentos'] = 0;                               // y vuelvo a contar desde 0
    }
    header('Location:index.php?error=1');      // vuelve al login con el aviso de datos incorrectos
}
exit();
