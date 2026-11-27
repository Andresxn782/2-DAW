<?php
/*
 * Borra una imagen del historial (el registro de la base de datos y el archivo PNG).
 * Mejora: se borra por POST y la página pide confirmación antes, nunca con un simple enlace.
 */

session_start();
require 'bd.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)($_POST['id'] ?? 0);

    // Busco la imagen para saber cómo se llama su archivo
    $consulta = $db->prepare('SELECT archivo FROM imagenes WHERE id = :id');
    $consulta->execute([':id' => $id]);
    $archivo = $consulta->fetchColumn();   // false si no existe

    if ($archivo) {
        if (file_exists($archivo)) {
            unlink($archivo);              // borro el PNG
        }
        $db->prepare('DELETE FROM imagenes WHERE id = :id')->execute([':id' => $id]);
        $_SESSION['mensaje'] = 'Imagen borrada.';
    }
}

// Vuelvo a la página de la que venía (solo si es index.php, para que nadie redirija a otra web)
$volver = $_POST['volver'] ?? '';
if (strpos($volver, 'index.php') !== 0) {
    $volver = 'index.php';
}
header('Location: ' . $volver . '#historial');
