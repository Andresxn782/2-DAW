<?php
/*
 * Mejora: marcar o desmarcar una imagen como favorita.
 * Va por POST porque cambia datos. Después vuelvo a la página de la que venía
 * (con la misma búsqueda), que me llega en el campo oculto "volver".
 */

session_start();
require 'bd.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)($_POST['id'] ?? 0);

    // 1 - favorita: si era 0 pasa a 1, y si era 1 pasa a 0
    $consulta = $db->prepare('UPDATE imagenes SET favorita = 1 - favorita WHERE id = :id');
    $consulta->execute([':id' => $id]);
}

// Solo vuelvo a index.php (con sus filtros). Así nadie puede usar este archivo
// para redirigir a otra web.
$volver = $_POST['volver'] ?? '';
if (strpos($volver, 'index.php') !== 0) {
    $volver = 'index.php';
}
header('Location: ' . $volver . '#historial');
