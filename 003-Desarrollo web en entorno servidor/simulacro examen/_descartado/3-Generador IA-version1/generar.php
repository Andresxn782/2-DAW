<?php
/*
 * Recibe el formulario, comprueba los datos, llama a generar.py y guarda la imagen en el historial.
 * Al terminar vuelve a index.php (patrón POST -> redirección -> GET, así al recargar
 * la página no se vuelve a generar la misma imagen).
 */

session_start();          // uso la sesión para pasar el mensaje a index.php
require 'bd.php';

// Solo acepto el formulario por POST
if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header('Location: index.php');
    exit;
}

// ---------- Mejora: validación en el servidor ----------
$prompt = trim($_POST['prompt'] ?? '');
$pasos = (int)($_POST['pasos'] ?? 1);    // (int) convierte a número; si llega texto se queda en 0
$estilo = $_POST['estilo'] ?? 'ninguno';

// Guardo lo que había elegido, para no perderlo si hay que volver al formulario
$_SESSION['ultimoPrompt'] = $prompt;
$_SESSION['ultimoEstilo'] = $estilo;
$_SESSION['ultimosPasos'] = $pasos;

// mb_strlen cuenta letras (strlen contaría las tildes como 2)
if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 300) {
    $_SESSION['error'] = 'Escribe una descripción de entre 3 y 300 caracteres.';
    header('Location: index.php');
    exit;
}
if (!isset($calidades[$pasos])) {        // solo valen 1, 2 o 4
    $pasos = 1;
}
if (!isset($estilos[$estilo])) {         // solo valen los estilos de la lista de bd.php
    $estilo = 'ninguno';
}

// ---------- Mejora: una sola imagen a la vez ----------
// Mientras se genera existe el archivo ocupado.txt. Si alguien pide otra imagen a la vez,
// le aviso en vez de lanzar dos generaciones que saturarían el ordenador.
// Si el archivo tiene más de 5 minutos, es que algo falló y lo ignoro.
if (file_exists('ocupado.txt') && time() - filemtime('ocupado.txt') < 5 * 60) {
    $_SESSION['error'] = 'Ya se está generando otra imagen. Espera a que termine y vuelve a intentarlo.';
    header('Location: index.php');
    exit;
}
file_put_contents('ocupado.txt', date('Y-m-d H:i:s'));   // marco que está ocupado

// ---------- Preparar la petición ----------
// Invento un nombre único con la fecha y un número al azar, por ejemplo 20261126_171500_4821
$nombre = date('Ymd_His') . '_' . rand(1000, 9999);

// Al texto del usuario le añado las palabras del estilo elegido (en inglés)
$textoParaLaIA = $prompt . $estilos[$estilo][2];

// Mejora de seguridad: el texto lo guardo en un archivo y Python lo lee de ahí.
// Así nunca va dentro del comando y nadie puede colar otro comando escribiendo cosas raras.
file_put_contents('peticiones/' . $nombre . '.txt', $textoParaLaIA);

// Generar tarda unos 20-40 segundos y PHP, por defecto, corta a los 30. Le doy hasta 5 minutos.
set_time_limit(300);

// ---------- Llamar a Python ----------
// escapeshellarg pone comillas a cada parte por si la ruta tiene espacios ("simulacro examen").
// 2>&1 hace que también me llegue el texto de los errores, para poder enseñarlo.
$comando = escapeshellarg($python) . ' '
         . escapeshellarg(__DIR__ . '/generar.py') . ' '
         . $nombre . ' ' . $pasos . ' 2>&1';
$salida = shell_exec($comando);          // ejecuta el comando y devuelve lo que ha escrito

unlink('peticiones/' . $nombre . '.txt');   // el archivo de texto ya no hace falta
unlink('ocupado.txt');                      // ya se puede generar otra

// ---------- Comprobar el resultado ----------
// Si todo ha ido bien, Python escribe al final "OK 23.4" (los segundos que ha tardado)
$archivo = 'imagenes/' . $nombre . '.png';
if (file_exists($archivo) && preg_match('/OK ([0-9.]+)/', (string)$salida, $partes)) {
    $consulta = $db->prepare('INSERT INTO imagenes (prompt, archivo, pasos, segundos, fecha, estilo)
                              VALUES (:prompt, :archivo, :pasos, :segundos, :fecha, :estilo)');
    $consulta->execute([
        ':prompt'   => $prompt,            // guardo el texto del usuario, sin las palabras del estilo
        ':archivo'  => $archivo,
        ':pasos'    => $pasos,
        ':segundos' => (float)$partes[1],
        ':fecha'    => date('Y-m-d H:i:s'),
        ':estilo'   => $estilo,
    ]);
    $_SESSION['nueva'] = $db->lastInsertId();   // id de la imagen nueva, para destacarla
} else {
    // Mejora: control de errores. Explico qué ha pasado en vez de dejar la página en blanco.
    $_SESSION['error'] = 'No se ha podido generar la imagen. Mira el detalle de abajo '
                       . '(lo más habitual es que Python o las librerías no estén instalados).';
    $_SESSION['detalle'] = substr((string)$salida, -800);   // las últimas líneas del error
}

header('Location: index.php');
