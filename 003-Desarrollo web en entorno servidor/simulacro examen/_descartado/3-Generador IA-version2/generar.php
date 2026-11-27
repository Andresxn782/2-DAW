<?php
/*
 * Recibe el formulario, comprueba los datos, llama a generar.py y guarda la imagen en el historial.
 * Al terminar vuelve a index.php (patrón POST -> redirección -> GET, así al recargar
 * la página no se vuelve a generar la misma imagen).
 *
 * Segunda versión:
 *  - Mejora: formato (cuadrada, vertical u horizontal), semilla y "lo que no quiero que salga".
 *  - Mejora: cola de verdad. Si ya se está generando otra imagen, esta espera su turno
 *    (antes se rechazaba con un aviso).
 *  - Mejora: cierro la sesión mientras espero y genero (session_write_close). PHP bloquea la sesión
 *    mientras un archivo la tiene abierta, así que si no la cierro, cualquier otra página de la web
 *    abierta en el mismo navegador se quedaría colgada esperando.
 */

session_start();          // uso la sesión para pasar el mensaje a index.php
require 'bd.php';

// Solo acepto el formulario por POST
if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header('Location: index.php');
    exit;
}

// ---------- Validación en el servidor ----------
$prompt = trim($_POST['prompt'] ?? '');
$negativo = trim($_POST['negativo'] ?? '');
$pasos = (int)($_POST['pasos'] ?? 1);     // (int) convierte a número; si llega texto se queda en 0
$estilo = $_POST['estilo'] ?? 'ninguno';
$formato = $_POST['formato'] ?? 'cuadrada';
$semilla = trim($_POST['semilla'] ?? '');

// Guardo lo que había elegido, para no perderlo si hay que volver al formulario
$_SESSION['ultimo'] = compact('prompt', 'negativo', 'pasos', 'estilo', 'formato', 'semilla');

$error = '';
if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 300) {
    $error = 'Escribe una descripción de entre 3 y 300 caracteres.';
} elseif (mb_strlen($negativo) > 200) {
    $error = 'Lo que no quieres que salga puede tener como mucho 200 caracteres.';
} elseif ($semilla !== '' && !ctype_digit($semilla)) {           // ctype_digit: solo cifras
    $error = 'La semilla tiene que ser un número entero positivo (o déjala vacía).';
}
if ($error != '') {
    $_SESSION['error'] = $error;
    header('Location: index.php');
    exit;
}
if (!isset($calidades[$pasos])) $pasos = 1;          // solo valen 1, 2 o 4
if (!isset($estilos[$estilo])) $estilo = 'ninguno';  // solo los estilos de la lista de bd.php
if (!isset($formatos[$formato])) $formato = 'cuadrada';

// Mejora: si no ha puesto semilla, invento una al azar. La guardo para poder repetir la imagen.
$semilla = $semilla === '' ? random_int(1, 2147483647) : min((int)$semilla, 2147483647);
[$nombreFormato, $ancho, $alto] = $formatos[$formato];

// Cierro la sesión mientras espero y genero (luego la vuelvo a abrir para dejar el mensaje)
session_write_close();

// Generar tarda unos 20-60 segundos (más si hay cola). PHP corta por defecto a los 30: le doy 10 minutos.
set_time_limit(600);

// ---------- Mejora: cola ----------
// Quito turnos viejos: los que llevan más de 5 minutos "generando" o 10 "esperando" fallaron o se abandonaron
$db->prepare("DELETE FROM cola WHERE (estado = 'generando' AND fecha < :hace5) OR fecha < :hace10")
   ->execute([':hace5' => date('Y-m-d H:i:s', time() - 300), ':hace10' => date('Y-m-d H:i:s', time() - 600)]);

// Cojo turno
$db->prepare('INSERT INTO cola (fecha) VALUES (:fecha)')->execute([':fecha' => date('Y-m-d H:i:s')]);
$turno = (int)$db->lastInsertId();

// Pase lo que pase (aunque haya un error), al terminar libero mi turno para que no se atasque la cola.
// register_shutdown_function ejecuta esta función cuando acaba el archivo.
register_shutdown_function(function () use ($db, $turno) {
    $db->prepare('DELETE FROM cola WHERE id = :turno')->execute([':turno' => $turno]);
});

