<?php
/*
 * Configuración y conexión a la base de datos.
 * Lo pongo en un archivo aparte para no repetirlo en index.php, generar.php, borrar.php y favorito.php.
 */

date_default_timezone_set('Europe/Madrid');   // fechas y horas de España

// Comando para ejecutar Python. Si al generar sale un error de que no encuentra Python,
// cambia "python" por la ruta completa de python.exe.
$python = 'python';

// Si Python está instalado en la carpeta de siempre de Windows (AppData\Local\Programs\Python), uso esa ruta.
// Así no se cuela el acceso directo "python" de la Microsoft Store, que no es Python de verdad.
$rutaPython = getenv('LOCALAPPDATA') . '\\Programs\\Python\\Python312\\python.exe';
if (file_exists($rutaPython)) {
    $python = $rutaPython;
}

// Calidades que ofrezco en el formulario: número de pasos => texto que ve el usuario
$calidades = [
    1 => 'Rápida',
    2 => 'Normal',
    4 => 'Mejor',
];

// Mejora: estilos. El usuario elige en español y yo añado al final del texto
// unas palabras en inglés, que es el idioma que mejor entiende el modelo.
// clave => [texto que ve el usuario, número romano, palabras que se añaden al texto]
$estilos = [
    'ninguno'   => ['Sin estilo', '—', ''],
    'foto'      => ['Foto realista', 'I', ', realistic photo, high detail'],
    'acuarela'  => ['Acuarela', 'II', ', watercolor painting'],
    'dibujo'    => ['Dibujo animado', 'III', ', cartoon style, colorful'],
    'digital'   => ['Arte digital', 'IV', ', digital art, vibrant colors'],
    'oleo'      => ['Pintura al óleo', 'V', ', oil painting'],
    'pixel'     => ['Pixel art', 'VI', ', pixel art, retro video game'],
];

// Mejora (segunda versión): formatos. Clave => [texto, ancho, alto]. Son múltiplos de 64, como pide el modelo.
$formatos = [
    'cuadrada'   => ['Cuadrada', 512, 512],
    'vertical'   => ['Vertical', 384, 576],
    'horizontal' => ['Horizontal', 576, 384],
];

// Mejora (logos): qué se quiere crear. clave => [texto, descripción corta]
$tipos = [
    'imagen' => ['Imagen', 'Una ilustración o foto'],
    'logo'   => ['Logo', 'Para una persona o empresa'],
    'icono'  => ['Icono de app', 'Cuadrado con esquinas redondeadas'],
];

// Estilos de logo: clave => [texto que ve el usuario, palabras en inglés para la IA]
// (las claves son distintas de las de $estilos porque se guardan en la misma columna)
$estilosLogo = [
    'minimalista' => ['Minimalista', 'minimalist, simple geometric shapes, clean, modern'],
    'plano'       => ['Plano y colorido', 'flat design, bold colors, simple shapes'],
    'mascota'     => ['Mascota', 'cute mascot character, cartoon, friendly'],
    'insignia'    => ['Insignia', 'emblem badge, circular seal, vintage'],
    'lineal'      => ['Línea fina', 'line art, thin outline, monoline'],
];

// Palabras que siempre pido que NO salgan en un logo o icono.
// La IA no sabe escribir: si intenta poner letras salen garabatos. El nombre lo pinta Python después.
$negativoLogo = 'text, letters, words, typography, watermark, signature, photo, realistic, 3d, shadow, gradient, '
              . 'texture, noise, grunge, paint splashes, splatter, many small details, blurry, busy background, frame, border';

