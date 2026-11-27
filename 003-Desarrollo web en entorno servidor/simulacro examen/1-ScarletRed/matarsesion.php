<?php
// Cierra la sesión y vuelve al login
session_start();                                    // hay que arrancar la sesión para poder cerrarla
require_once 'modelo.php';
require_once 'controlador.php';
// Necesito el modelo y el controlador porque el logout apunta la salida en la tabla actividad
$modelo = new VelnoraModelo(__DIR__.'/empresa.db');
$controlador = new VelnoraControlador($modelo);
$controlador->logout();                             // apunta el logout en la actividad y borra la sesión
header('Location:index.php');                       // sin sesión, index.php enseñará el login
exit();
