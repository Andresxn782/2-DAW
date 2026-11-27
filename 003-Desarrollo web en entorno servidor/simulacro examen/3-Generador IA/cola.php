<?php
/*
 * Mejora (segunda versión): dice cuántas imágenes hay en la cola.
 * La pantalla de espera lo pregunta cada 2 segundos con fetch para enseñar
 * "Hay 1 imagen delante de la tuya".
 * No uso session_start(): así no se queda esperando a que generar.php suelte la sesión.
 */
require 'bd.php';
header('Content-Type: application/json; charset=utf-8');

// Cuántas peticiones hay en la cola y si alguna se está generando ya
$enCola = (int)$db->query('SELECT COUNT(*) FROM cola')->fetchColumn();
$generando = (int)$db->query("SELECT COUNT(*) FROM cola WHERE estado = 'generando'")->fetchColumn();

echo json_encode(['enCola' => $enCola, 'generando' => $generando > 0]);
