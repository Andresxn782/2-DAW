<?php
/*
 * servidor.php del catálogo de películas. Lee repositorio/titulos.json y devuelve
 * las películas de 10 en 10 en formato JSON.
 *
 * Mejoras que he añadido:
 *  - Compruebo el parámetro multiplicador con (int). Antes, si no llegaba, PHP daba un aviso.
 *  - Envío la cabecera de JSON.
 *  - Búsqueda por título y filtro por género hechos en el servidor.
 *  - Lista de géneros para rellenar el desplegable.
 *  - Favoritos guardados en la sesión.
 *  - Le digo al navegador si quedan más películas (hayMas) para que pare el scroll infinito.
 *  - Si no se puede leer el JSON, devuelvo un error en vez de romperse.
 *  - Mejora visual (tipo Netflix): película destacada de la semana, top 10 de las más
 *    vistas del mes y contador de reproducciones guardado en vistas.json.
 */
session_start();                              // la sesión guarda los favoritos de cada visitante
date_default_timezone_set('Europe/Madrid');   // para que el mes y la semana sean los de España
header('Content-Type: application/json; charset=utf-8');   // todas las respuestas son JSON

$json = file_get_contents('repositorio/titulos.json');    // leo el catálogo (texto en formato JSON)
$datos = json_decode($json, true);                        // lo paso a array de PHP (true = array asociativo)
if (!$datos) {                                            // si no se ha podido leer...
    http_response_code(500);                              // ...error 500 en vez de romperse
    echo json_encode(['ok' => false, 'error' => 'No se ha podido leer el catálogo']);
    exit();
}
$peliculas = $datos['peliculas'];                         // array con las 500 películas (id, titulo, genero, anio, imagen, descripcion)

// Los favoritos son una lista de ids guardada en la sesión
if (!isset($_SESSION['favoritos'])) {
    $_SESSION['favoritos'] = [];
}

$accion = $_GET['accion'] ?? 'listar';    // qué me piden: generos, favorito, ver, inicio o listar (por defecto)

// ---------- Mejora: lista de géneros ----------
if ($accion == 'generos') {
    $generos = [];
    foreach ($peliculas as $pelicula) {    // recorro todas las películas
        $genero = $pelicula['genero'];
        if (!in_array($genero, $generos)) {
            $generos[] = $genero;          // lo añado solo si no estaba ya
        }
    }
    sort($generos);                        // los ordeno alfabéticamente
    echo json_encode($generos);            // ["Acción", "Animación", ...]
    exit();                                // termino: no hace falta seguir
}

// ---------- Mejora: marcar o desmarcar un favorito ----------
if ($accion == 'favorito') {
    $id = (int)($_POST['id'] ?? 0);                           // id de la película, siempre como número
    $posicion = array_search($id, $_SESSION['favoritos']);   // false si no está en la lista
    if ($posicion === false) {
        $_SESSION['favoritos'][] = $id;                       // no estaba: lo añado
        $esFavorito = true;
    } else {
        unset($_SESSION['favoritos'][$posicion]);             // ya estaba: lo quito
        $esFavorito = false;
    }
    echo json_encode(['ok' => true, 'favorito' => $esFavorito]);   // le digo al navegador cómo ha quedado
    exit();
}

// Lee el archivo vistas.json, donde guardo cuántas veces se ha visto cada película cada mes.
// Tiene esta forma: {"2026-11": {"12": 340, "87": 512}, ...}  (mes -> id de película -> veces vista)
function leerVistas() {
    if (!file_exists('vistas.json')) {     // si todavía no existe el archivo, no hay vistas
        return [];
    }
    $vistas = json_decode(file_get_contents('vistas.json'), true);
    if (!is_array($vistas)) {              // si el archivo está mal, hago como si estuviera vacío
        return [];
    }
    return $vistas;
}

