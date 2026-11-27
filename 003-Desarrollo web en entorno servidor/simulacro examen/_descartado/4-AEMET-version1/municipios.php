<?php
/*
 * municipios.php: devuelve en JSON los municipios que contienen el texto escrito.
 * Ejemplo: municipios.php?clave=xativa
 *
 * Es el ejercicio "004-busqueda con filtro.php" mejorado:
 *  - Antes $_GET['clave'] se pegaba dentro del SQL (inyección SQL). Ahora no entra en el SQL.
 *  - Busca sin tener en cuenta tildes ni mayúsculas ("xativa" encuentra "Xàtiva").
 *  - Devuelve JSON en vez de texto separado por comas.
 *  - Devuelve como mucho 15 resultados, con el código de 5 cifras que usa AEMET.
 */
header('Content-Type: application/json; charset=utf-8');   // la respuesta es JSON

$clave = trim($_GET['clave'] ?? '');   // lo que ha escrito el usuario
if (mb_strlen($clave) < 2) {            // con menos de 2 letras saldrían demasiados
    echo '[]';                          // devuelvo una lista vacía
    exit();
}

$provincias = require 'provincias.php';   // array código => nombre de la provincia

// Pasa el texto a minúsculas y le quita las tildes para poder comparar
function normaliza($texto) {
    $texto = mb_strtolower($texto, 'UTF-8');   // a minúsculas (mb_ para que funcione con letras con tilde)
    return strtr($texto, [                     // strtr cambia cada letra de la izquierda por la de la derecha
        'á' => 'a', 'à' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u',
        'ñ' => 'n', 'ç' => 'c', '·' => '',
    ]);
}

$db = new PDO('sqlite:municipios.db');   // base de datos de municipios del INE
$buscado = normaliza($clave);            // lo que busco, sin tildes y en minúsculas
$resultado = [];                         // aquí guardo los municipios que coinciden

// SQLite no ignora las tildes con LIKE, así que recorro los municipios y comparo en PHP
foreach ($db->query('SELECT CPRO, CMUN, NOMBRE FROM diccionario26 ORDER BY NOMBRE') as $fila) {
    // CPRO = código de provincia, CMUN = código de municipio, NOMBRE = nombre
    if (str_contains(normaliza($fila['NOMBRE']), $buscado)) {   // ¿el nombre contiene lo buscado?
        $resultado[] = [
            // sprintf rellena con ceros: provincia 2 cifras + municipio 3 cifras -> "46250"
            'codigo' => sprintf('%02d%03d', $fila['CPRO'], $fila['CMUN']),
            'nombre' => $fila['NOMBRE'],                            // el nombre con sus tildes
            'provincia' => $provincias[(int)$fila['CPRO']] ?? '',   // nombre de la provincia
        ];
        if (count($resultado) == 15) {   // como mucho 15 sugerencias
            break;                       // salgo del foreach
        }
    }
}

echo json_encode($resultado);   // [{"codigo":"46145","nombre":"Xàtiva","provincia":"Valencia/València"}, ...]