// Espero hasta que no haya nadie delante (compruebo cada segundo, como mucho 8 minutos)
$delante = $db->prepare('SELECT COUNT(*) FROM cola WHERE id < :turno');
for ($espera = 0; $espera < 480; $espera++) {
    $delante->execute([':turno' => $turno]);
    $cuantos = (int)$delante->fetchColumn();
    $delante->closeCursor();                         // cierro la lectura: si no, la base de datos queda bloqueada
    if ($cuantos === 0) break;                       // ¡me toca!
    sleep(1);
}
$db->prepare("UPDATE cola SET estado = 'generando', fecha = :fecha WHERE id = :turno")
   ->execute([':fecha' => date('Y-m-d H:i:s'), ':turno' => $turno]);

// ---------- Preparar la petición ----------
$nombre = date('Ymd_His') . '_' . rand(1000, 9999);   // nombre único, por ejemplo 20261126_171500_4821

// Al texto del usuario le añado las palabras del estilo elegido (en inglés)
$textoParaLaIA = $prompt . $estilos[$estilo][2];

// Seguridad: los textos del usuario los guardo en archivos y Python los lee de ahí.
// Así nunca van dentro del comando y nadie puede colar otro comando escribiendo cosas raras.
file_put_contents('peticiones/' . $nombre . '.txt', $textoParaLaIA);
if ($negativo !== '') file_put_contents('peticiones/' . $nombre . '_no.txt', $negativo);

// ---------- Llamar a Python ----------
// En el comando solo van números y el nombre que he inventado yo (nada que haya escrito el usuario).
// escapeshellarg pone comillas por si la ruta tiene espacios ("simulacro examen").
// 2>&1 hace que también me llegue el texto de los errores, para poder enseñarlo.
$comando = escapeshellarg($python) . ' '
         . escapeshellarg(__DIR__ . '/generar.py') . ' '
         . $nombre . ' ' . $pasos . ' ' . $ancho . ' ' . $alto . ' ' . $semilla . ' 2>&1';
$salida = shell_exec($comando);

// Limpio: borro los archivos de texto y dejo libre el turno para el siguiente
@unlink('peticiones/' . $nombre . '.txt');
@unlink('peticiones/' . $nombre . '_no.txt');
$db->prepare('DELETE FROM cola WHERE id = :turno')->execute([':turno' => $turno]);   // dejo paso al siguiente

// ---------- Comprobar el resultado ----------
session_start();                                       // vuelvo a abrir la sesión para dejar el mensaje
$archivo = 'imagenes/' . $nombre . '.png';
if (file_exists($archivo) && preg_match('/OK ([0-9.]+)/', (string)$salida, $partes)) {
    $consulta = $db->prepare('INSERT INTO imagenes (prompt, archivo, pasos, segundos, fecha, estilo, formato, negativo, semilla)
                              VALUES (:prompt, :archivo, :pasos, :segundos, :fecha, :estilo, :formato, :negativo, :semilla)');
    $consulta->execute([
        ':prompt'   => $prompt,            // el texto del usuario, sin las palabras del estilo
        ':archivo'  => $archivo,
        ':pasos'    => $pasos,
        ':segundos' => (float)$partes[1],
        ':fecha'    => date('Y-m-d H:i:s'),
        ':estilo'   => $estilo,
        ':formato'  => $formato,
        ':negativo' => $negativo,
        ':semilla'  => $semilla,
    ]);
    $_SESSION['nueva'] = $db->lastInsertId();   // id de la imagen nueva, para destacarla
    $_SESSION['ultimo']['prompt'] = '';         // la he generado: vacío la caja de texto
    $_SESSION['ultimo']['semilla'] = '';        // y la semilla (para que la próxima sea distinta)
} else {
    // Control de errores: explico qué ha pasado en vez de dejar la página en blanco
    $_SESSION['error'] = 'No se ha podido generar la imagen. Mira el detalle de abajo '
                       . '(lo más habitual es que Python o las librerías no estén instalados).';
    $_SESSION['detalle'] = substr((string)$salida, -800);   // las últimas líneas del error
}

header('Location: index.php');