// La IA entiende nombres de colores en inglés, no códigos como #1d6fb8.
// Esta función busca, de una lista de colores, el más parecido al que ha elegido el usuario.
function nombreColor($hex) {
    $colores = [
        'red' => [220, 40, 40], 'orange' => [245, 140, 30], 'yellow' => [245, 210, 40],
        'green' => [50, 160, 70], 'teal' => [20, 150, 140], 'light blue' => [100, 180, 240],
        'blue' => [30, 90, 200], 'navy blue' => [20, 30, 90], 'purple' => [130, 60, 180],
        'pink' => [240, 120, 180], 'brown' => [120, 75, 40], 'gold' => [200, 160, 60],
        'black' => [20, 20, 20], 'gray' => [128, 128, 128], 'white' => [245, 245, 245],
    ];
    // hexdec convierte de hexadecimal a número: "1d" -> 29
    // Separo el color en rojo, verde y azul: "#1d6fb8" -> "1d", "6f", "b8"
    $r = hexdec(substr($hex, 1, 2));
    $g = hexdec(substr($hex, 3, 2));
    $b = hexdec(substr($hex, 5, 2));
    $mejor = 'blue';
    // Empiezo con la distancia más grande posible y me voy quedando con el color más cercano
    $menorDistancia = PHP_INT_MAX;
    foreach ($colores as $nombre => $rgb) {
        // Distancia entre los dos colores (como en geometría, pero con rojo, verde y azul)
        $distancia = ($r - $rgb[0]) ** 2 + ($g - $rgb[1]) ** 2 + ($b - $rgb[2]) ** 2;
        if ($distancia < $menorDistancia) {
            $menorDistancia = $distancia;
            $mejor = $nombre;
        }
    }
    return $mejor;
}

// Creo las carpetas si no existen
if (!is_dir('imagenes')) {
    mkdir('imagenes');
}
if (!is_dir('peticiones')) {
    mkdir('peticiones');
}

// Conexión a SQLite con PDO (si el archivo no existe, se crea)
$db = new PDO('sqlite:generador.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);   // que avise si hay un error en el SQL
// Mejora: si otra petición está escribiendo en la base de datos, espero hasta 10 segundos
// en vez de fallar con "database is locked" (pasa cuando dos personas generan a la vez)
$db->setAttribute(PDO::ATTR_TIMEOUT, 10);

// Mejora: historial. Guardo cada imagen con su texto, la calidad, lo que tardó y la fecha.
$db->exec('CREATE TABLE IF NOT EXISTS imagenes (
    id       INTEGER PRIMARY KEY AUTOINCREMENT,
    prompt   TEXT NOT NULL,
    archivo  TEXT NOT NULL,
    pasos    INTEGER NOT NULL,
    segundos REAL NOT NULL,
    fecha    TEXT NOT NULL
)');

// Mejora: columnas nuevas para el estilo y las favoritas.
// Si la tabla ya existía de antes no las tiene, así que intento añadirlas.
// Si ya están, SQLite da un error que no importa, por eso lo capturo con try/catch y sigo.
try {
    $db->exec("ALTER TABLE imagenes ADD COLUMN estilo TEXT NOT NULL DEFAULT 'ninguno'");
} catch (PDOException $e) {
    // la columna ya existía
}
try {
    $db->exec('ALTER TABLE imagenes ADD COLUMN favorita INTEGER NOT NULL DEFAULT 0');
} catch (PDOException $e) {
    // la columna ya existía
}

// Mejora (segunda versión): formato, lo que no quiere que salga y semilla de cada imagen
$columnasNuevas = [
    "formato TEXT NOT NULL DEFAULT 'cuadrada'",
    "negativo TEXT NOT NULL DEFAULT ''",
    'semilla INTEGER',
    // Mejora (logos): tipo (imagen, logo o icono), nombre de la marca, colores y fondo transparente
    "tipo TEXT NOT NULL DEFAULT 'imagen'",
    "marca TEXT NOT NULL DEFAULT ''",
    "colores TEXT NOT NULL DEFAULT ''",
    'transparente INTEGER NOT NULL DEFAULT 0',
];
// Intento añadir cada columna. Si ya existe, SQLite da un error que capturo y no pasa nada:
// así las bases de datos antiguas se actualizan solas sin perder las imágenes
foreach ($columnasNuevas as $columna) {
    try {
        $db->exec('ALTER TABLE imagenes ADD COLUMN ' . $columna);
    } catch (PDOException $e) {
        // la columna ya existía
    }
}

// Mejora (segunda versión): cola de peticiones. Cada petición coge un "turno" (su id)
// y espera a que no haya ninguna delante. Así, si dos personas piden una imagen a la vez,
// la segunda espera su turno en vez de recibir un error.
$db->exec("CREATE TABLE IF NOT EXISTS cola (
    id     INTEGER PRIMARY KEY AUTOINCREMENT,
    estado TEXT NOT NULL DEFAULT 'esperando',
    fecha  TEXT NOT NULL
)");
