<?php
// index.php: une las tres partes del MVC (modelo, controlador y vista).
// Todas las pantallas del panel pasan por este archivo.
//
// Mejora (segunda versión): primero hago todo lo que puede redirigir o descargar
// (guardar, borrar, exportar...) y solo después empiezo a pintar HTML.
// Antes se pintaba el principio de la página y luego se hacía header(), que solo
// funcionaba porque XAMPP guarda la salida en un búfer.

session_start();                                    // recupero la sesión para saber si el usuario ya ha entrado
// require_once carga el archivo de cada clase (una sola vez aunque se pida dos veces)
require_once 'modelo.php';
require_once 'controlador.php';
require_once 'vista.php';

// Creo los tres objetos. __DIR__ es la carpeta de este archivo, así la ruta de la base de datos
// funciona aunque se abra desde otro sitio. El controlador recibe el modelo para poder usarlo.
$modelo = new VelnoraModelo(__DIR__ . '/empresa.db');
$controlador = new VelnoraControlador($modelo);
$vista = new VelnoraVista();
$controlador->preparaToken();                       // Mejora: token CSRF para los formularios

// Mejora: si lleva 30 minutos sin hacer nada, la sesión se cierra sola
if ($controlador->sesionCaducada()) {
    header('Location:index.php?error=caducada');
    exit();
}

// ---------- Sin sesión: login ----------
if (!$controlador->haEntrado()) {
    $vista->principio('ScarletRed · Iniciar sesión');
    $vista->login($_GET['error'] ?? null);
    $vista->final();
    exit();
}

// Ya ha entrado. Preparo lo que necesitan todas las pantallas:
// qué pantalla pide (?ver=...), su nombre, las tablas que puede ver y si es administrador
$ver = $_GET['ver'] ?? '';
$nombre = $_SESSION['nombre'] ?? 'Usuario';
$tablas = $controlador->tablasPermitidas();
$esAdmin = $controlador->esAdmin();

// ---------- Acciones que no pintan el panel ----------
if ($ver === 'exportar') {
    // Mejora: descargar la tabla en CSV (con los mismos filtros que el listado)
    $controlador->exportaCsv($controlador->tablaSolicitada());
}
if ($ver === 'factura') {
    // Mejora: factura imprimible (página aparte, sin menú)
    $pedidoId = isset($_GET['factura']) ? $controlador->pedidoDeFactura($_GET['factura']) : ($_GET['pedido'] ?? 0);
    $pedido = $controlador->fichaPedido($pedidoId);
    $vista->principio('Factura');
    $pedido ? $vista->pintaFactura($pedido) : $vista->noEncontrado();
    $vista->final();
    exit();
}
if ($ver === 'permisos') $controlador->procesaPermisos();   // si llega el formulario, guarda y redirige
if ($ver === 'perfil') $controlador->procesaPerfil();

// Para las tablas, proceso el CRUD ahora (puede redirigir después de guardar o borrar)
$estado = null;
if ($ver === '' && isset($_GET['tabla'])) {
    $tabla = $controlador->tablaSolicitada();
    $estado = $controlador->procesaCrud($tabla);
}

// ---------- A partir de aquí ya se pinta la página ----------
$vista->principio();
$mensaje = $controlador->tomaMensaje();

// Elijo qué pantalla pintar según ?ver= (o ?tabla=). Todas tienen la misma estructura:
// abrir el panel (cabecera y menú), enseñar el aviso si hay, y pintar el contenido.
// Actividad y Permisos solo las ve el administrador.
if ($ver === 'actividad' && $esAdmin) {
    $vista->abrePanel($nombre, $tablas, $esAdmin, 'actividad');
    $vista->mensaje($mensaje);
    $vista->pintaActividad($controlador->actividad());
} elseif ($ver === 'permisos' && $esAdmin) {
    $vista->abrePanel($nombre, $tablas, $esAdmin, 'permisos');
    $vista->mensaje($mensaje);
    $vista->pintaPermisos($modelo->dameRoles(), $modelo->dameTablasDatos(), VelnoraControlador::NOMBRES_ROLES);
} elseif ($ver === 'perfil') {
    $vista->abrePanel($nombre, $tablas, $esAdmin, 'perfil');
    $vista->mensaje($mensaje);
    $vista->pintaPerfil($_SESSION['usuario'] ?? '', $nombre, $controlador->nombreRol($_SESSION['rol'] ?? ''));
} elseif ($ver === 'pedido') {
    // Mejora: ficha completa de un pedido
    $vista->abrePanel($nombre, $tablas, $esAdmin, 'pedidos');
    $vista->mensaje($mensaje);
    $pedido = $controlador->fichaPedido($_GET['id'] ?? 0);
    $pedido ? $vista->pintaFichaPedido($pedido, $controlador->puedeVer('lineas_pedido'), $controlador->puedeVer('pagos')) : $vista->noEncontrado();
// Una tabla: formulario (nuevo o editar) o listado
} elseif ($estado) {
    $vista->abrePanel($nombre, $tablas, $esAdmin, $estado['tabla'], $estado['accion']);
    $vista->mensaje($mensaje);
    if ($estado['accion'] === 'nuevo' || $estado['accion'] === 'editar') {
        $vista->pintaFormulario($estado);
    } else {
        $vista->pintaTabla($estado);
    }
} else {
    // Pantalla de Inicio
    $vista->abrePanel($nombre, $tablas, $esAdmin, 'inicio');
    $vista->mensaje($mensaje);
    $vista->pintaInicio($nombre, $controlador->datosInicio());
}
$vista->cierraPanel();
$vista->final();