// ---------- Mejora visual: sumar una reproducción ----------
// El navegador me llama cada vez que alguien abre una película
if ($accion == 'ver') {
    $id = (int)($_POST['id'] ?? 0);
    if (!in_array($id, array_column($peliculas, 'id'))) {      // compruebo que la película existe
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Esa película no existe']);
        exit();
    }
    $vistas = leerVistas();
    $mes = date('Y-m');                                         // por ejemplo "2026-11"
    if (!isset($vistas[$mes])) {
        $vistas[$mes] = [];                                     // primer vídeo visto este mes: creo el mes
    }
    $vistas[$mes][$id] = ($vistas[$mes][$id] ?? 0) + 1;         // le sumo una vista
    // JSON_FORCE_OBJECT para que los ids se guarden siempre como {"id": vistas}
    file_put_contents('vistas.json', json_encode($vistas, JSON_FORCE_OBJECT));
    echo json_encode(['ok' => true]);
    exit();
}

// ---------- Mejora visual: datos de la portada ----------
if ($accion == 'inicio') {

    // Destacada de la semana: uso el número de semana del año (date('W')) para elegir
    // una película, así cambia sola cada lunes. Multiplico por 37 para que no salgan seguidas.
    $semana = (int)date('W');
    $destacada = $peliculas[($semana * 37) % count($peliculas)];
    $destacada['favorito'] = in_array($destacada['id'], $_SESSION['favoritos']);

    // Top 10 del mes: las películas con más vistas en vistas.json
    $vistas = leerVistas();
    $nombresMes = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                   'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $mes = date('Y-m');
    $tituloTop = 'Top 10 de este mes';
    if (!isset($vistas[$mes]) && count($vistas) > 0) {
        // Si este mes todavía no se ha visto nada, enseño el último mes que tenga datos
        $meses = array_keys($vistas);
        sort($meses);
        $mes = end($meses);
        $tituloTop = 'Top 10 de ' . $nombresMes[(int)substr($mes, 5, 2)];
    }

    $top10 = [];
    if (isset($vistas[$mes])) {
        $contador = $vistas[$mes];
        arsort($contador);                      // ordeno de más vistas a menos (arsort mantiene el id)
        foreach ($contador as $id => $numero) {
            foreach ($peliculas as $pelicula) {
                if ($pelicula['id'] == $id) {
                    $pelicula['vistas'] = $numero;
                    $pelicula['favorito'] = in_array($pelicula['id'], $_SESSION['favoritos']);
                    $top10[] = $pelicula;
                }
            }
            if (count($top10) == 10) {
                break;                          // con 10 tengo suficiente
            }
        }
    }

    echo json_encode([
        'destacada' => $destacada,
        'tituloTop' => $tituloTop,
        'top10' => $top10,
    ]);
    exit();
}

// ---------- Listado de películas ----------
$multiplicador = (int)($_GET['multiplicador'] ?? 0);   // Mejora: siempre un número (0 = primeras 10, 1 = siguientes 10...)
if ($multiplicador < 0) $multiplicador = 0;            // nunca negativo
$buscar = trim($_GET['buscar'] ?? '');                 // texto del buscador
$genero = $_GET['genero'] ?? '';                       // género elegido ('' = todos)
$soloFavoritos = ($_GET['solo'] ?? '') == 'favoritos'; // true si se ha pulsado "Mis favoritos"

// Mejora: me quedo solo con las películas que cumplen los filtros
$filtradas = [];
foreach ($peliculas as $pelicula) {
    // mb_stripos busca sin distinguir mayúsculas y minúsculas
    // continue = me salto esta película y paso a la siguiente
    if ($buscar != '' && mb_stripos($pelicula['titulo'], $buscar) === false) continue;   // el título no contiene lo buscado
    if ($genero != '' && $pelicula['genero'] != $genero) continue;                       // no es del género elegido
    if ($soloFavoritos && !in_array($pelicula['id'], $_SESSION['favoritos'])) continue;  // no es favorita

    // Añado si es favorita para pintar el corazón lleno o vacío
    $pelicula['favorito'] = in_array($pelicula['id'], $_SESSION['favoritos']);
    $filtradas[] = $pelicula;              // ha pasado los filtros: me la quedo
}

// Corto las 10 que tocan, igual que en el original
$trozo = array_slice($filtradas, $multiplicador * 10, 10);   // desde la posición multiplicador*10, 10 películas

echo json_encode([
    'total' => count($filtradas),          // cuántas cumplen los filtros en total
    'hayMas' => ($multiplicador + 1) * 10 < count($filtradas),   // Mejora: ¿quedan más?
    'peliculas' => $trozo,                 // las 10 (o menos) de este trozo
]);
