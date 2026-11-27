<?php
/*
 * iconos.php: dibuja el icono del estado del cielo en SVG.
 * Mejora: antes solo salía el texto ("Poco nuboso"); ahora sale un dibujo.
 *
 * AEMET manda un código en cada <estado_cielo>, por ejemplo "11" (despejado) o "12n".
 * La "n" del final significa que es de noche (entonces pinto luna en vez de sol).
 * Códigos que uso (los he sacado de la leyenda de aemet.es):
 *   11 despejado · 12 y 17 poco nuboso · 13 y 14 intervalos nubosos · 15 y 16 cubierto
 *   23-26 y 43-46 lluvia · 33-36 y 71-74 nieve · 51-54 y 61-64 tormenta · 81-83 niebla
 */

// Devuelve el código SVG del icono. $codigo = "11", "12n"...  $descripcion sale al pasar el ratón
function iconoCielo($codigo, $descripcion = '', $tamano = 40) {
    $codigo = trim((string)$codigo);
    $noche = substr($codigo, -1) == 'n';     // ¿termina en "n"? -> es de noche
    $numero = (int)$codigo;                  // "12n" -> 12 (int se queda con los números del principio)

    // Piezas del dibujo (todas en un espacio de 64 x 64)
    // Cada pieza es un trozo de SVG: circle (círculo), line (línea), path (forma libre:
    // M = moverse, A = arco, H = línea horizontal, Z = cerrar) y polygon (polígono con sus puntos)
    $sol = '<circle cx="32" cy="32" r="11" fill="#f4b400"/>'
         . '<g stroke="#f4b400" stroke-width="3" stroke-linecap="round">'
         . '<line x1="32" y1="8" x2="32" y2="14"/><line x1="32" y1="50" x2="32" y2="56"/>'
         . '<line x1="8" y1="32" x2="14" y2="32"/><line x1="50" y1="32" x2="56" y2="32"/>'
         . '<line x1="15" y1="15" x2="19" y2="19"/><line x1="45" y1="45" x2="49" y2="49"/>'
         . '<line x1="15" y1="49" x2="19" y2="45"/><line x1="45" y1="19" x2="49" y2="15"/></g>';
    $luna = '<path d="M38 12 A20 20 0 1 0 52 42 A16 16 0 1 1 38 12 Z" fill="#9fb3c8"/>';
    $solPequeno = $noche
        ? '<path d="M24 8 A13 13 0 1 0 33 28 A10 10 0 1 1 24 8 Z" fill="#9fb3c8"/>'   // lunita detrás de la nube
        : '<circle cx="22" cy="22" r="10" fill="#f4b400"/>';                          // solecito detrás de la nube
    $nube = '<path d="M18 48 H46 A10 10 0 0 0 46 28 A14 14 0 0 0 19 25 A11 11 0 0 0 18 48 Z" fill="#dfe6eb" stroke="#90a4ae" stroke-width="2"/>';
    $nubeOscura = '<path d="M18 44 H46 A10 10 0 0 0 46 24 A14 14 0 0 0 19 21 A11 11 0 0 0 18 44 Z" fill="#b0bec5" stroke="#78909c" stroke-width="2"/>';
    $gotas = '<g stroke="#1d6fb8" stroke-width="3" stroke-linecap="round">'
           . '<line x1="22" y1="50" x2="19" y2="58"/><line x1="32" y1="50" x2="29" y2="58"/><line x1="42" y1="50" x2="39" y2="58"/></g>';
    $copos = '<g fill="#5c9ad6"><circle cx="22" cy="54" r="3"/><circle cx="32" cy="58" r="3"/><circle cx="42" cy="54" r="3"/></g>';
    $rayo = '<polygon points="33,44 25,56 31,56 27,64 41,50 34,50 38,44" fill="#f4b400"/>';
    $niebla = '<g stroke="#90a4ae" stroke-width="4" stroke-linecap="round">'
            . '<line x1="12" y1="24" x2="52" y2="24"/><line x1="8" y1="34" x2="48" y2="34"/><line x1="16" y1="44" x2="56" y2="44"/></g>';

    // Elijo el dibujo según el código
    if ($numero == 11) {
        $dibujo = $noche ? $luna : $sol;
    } elseif ($numero == 12 || $numero == 17 || $numero == 13 || $numero == 14) {
        $dibujo = $solPequeno . $nube;                 // nubes con claros
    } elseif ($numero == 15 || $numero == 16) {
        $dibujo = $nube;                               // cubierto
    } elseif (($numero >= 23 && $numero <= 26) || ($numero >= 43 && $numero <= 46)) {
        $dibujo = $nubeOscura . $gotas;                // lluvia
    } elseif (($numero >= 33 && $numero <= 36) || ($numero >= 71 && $numero <= 74)) {
        $dibujo = $nubeOscura . $copos;                // nieve
    } elseif (($numero >= 51 && $numero <= 54) || ($numero >= 61 && $numero <= 64)) {
        $dibujo = $nubeOscura . $rayo;                 // tormenta
    } elseif ($numero >= 81 && $numero <= 83) {
        $dibujo = $niebla;                             // niebla o bruma
    } else {
        $dibujo = $nube;                               // código que no conozco: pinto una nube
    }

    // <title> hace que salga la descripción al pasar el ratón (y ayuda a los lectores de pantalla)
    return '<svg class="icono-cielo" width="' . $tamano . '" height="' . $tamano . '" viewBox="0 0 64 64" role="img">'
         . '<title>' . htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8') . '</title>'
         . $dibujo . '</svg>';
}
