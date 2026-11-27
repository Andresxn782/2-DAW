<?php
/*
 * servidor.php del catálogo de películas. Lee repositorio/titulos.json y responde siempre en JSON.
 *
 * Mejoras de la primera versión:
 *  - multiplicador validado con (int), cabecera JSON, buscador y filtro por género en el servidor,
 *    lista de géneros, favoritos en la sesión, hayMas para el scroll infinito y control de errores.
 *  - Portada tipo Netflix: destacada de la semana y top 10 del mes.
 *
 * Mejoras de la segunda versión:
 *  - Cuentas de usuario (registro, entrar y salir) con password_hash.
 *  - Favoritos guardados en SQLite: ya no se pierden al cerrar el navegador.
 *    Si alguien marca favoritos sin haber entrado y después entra, se los guardo en su cuenta.
 *  - "Seguir viendo": guardo en qué segundo se quedó cada película.
 *  - Ficha de cada película con "Más títulos de este género".
 *  - Top 10 que no se puede inflar: cada visitante suma como mucho una vista por película y mes.
 *    Las vistas están en SQLite y se suman con una sola consulta (sin leer y reescribir un archivo).
 */
// Arranco la sesión (favoritos y progreso de quien no ha entrado, y el usuario que ha entrado),
// pongo la hora de España y aviso al navegador de que la respuesta es JSON
session_start();
date_default_timezone_set('Europe/Madrid');
header('Content-Type: application/json; charset=utf-8');
require 'bd.php';                                           // conexión a streaming.db ($bd)

// Responde en JSON y termina
function responder(array $datos, int $codigo = 200): never {
    // Pone el código HTTP (200 bien, 400 datos mal, 401 no autorizado, 404 no existe, 500 error),
    // convierte el array a JSON, lo envía y termina (never = esta función nunca vuelve)
    http_response_code($codigo);
    echo json_encode($datos);
    exit();
}

// Leo el catálogo. json_decode(..., true) lo convierte en un array de PHP.
// La @ evita el aviso de PHP si el archivo no existe: en ese caso respondo con un error 500
$datos = json_decode(@file_get_contents('repositorio/titulos.json'), true);
if (!$datos) responder(['ok' => false, 'error' => 'No se ha podido leer el catálogo'], 500);
$peliculas = $datos['peliculas'];

// Para buscar una película por su id rápido, hago un array id => película
$porId = array_column($peliculas, null, 'id');

// ?accion= dice qué quiere el navegador (sesion, registro, entrar, salir, generos, favorito, ver,
// progreso, detalle, inicio o listar). Cada bloque "if ($accion == ...)" de abajo atiende una
$accion = $_GET['accion'] ?? 'listar';
$usuarioId = $_SESSION['usuario_id'] ?? null;               // null si no ha entrado
if (!isset($_SESSION['favoritos'])) $_SESSION['favoritos'] = [];   // favoritos de quien no ha entrado
if (!isset($_SESSION['progreso'])) $_SESSION['progreso'] = [];     // progreso de quien no ha entrado

// ================================================================
//  Funciones de ayuda
// ================================================================

