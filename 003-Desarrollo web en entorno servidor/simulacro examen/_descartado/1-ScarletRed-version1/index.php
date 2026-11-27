<?php
// index.php: une las tres partes del MVC (modelo, controlador y vista)
// Todas las pantallas del panel pasan por este archivo.

session_start();                                    // recupero la sesión para saber si el usuario ya ha entrado
require_once 'modelo.php';                          // clase que habla con la base de datos
require_once 'controlador.php';                     // clase que decide qué hacer con cada petición
require_once 'vista.php';                           // clase que pinta el HTML

$modelo = new VelnoraModelo(__DIR__.'/empresa.db'); // me conecto a empresa.db (__DIR__ es la carpeta de este archivo)
$controlador = new VelnoraControlador($modelo);     // le paso el modelo al controlador para que pueda usarlo
$vista = new VelnoraVista();                        // la vista no necesita nada, solo pinta
$vista->principio();                                // pinto el principio del HTML (<head>, CSS...)

if (!isset($_SESSION['llave'])) {
    // No ha iniciado sesión: enseño el login (con el error si viene en la URL)
    $vista->login($_GET['error'] ?? null);          // ?? null: si no hay ?error en la URL, paso null
} else {
    $tablas = $controlador->tablasPermitidas();     // tablas que puede ver su rol (para el menú)

    // Mejora: pantalla de actividad, solo para el administrador
    if (isset($_GET['ver']) && $_GET['ver'] === 'actividad' && $controlador->esAdmin()) {
        $vista->abrePanel($_SESSION['nombre'] ?? 'Usuario', $tablas, '', 'listar', true, 'actividad'); // cabecera y menú
        $vista->pintaActividad($controlador->actividad());   // tabla con las últimas acciones
    } elseif (!isset($_GET['tabla'])) {
        // Mejora visual: si no se pide ninguna tabla, enseño la pantalla de Inicio con el resumen
        $vista->abrePanel($_SESSION['nombre'] ?? 'Usuario', $tablas, '', 'listar', $controlador->esAdmin(), 'inicio');
        $vista->pintaInicio($_SESSION['nombre'] ?? 'Usuario', $controlador->resumen(), $controlador->ultimasAcciones());
    } else {
        $tabla = $controlador->tablaSolicitada();   // la tabla de ?tabla=, comprobando que su rol puede verla
        $estado = $controlador->procesaCrud($tabla);// hace la acción (insertar, editar, borrar...) y me da los datos para pintar
        $vista->abrePanel($_SESSION['nombre'] ?? 'Usuario', $tablas, $tabla, $estado['accion'], $controlador->esAdmin());
        $vista->mensaje($controlador->tomaMensaje());   // Mejora: aviso de éxito o error
        if ($estado['accion'] === 'nuevo' || $estado['accion'] === 'editar') {
            // si estoy creando o editando, pinto el formulario
            $vista->pintaFormulario($estado['campos'], $estado['registro'], $estado['pk'], $estado['accion']);
        } else {
            // si no, pinto la tabla con el buscador y la paginación
            $vista->pintaTabla($estado);
        }
    }
    $vista->cierraPanel();                          // cierro las etiquetas del panel
}
$vista->final();                                    // cierro el HTML (</body></html>)
