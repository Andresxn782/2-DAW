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
];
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