// Ids de los favoritos: de la base de datos si ha entrado, de la sesión si no
function idsFavoritos(PDO $bd, ?int $usuarioId): array {
    // Si ha entrado, los saco de la tabla favoritos; array_map('intval', ...) convierte cada id en número
    if ($usuarioId) {
        $st = $bd->prepare('SELECT pelicula_id FROM favoritos WHERE usuario_id = :u');
        $st->execute([':u' => $usuarioId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    return $_SESSION['favoritos'];
}

// Progreso de todas las películas: [id => ['segundos' => 4.2, 'duracion' => 10], ...]
function progresos(PDO $bd, ?int $usuarioId): array {
    // Progreso de cada película: [id => ['segundos' => 120, 'duracion' => 600]], el más reciente primero
    if (!$usuarioId) return $_SESSION['progreso'];
    $st = $bd->prepare('SELECT pelicula_id, segundos, duracion FROM progreso WHERE usuario_id = :u ORDER BY fecha DESC');
    $st->execute([':u' => $usuarioId]);
    $lista = [];
    foreach ($st->fetchAll() as $fila) {
        $lista[(int)$fila['pelicula_id']] = ['segundos' => (float)$fila['segundos'], 'duracion' => (float)$fila['duracion']];
    }
    return $lista;
}

// Añade a una película si es favorita y su progreso (en %), para pintar el corazón y la barra
function completar(array $pelicula, array $favoritos, array $progresos): array {
    // Añade a una película lo que depende del usuario: si es favorita, en qué segundo se quedó
    // y el % visto (para la barra roja de la carátula)
    $pelicula['favorito'] = in_array($pelicula['id'], $favoritos);
    $p = $progresos[$pelicula['id']] ?? null;
    $pelicula['segundos'] = $p ? $p['segundos'] : 0;
    $pelicula['progreso'] = ($p && $p['duracion'] > 0) ? round($p['segundos'] / $p['duracion'] * 100) : 0;
    return $pelicula;
}

// Al entrar o registrarse: guardo en su cuenta los favoritos que había marcado sin entrar
function pasarFavoritosACuenta(PDO $bd, int $usuarioId): void {
    // INSERT OR IGNORE: si ya la tenía, no da error
    $st = $bd->prepare('INSERT OR IGNORE INTO favoritos (usuario_id, pelicula_id, fecha) VALUES (:u, :p, :f)');
    foreach ($_SESSION['favoritos'] as $id) {
        $st->execute([':u' => $usuarioId, ':p' => $id, ':f' => date('Y-m-d H:i:s')]);
    }
    $_SESSION['favoritos'] = [];
}

// Guarda en la sesión que ha entrado
function iniciarSesion(PDO $bd, array $usuario): void {
    session_regenerate_id(true);            // nuevo id de sesión al entrar (evita el robo de sesión)
    // Guardo en la sesión quién es, pongo a 0 los intentos fallidos y le paso sus favoritos sin cuenta
    $_SESSION['usuario_id'] = (int)$usuario['id'];
    $_SESSION['nombre'] = $usuario['nombre'];
    $_SESSION['intentos'] = 0;
    pasarFavoritosACuenta($bd, (int)$usuario['id']);
}

// Favoritos y progreso del visitante actual: los usan casi todas las acciones
$favoritos = idsFavoritos($bd, $usuarioId);
$progresos = progresos($bd, $usuarioId);

// ================================================================
//  Mejora: cuentas de usuario
// ================================================================

// ¿Hay alguien dentro? La página lo pregunta al cargar para enseñar "Entrar" o "Hola, Nombre"
if ($accion == 'sesion') {
    responder(['usuario' => $usuarioId ? ['nombre' => $_SESSION['nombre']] : null]);
}

// Crear cuenta: valido el usuario (3-20 letras, números o _), el nombre y la contraseña (mínimo 6).
// mb_strtolower lo pasa a minúsculas para que "Andres" y "andres" sean el mismo usuario
if ($accion == 'registro' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $usuario = mb_strtolower(trim($_POST['usuario'] ?? ''));
    $nombre = trim($_POST['nombre'] ?? '');
    $contrasena = $_POST['contrasena'] ?? '';
    // Validación en el servidor (la del formulario se puede saltar)
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $usuario)) responder(['ok' => false, 'error' => 'El usuario tiene que tener de 3 a 20 letras, números o _ (sin espacios ni tildes).'], 400);
    if ($nombre == '' || mb_strlen($nombre) > 40) responder(['ok' => false, 'error' => 'Escribe tu nombre (máximo 40 caracteres).'], 400);
    if (mb_strlen($contrasena) < 6) responder(['ok' => false, 'error' => 'La contraseña tiene que tener al menos 6 caracteres.'], 400);
    try {
        // La contraseña se guarda cifrada con password_hash. Si el usuario ya existe, la columna UNIQUE da error
        $st = $bd->prepare('INSERT INTO usuarios (usuario, nombre, contrasena, creado) VALUES (:u, :n, :c, :f)');
        $st->execute([':u' => $usuario, ':n' => $nombre, ':c' => password_hash($contrasena, PASSWORD_DEFAULT), ':f' => date('Y-m-d H:i:s')]);
    } catch (PDOException $e) {
        responder(['ok' => false, 'error' => 'Ese usuario ya existe. Prueba con otro.'], 400);   // UNIQUE
    }
    iniciarSesion($bd, ['id' => $bd->lastInsertId(), 'nombre' => $nombre]);
    responder(['ok' => true, 'usuario' => ['nombre' => $nombre]]);
}

if ($accion == 'entrar' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    // Igual que en ScarletRed: después de 5 fallos, un minuto de espera
    if (time() < ($_SESSION['bloqueado_hasta'] ?? 0)) responder(['ok' => false, 'error' => 'Demasiados intentos. Espera un minuto.'], 429);
    // Busco el usuario y compruebo la contraseña con password_verify. Si falla, sumo un intento
    $st = $bd->prepare('SELECT * FROM usuarios WHERE usuario = :u');
    $st->execute([':u' => mb_strtolower(trim($_POST['usuario'] ?? ''))]);
    $usuario = $st->fetch();
    if (!$usuario || !password_verify($_POST['contrasena'] ?? '', $usuario['contrasena'])) {
        $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
        if ($_SESSION['intentos'] >= 5) { $_SESSION['bloqueado_hasta'] = time() + 60; $_SESSION['intentos'] = 0; }
        responder(['ok' => false, 'error' => 'Usuario o contraseña incorrectos.'], 401);
    }
    iniciarSesion($bd, $usuario);
    responder(['ok' => true, 'usuario' => ['nombre' => $usuario['nombre']]]);
}

// Salir: vacío la sesión y la destruyo
if ($accion == 'salir' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $_SESSION = [];
    session_destroy();
    responder(['ok' => true]);
}

// ================================================================
//  Lista de géneros
// ================================================================
if ($accion == 'generos') {
    // array_column saca el género de todas las películas, array_unique quita los repetidos y sort los ordena
    $generos = array_values(array_unique(array_column($peliculas, 'genero')));
    sort($generos);
    responder($generos);
}

// ================================================================
//  Marcar o desmarcar un favorito
// ================================================================
// Si ya era favorita la quito, y si no lo era la añado ($esFavorito = cómo queda después).
// Con cuenta se guarda en la tabla favoritos; sin cuenta, en la sesión
if ($accion == 'favorito') {
    $id = (int)($_POST['id'] ?? 0);
    if (!isset($porId[$id])) responder(['ok' => false, 'error' => 'Esa película no existe'], 400);
    $esFavorito = !in_array($id, $favoritos);
    if ($usuarioId) {
        // Mejora: en la base de datos
        if ($esFavorito) {
            $st = $bd->prepare('INSERT OR IGNORE INTO favoritos (usuario_id, pelicula_id, fecha) VALUES (:u, :p, :f)');
            $st->execute([':u' => $usuarioId, ':p' => $id, ':f' => date('Y-m-d H:i:s')]);
        } else {
            $st = $bd->prepare('DELETE FROM favoritos WHERE usuario_id = :u AND pelicula_id = :p');
            $st->execute([':u' => $usuarioId, ':p' => $id]);
        }
    } else {
        // Sin cuenta: en la sesión, como antes
        if ($esFavorito) {
            $_SESSION['favoritos'][] = $id;
        } else {
            // array_diff quita el id de la lista; array_values vuelve a numerar las posiciones (0, 1, 2...)
            $_SESSION['favoritos'] = array_values(array_diff($_SESSION['favoritos'], [$id]));
        }
    }
    responder(['ok' => true, 'favorito' => $esFavorito, 'guardadoEnCuenta' => (bool)$usuarioId]);
}

// ================================================================
//  Sumar una reproducción (para el top 10)
// ================================================================
if ($accion == 'ver') {
    $id = (int)($_POST['id'] ?? 0);
    if (!isset($porId[$id])) responder(['ok' => false, 'error' => 'Esa película no existe'], 400);
    $mes = date('Y-m');
    // Mejora: una sola vista por película y mes para cada visitante (si no, abriéndola muchas veces se inflaba el top)
    if (!empty($_SESSION['contadas'][$mes][$id])) responder(['ok' => true, 'contada' => false]);
    $_SESSION['contadas'][$mes][$id] = true;
    // "UPSERT": si no existe la fila la crea con 1, y si existe le suma 1. Todo en una consulta.
    $st = $bd->prepare('INSERT INTO vistas (mes, pelicula_id, total) VALUES (:mes, :id, 1)
                        ON CONFLICT(mes, pelicula_id) DO UPDATE SET total = total + 1');
    $st->execute([':mes' => $mes, ':id' => $id]);
    responder(['ok' => true, 'contada' => true]);
}

// ================================================================
//  Mejora: guardar por dónde va ("Seguir viendo")
// ================================================================
// El navegador manda cada pocos segundos en qué segundo va del vídeo y cuánto dura
if ($accion == 'progreso' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $segundos = max(0, (float)($_POST['segundos'] ?? 0));
    $duracion = max(0, (float)($_POST['duracion'] ?? 0));
    if (!isset($porId[$id]) || $duracion <= 0) responder(['ok' => false], 400);
    // Si ya ha visto casi toda (más del 95 %) o casi nada (menos de 1 segundo), la quito de "Seguir viendo"
    // Si ya ha visto más del 95 % (la ha terminado) o no ha empezado, la quito de "Seguir viendo".
    // Si no, la guardo con un UPSERT (crea la fila o actualiza la que había)
    $quitar = $segundos / $duracion > 0.95 || $segundos < 1;
    if ($usuarioId) {
        if ($quitar) {
            $st = $bd->prepare('DELETE FROM progreso WHERE usuario_id = :u AND pelicula_id = :p');
            $st->execute([':u' => $usuarioId, ':p' => $id]);
        } else {
            $st = $bd->prepare('INSERT INTO progreso (usuario_id, pelicula_id, segundos, duracion, fecha) VALUES (:u, :p, :s, :d, :f)
                                ON CONFLICT(usuario_id, pelicula_id) DO UPDATE SET segundos = :s, duracion = :d, fecha = :f');
            $st->execute([':u' => $usuarioId, ':p' => $id, ':s' => $segundos, ':d' => $duracion, ':f' => date('Y-m-d H:i:s')]);
        }
    } else {
        unset($_SESSION['progreso'][$id]);     // lo quito y lo vuelvo a poner al principio (el más reciente primero)
        if (!$quitar) $_SESSION['progreso'] = [$id => ['segundos' => $segundos, 'duracion' => $duracion]] + $_SESSION['progreso'];
    }
    responder(['ok' => true]);
}

// ================================================================
//  Mejora: ficha de una película con otras del mismo género
// ================================================================
if ($accion == 'detalle') {
    $id = (int)($_GET['id'] ?? 0);
    if (!isset($porId[$id])) responder(['ok' => false, 'error' => 'Esa película no existe'], 404);
    $pelicula = completar($porId[$id], $favoritos, $progresos);

    // Busco las demás películas del mismo género (sin contar esta)
    $relacionadas = [];
    foreach ($peliculas as $otra) {
        if ($otra['genero'] == $pelicula['genero'] && $otra['id'] != $id) {
            $relacionadas[] = completar($otra, $favoritos, $progresos);
        }
    }
    shuffle($relacionadas);                  // mezclo para que no salgan siempre las mismas
    responder(['pelicula' => $pelicula, 'relacionadas' => array_slice($relacionadas, 0, 12)]);
}

// ================================================================
//  Datos de la portada
// ================================================================
if ($accion == 'inicio') {
    // Destacada de la semana: el número de semana elige la película, así cambia sola cada lunes
    $semana = (int)date('W');
    $destacada = completar($peliculas[($semana * 37) % count($peliculas)], $favoritos, $progresos);

    // Top 10: las más vistas del mes (o del último mes que tenga datos)
    // Título del top: "Top 10 de este mes" o, si este mes aún no tiene vistas, el nombre del último mes con datos
    $nombresMes = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                   'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $mes = $bd->query("SELECT MAX(mes) FROM vistas")->fetchColumn();
    $tituloTop = ($mes == date('Y-m')) ? 'Top 10 de este mes' : 'Top 10 de ' . ($nombresMes[(int)substr((string)$mes, 5, 2)] ?? '');
    $top10 = [];
    if ($mes) {
        // Las 10 con más vistas de ese mes, ordenadas de más a menos
        $st = $bd->prepare('SELECT pelicula_id, total FROM vistas WHERE mes = :mes ORDER BY total DESC LIMIT 10');
        $st->execute([':mes' => $mes]);
        foreach ($st->fetchAll() as $fila) {
            if (!isset($porId[$fila['pelicula_id']])) continue;
            $pelicula = completar($porId[$fila['pelicula_id']], $favoritos, $progresos);
            $pelicula['vistas'] = (int)$fila['total'];
            $top10[] = $pelicula;
        }
    }

    // Mejora: "Seguir viendo" (las que ha empezado y no ha terminado, la más reciente primero)
    // "Seguir viendo": las películas que tienen progreso guardado (como mucho 12)
    $seguirViendo = [];
    foreach (array_keys($progresos) as $id) {
        if (isset($porId[$id])) $seguirViendo[] = completar($porId[$id], $favoritos, $progresos);
    }

    responder([
        'destacada' => $destacada,
        'tituloTop' => $tituloTop,
        'top10' => $top10,
        'seguirViendo' => array_slice($seguirViendo, 0, 12),
    ]);
}

// ================================================================
//  Listado de películas (rejilla con scroll infinito)
// ================================================================
// multiplicador = número de "página" del scroll infinito (0 = las 10 primeras, 1 = de la 11 a la 20...)
$multiplicador = max(0, (int)($_GET['multiplicador'] ?? 0));
$buscar = trim($_GET['buscar'] ?? '');
$genero = $_GET['genero'] ?? '';
$soloFavoritos = ($_GET['solo'] ?? '') == 'favoritos';

// Me quedo con las que cumplen el buscador (mb_stripos busca sin importar mayúsculas),
// el género y "solo favoritos"; continue salta a la siguiente película
$filtradas = [];
foreach ($peliculas as $pelicula) {
    if ($buscar != '' && mb_stripos($pelicula['titulo'], $buscar) === false) continue;
    if ($genero != '' && $pelicula['genero'] != $genero) continue;
    if ($soloFavoritos && !in_array($pelicula['id'], $favoritos)) continue;
    $filtradas[] = completar($pelicula, $favoritos, $progresos);
}

// Devuelvo 10 películas a partir de la posición multiplicador × 10, el total y si quedan más
responder([
    'total' => count($filtradas),
    'hayMas' => ($multiplicador + 1) * 10 < count($filtradas),
    'peliculas' => array_slice($filtradas, $multiplicador * 10, 10),
]);
