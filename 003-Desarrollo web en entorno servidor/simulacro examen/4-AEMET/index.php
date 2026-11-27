<?php
/*
 * Predicción del tiempo con el servicio web de AEMET.
 * Descargo el XML con cURL, lo leo con SimpleXML y dibujo la gráfica en SVG con PHP.
 *
 * Mejoras que he añadido:
 *  - Se puede elegir el municipio (antes estaba fijo el 46250, València).
 *    Uso la base de datos municipios.db del ejercicio del datalist.
 *  - Caché: guardo el XML en la carpeta cache/ y durante 30 minutos no lo vuelvo a pedir.
 *  - Control de errores: si AEMET no responde uso la última copia guardada
 *    (o un XML de ejemplo de València) y enseño un aviso.
 *  - Arreglada una división entre cero si solo llega un día.
 *  - Barras con la probabilidad de lluvia, leyenda y una tabla con el cielo y el viento.
 *  - (2ª ronda) Últimos municipios consultados guardados en una cookie.
 *  - (2ª ronda) Predicción por horas de las próximas 24 horas (otro XML de AEMET).
 *  - (2ª ronda) Iconos del cielo dibujados en SVG (iconos.php).
 *  - (2ª ronda) Aviso de lluvia si la probabilidad pasa del 60 %.
 *  - (2ª ronda) Limpieza automática de la caché: borro los XML de más de 7 días.
 */

date_default_timezone_set('Europe/Madrid');   // fechas y horas de España

$provincias = require 'provincias.php';   // array con los nombres de las provincias
require 'iconos.php';                     // Mejora: función iconoCielo() que dibuja el cielo en SVG
$avisos = [];                             // aquí guardo los avisos que enseño arriba

// ---------- Mejora: municipio elegido ----------
// Del buscador llega algo como "46145 - Xàtiva (Valencia/València)". Me quedo con las 5 primeras cifras.
$codigo = substr(trim($_GET['municipio'] ?? '46250'), 0, 5);   // si no llega nada, València (46250)

// Compruebo que son 5 números y que el municipio existe en la base de datos
$nombreMunicipio = '';
if (strlen($codigo) == 5 && ctype_digit($codigo)) {   // ctype_digit = solo tiene números
    $db = new PDO('sqlite:municipios.db');
    $consulta = $db->prepare('SELECT NOMBRE FROM diccionario26 WHERE CPRO = :provincia AND CMUN = :municipio');
    $consulta->execute([
        ':provincia' => (int)substr($codigo, 0, 2),   // "46"  -> 46
        ':municipio' => (int)substr($codigo, 2, 3),   // "250" -> 250
    ]);
    $nombreMunicipio = (string)$consulta->fetchColumn();   // nombre del municipio, o '' si no existe
}
if ($nombreMunicipio == '') {                  // no existe o el código estaba mal
    if (isset($_GET['municipio'])) {           // solo aviso si el usuario había buscado algo
        $avisos[] = 'No he encontrado ese municipio. Enseño la predicción de València.';
    }
    $codigo = '46250';                         // vuelvo a València
    $nombreMunicipio = 'València';
}
$nombreProvincia = $provincias[(int)substr($codigo, 0, 2)] ?? '';

// ---------- Mejora: últimos municipios consultados (cookie) ----------
// En la cookie guardo un JSON con los 5 últimos: [{"codigo":"46145","nombre":"Xàtiva"}, ...]
$recientes = json_decode($_COOKIE['recientes'] ?? '[]', true);   // true = arrays en vez de objetos
if (!is_array($recientes)) {           // la cookie la puede tocar el usuario: si no es un array, empiezo de cero
    $recientes = [];
}

// Pongo el municipio actual el primero y quito los repetidos y los que no tengan un código válido
$nuevos = [['codigo' => $codigo, 'nombre' => $nombreMunicipio]];
foreach ($recientes as $r) {
    if (!isset($r['codigo'], $r['nombre'])) continue;                        // le falta algún dato
    if (strlen($r['codigo']) != 5 || !ctype_digit($r['codigo'])) continue;  // código raro
    if ($r['codigo'] == $codigo) continue;                                  // ya está el primero
    $nuevos[] = ['codigo' => $r['codigo'], 'nombre' => (string)$r['nombre']];
    if (count($nuevos) == 5) break;                                         // como mucho 5
}
$recientes = $nuevos;

// setcookie tiene que ir antes de pintar nada de HTML. Dura 30 días
setcookie('recientes', json_encode($recientes), time() + 30 * 24 * 60 * 60);

// ---------- Mejora: caché y control de errores ----------
if (!is_dir('cache')) {                        // si no existe la carpeta cache, la creo
    mkdir('cache');
}

// Mejora: limpieza de la caché. Cada municipio que se consulta deja sus XML en cache/.
// Si no los borro, la carpeta crece sin parar. Una predicción de hace más de 7 días ya no sirve.
foreach (glob('cache/*.xml') as $archivoViejo) {          // glob = lista de archivos que cumplen el patrón
    if (time() - filemtime($archivoViejo) > 7 * 24 * 60 * 60) {
        unlink($archivoViejo);                             // unlink = borrar el archivo
    }
}

// Ahora descargo dos XML (el diario y el de horas), así que he pasado la caché a una función
// para no repetir el código. Devuelve el texto del XML o false, y añade los avisos a $avisos.
function descargaXml($url, $archivoCache, $ejemplo, &$avisos) {   // & = la función puede cambiar $avisos
    // filemtime = cuándo se guardó el archivo (en segundos). 30 * 60 = 30 minutos
    if (file_exists($archivoCache) && time() - filemtime($archivoCache) < 30 * 60) {
        return file_get_contents($archivoCache);   // la copia es reciente: no llamo a AEMET
    }

    // Pido el XML a AEMET con cURL
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);  // que devuelva el contenido en vez de imprimirlo
    curl_setopt($curl, CURLOPT_TIMEOUT, 10);           // como mucho espero 10 segundos
    $respuesta = curl_exec($curl);                     // hago la petición (false si falla)
    $codigoHttp = curl_getinfo($curl, CURLINFO_HTTP_CODE);   // 200 = bien
    curl_close($curl);                                 // cierro la conexión

    if ($respuesta !== false && $codigoHttp == 200) {
        file_put_contents($archivoCache, $respuesta);   // ha ido bien: guardo la copia
        return $respuesta;
    }
    if (file_exists($archivoCache)) {
        // AEMET no responde pero tengo una copia antigua
        $avisos[] = 'AEMET no responde. Enseño la última predicción guardada ('
                  . date('d/m/Y H:i', filemtime($archivoCache)) . ').';
        return file_get_contents($archivoCache);
    }
    if ($ejemplo != '' && file_exists($ejemplo)) {
        // Último recurso: el XML de ejemplo de València que viene con el proyecto
        $avisos[] = 'AEMET no responde. Enseño datos de ejemplo guardados en el proyecto.';
        return file_get_contents($ejemplo);
    }
    $avisos[] = 'No se ha podido descargar la predicción de AEMET. Inténtalo más tarde.';
    return false;                                      // no tengo ningún dato
}

$esValencia = ($codigo == '46250');            // solo tengo XML de ejemplo de València

// Predicción por días (la de siempre)
$respuesta = descargaXml(
    'https://www.aemet.es/xml/municipios/localidad_' . $codigo . '.xml',
    'cache/prediccion_' . $codigo . '.xml',
    $esValencia ? 'prediccion.xml' : '',
    $avisos
);

// Mejora: predicción por horas. AEMET la publica en otra dirección (municipios_h)
$avisosHoras = [];                             // sus avisos los guardo aparte para no repetir el mismo dos veces
$respuestaHoras = descargaXml(
    'https://www.aemet.es/xml/municipios_h/localidad_h_' . $codigo . '.xml',
    'cache/horas_' . $codigo . '.xml',
    $esValencia ? 'prediccion_horas.xml' : '',
    $avisosHoras
);

// Si el XML está mal, simplexml_load_string devuelve false (la @ evita los warnings)
$xml = false;
if ($respuesta !== false) {
    $xml = @simplexml_load_string($respuesta);   // convierto el texto en un objeto para recorrerlo
    if ($xml === false) {
        $avisos[] = 'El XML recibido no es válido.';
    }
}

// ---------- Saco los datos de cada día ----------
$dias = [];                                    // un elemento por día con lo que voy a pintar
if ($xml !== false) {
    foreach ($xml->prediccion->dia as $dia) {  // recorro cada <dia fecha="..."> del XML

        // Mejora: probabilidad de lluvia. Me quedo con la del día entero (00-24) o, si no hay, con la primera que tenga valor
        $lluvia = null;
        foreach ($dia->prob_precipitacion as $p) {     // hay una por periodo: 00-24, 00-12, 12-24...
            if ((string)$p == '') continue;             // periodo sin dato: lo salto
            if ($lluvia === null) $lluvia = (int)$p;    // me guardo la primera que tenga valor
            // $p['periodo'] lee el atributo periodo de la etiqueta
            if ((string)$p['periodo'] == '00-24' || (string)$p['periodo'] == '') {
                $lluvia = (int)$p;
                break;
            }
        }

        // Mejora: estado del cielo (la primera descripción que haya)
        $cielo = '';
        $codigoCielo = '';                             // Mejora: el código ("11", "12n"...) para el icono
        foreach ($dia->estado_cielo as $e) {           // <estado_cielo descripcion="Despejado">11</estado_cielo>
            if ((string)$e['descripcion'] != '') {
                $cielo = (string)$e['descripcion'];
                $codigoCielo = (string)$e;             // el texto de la etiqueta es el código
                break;
            }
        }

        // Mejora: viento (el primero que tenga velocidad). Dirección "C" o velocidad 0 es calma
        $viento = '—';
        foreach ($dia->viento as $v) {                 // <viento><direccion>O</direccion><velocidad>15</velocidad></viento>
            if ((string)$v->velocidad == '') continue;  // sin velocidad: paso al siguiente periodo
            if ((int)$v->velocidad == 0 || (string)$v->direccion == 'C') {
                $viento = 'Calma';
            } else {
                $viento = $v->direccion . ' ' . (int)$v->velocidad . ' km/h';
            }
            break;                                      // con el primero me basta
        }

        // Guardo los datos del día
        $dias[] = [
            'fecha'  => (string)$dia['fecha'],                 // atributo fecha, por ejemplo "2026-10-07"
            'maxima' => (int)$dia->temperatura->maxima,        // <temperatura><maxima>28</maxima>
            'minima' => (int)$dia->temperatura->minima,
            'lluvia' => $lluvia,
            'cielo'  => $cielo,
            'codigoCielo' => $codigoCielo,
            'viento' => $viento,
        ];
    }
}

// ---------- Mejora: predicción por horas ----------
// En este XML cada dato lleva la hora en el atributo periodo:
//   <temperatura periodo="14">17</temperatura>   <estado_cielo periodo="14" descripcion="Despejado">11</estado_cielo>
// La probabilidad de lluvia va por tramos de 6 horas: periodo="1319" = de las 13 a las 19.

// Busca en una lista de etiquetas la que tiene ese periodo (por ejemplo la temperatura de las "14")
function buscaPeriodo($etiquetas, $periodo) {
    foreach ($etiquetas as $etiqueta) {
        if ((string)$etiqueta['periodo'] == $periodo) {
            return $etiqueta;
        }
    }
    return null;                                   // no está
}

// Probabilidad de lluvia de una hora: busco el tramo que la contiene
function probabilidadDeHora($etiquetas, $hora) {
    foreach ($etiquetas as $etiqueta) {
        $desde = (int)substr($etiqueta['periodo'], 0, 2);   // "1319" -> 13
        $hasta = (int)substr($etiqueta['periodo'], 2, 2);   // "1319" -> 19
        if ($desde < $hasta) {
            $dentro = ($hora >= $desde && $hora < $hasta);
        } else {                                            // tramo que pasa de medianoche: "1901" = 19 a 01
            $dentro = ($hora >= $desde || $hora < $hasta);
        }
        if ($dentro && (string)$etiqueta != '') {
            return (int)$etiqueta;
        }
    }
    return null;
}

$horas = [];                                       // todas las horas que trae el XML
if ($respuestaHoras !== false) {
    $xmlHoras = @simplexml_load_string($respuestaHoras);
    if ($xmlHoras !== false) {
        foreach ($xmlHoras->prediccion->dia as $dia) {
            $fecha = (string)$dia['fecha'];
            foreach ($dia->temperatura as $t) {    // recorro las horas que tienen temperatura
                $periodo = (string)$t['periodo'];  // "14"
                $cielo = buscaPeriodo($dia->estado_cielo, $periodo);
                $lluviaMm = buscaPeriodo($dia->precipitacion, $periodo);
                $viento = buscaPeriodo($dia->viento, $periodo);
                $horas[] = [
                    'marca'  => strtotime($fecha . ' ' . $periodo . ':00'),   // fecha y hora en segundos
                    'temperatura' => (int)$t,
                    'cielo'  => $cielo ? (string)$cielo['descripcion'] : '',
                    'codigoCielo' => $cielo ? (string)$cielo : '',
                    'lluviaMm' => $lluviaMm ? (string)$lluviaMm : '',        // puede ser "Ip" (inapreciable)
                    'probabilidad' => probabilidadDeHora($dia->prob_precipitacion, (int)$periodo),
                    'viento' => $viento ? (int)$viento->velocidad : null,
                ];
            }
        }
    }
}

// Me quedo con las próximas 24 horas (desde la hora en punto actual)
$proximas = [];
foreach ($horas as $hora) {
    if ($hora['marca'] >= strtotime(date('Y-m-d H:00')) && count($proximas) < 24) {
        $proximas[] = $hora;
    }
}
// Si el XML es antiguo (por ejemplo el de ejemplo) no habrá horas futuras: enseño las primeras 24
if (count($proximas) == 0) {
    $proximas = array_slice($horas, 0, 24);
}

// ---------- Mejora: aviso de lluvia ----------
// Si algún día o alguna de las próximas horas pasa del 60 %, lo digo arriba del todo
$diasLluvia = [];
foreach ($dias as $d) {
    if ($d['lluvia'] !== null && $d['lluvia'] > 60) {
        $diasLluvia[] = nombreDia($d['fecha']) . ' (' . $d['lluvia'] . ' %)';
    }
}
$lluviaPronto = null;                              // primera hora de las próximas 24 con más del 60 %
foreach ($proximas as $hora) {
    if ($hora['probabilidad'] !== null && $hora['probabilidad'] > 60) {
        $lluviaPronto = $hora;
        break;
    }
}

// Mejora: día de la semana en español, por ejemplo "Mié 07/10"
function nombreDia($fecha) {
    $nombres = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];   // date('w') da 0 para el domingo, 1 para el lunes...
    $marca = strtotime($fecha);                                     // "2026-10-07" -> segundos desde 1970
    return $nombres[date('w', $marca)] . ' ' . date('d/m', $marca);
}

// Para escapar los textos antes de pintarlos
function h($texto) {
    return htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');   // evita que se pueda meter HTML (XSS)
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Temperaturas AEMET · <?= h($nombreMunicipio) ?></title>

<style>

/* Letra Arial y fondo gris claro */
body{
    font-family:Arial, sans-serif;
    background:#f5f5f5;
}

/* Tarjeta blanca de 900px centrada (margin auto) */
main{
    max-width:900px;     /* Mejora: max-width en vez de width para que quepa en pantallas pequeñas */
    margin:40px auto;
    background:white;
    padding:30px;
    border-radius:10px;
}

/* Título sin margen por debajo */
h1{
    margin-bottom:0;
}

/* Municipio y provincia en gris, debajo del título */
.subtitulo{
    margin-top:4px;
    color:#777;
}

/* Mejora: buscador de municipio */
form{
    display:flex;
    gap:8px;
    margin-bottom:20px;
}

/* El buscador ocupa todo el espacio que deja el botón (flex:1) */
form input{
    flex:1;
    padding:10px;
    border:1px solid #ccc;
    border-radius:6px;
}

/* Botón azul */
/* Botón azul del buscador */
form button{
    padding:10px 18px;
    border:0;
    border-radius:6px;
    background:#1d6fb8;
    color:white;
    cursor:pointer;
}

/* Mejora: avisos amarillos */
.aviso{
    background:#fff4ce;
    border-left:4px solid #e0a800;
    padding:10px;
    margin-bottom:12px;
}

/* La gráfica ocupa todo el ancho y mantiene su proporción.
   Mejora: antes era "svg{...}" y afectaba también a los iconos del cielo; ahora solo a la gráfica */
.grafica{
    width:100%;
    height:auto;
    border:1px solid #ddd;
}

/* Línea de máximas: roja, sin relleno */
.maxima{
    fill:none;
    stroke:red;
    stroke-width:3;
}

/* Línea de mínimas: azul, sin relleno */
.minima{
    fill:none;
    stroke:blue;
    stroke-width:3;
}

/* Mejora: barras de lluvia */
.lluvia{
    fill:#8ecae6;
    opacity:0.55;
}

/* Textos de la gráfica (en SVG el color del texto se pone con fill) */
text{
    font-size:12px;
    fill:#555;
}

/* Mejora: tabla con el detalle de cada día */
table{
    width:100%;
    border-collapse:collapse;
    margin-top:20px;
}

/* Celdas de la tabla centradas con una línea debajo */
th, td{
    padding:8px;
    border-bottom:1px solid #eee;
    text-align:center;
}

/* Mejora: icono del cielo alineado con el texto */
.icono-cielo{
    vertical-align:middle;
}

/* Mejora: últimos municipios consultados, como "pastillas" */
.recientes{
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:6px;
    margin:-8px 0 18px;
    font-size:13px;
    color:#777;
}

/* Cada municipio reciente es un enlace con forma de pastilla */
.recientes a{
    padding:4px 10px;
    border:1px solid #cfdcea;
    border-radius:20px;
    color:#1d6fb8;
    text-decoration:none;
}

.recientes a:hover{
    background:#eef4fb;
}

/* El municipio que se está viendo, marcado */
.recientes a.actual{
    background:#1d6fb8;
    border-color:#1d6fb8;
    color:white;
}

/* Mejora: aviso de lluvia en azul, con icono */
.aviso-lluvia{
    display:flex;
    align-items:center;
    gap:12px;
    background:#e6f1fb;
    border-left:4px solid #1d6fb8;
    padding:8px 12px;
    margin-bottom:12px;
}

/* Mejora: predicción por horas. Una fila que se desplaza en horizontal */
.horas{
    display:flex;
    gap:6px;
    overflow-x:auto;      /* si no caben las 24 horas, sale una barra para desplazarse */
    padding-bottom:8px;
}

.hora{
    min-width:66px;
    padding:8px 4px;
    border:1px solid #eee;
    border-radius:8px;
    text-align:center;
    font-size:12px;
    color:#555;
}

/* La temperatura de cada hora, más grande */
.hora strong{
    display:block;
    font-size:16px;
    color:#222;
}

/* Las horas con mucha probabilidad de lluvia se pintan de azul */
.hora.mojada{
    background:#e6f1fb;
    border-color:#b5d3ef;
}

/* Separador cuando cambia el día */
.cambio-dia{
    writing-mode:vertical-rl;     /* texto en vertical */
    transform:rotate(180deg);
    font-size:11px;
    color:#999;
    text-transform:uppercase;
    letter-spacing:1px;
}

/* Texto pequeño en gris (por ejemplo, avisos de la predicción por horas) */
.nota{
    font-size:12px;
    color:#888;
}

/* Pie pequeño con la fuente de los datos */
footer{
    margin-top:18px;
    font-size:12px;
    color:#888;
}

</style>

</head>

<body>

<main>

<?php // Título con el municipio y la provincia que se están viendo ?>
<h1>Predicción de temperaturas</h1>
<p class="subtitulo"><?= h($nombreMunicipio) ?> · <?= h($nombreProvincia) ?></p>

<!-- Mejora: buscador de municipio con datalist -->
<?php // Formulario GET: el municipio queda en la URL. list="..." lo une al datalist de sugerencias ?>
<?php // Buscador por GET: el municipio va en la URL (?municipio=46250 - València...).
      // list="listaMunicipios" une el input con el datalist que rellena el JavaScript ?>
<form method="GET">
    <input type="text" name="municipio" id="municipio" list="listaMunicipios"
           value="<?= h($codigo . ' - ' . $nombreMunicipio . ' (' . $nombreProvincia . ')') ?>"
           placeholder="Escribe un municipio" autocomplete="off">
    <datalist id="listaMunicipios"></datalist>
    <button type="submit">Ver predicción</button>
</form>

<?php if (count($recientes) > 1): // Mejora: últimos municipios (solo si hay más de uno) ?>
<nav class="recientes">
    Últimos consultados:
    <?php foreach ($recientes as $r): ?>
        <?php // urlencode prepara el texto para ir en la URL ?>
        <a href="?municipio=<?= urlencode($r['codigo']) ?>"
           class="<?= $r['codigo'] == $codigo ? 'actual' : '' ?>"><?= h($r['nombre']) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php foreach ($avisos as $aviso): // un recuadro amarillo por cada aviso ?>
    <div class="aviso"><?= h($aviso) ?></div>
<?php endforeach; ?>

<?php if ($lluviaPronto !== null || count($diasLluvia) > 0): // Mejora: aviso de lluvia ?>
    <div class="aviso-lluvia">
        <?= iconoCielo('25', 'Lluvia', 36) ?>
        <div>
            <strong>Coge el paraguas.</strong>
            <?php if ($lluviaPronto !== null): ?>
                <?php // si la fecha de esa hora es la de hoy digo "hoy"; si no, "mañana" (solo miro 24 horas) ?>
                Probabilidad de lluvia del <?= $lluviaPronto['probabilidad'] ?> %
                <?= date('Y-m-d', $lluviaPronto['marca']) == date('Y-m-d') ? 'hoy' : 'mañana' ?>
                a partir de las <?= date('H:00', $lluviaPronto['marca']) ?>.
            <?php endif; ?>
            <?php if (count($diasLluvia) > 0): ?>
                <?php // implode une los elementos del array con ", " ?>
                Días con más del 60 %: <?= h(implode(', ', $diasLluvia)) ?>.
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (count($proximas) > 0): // Mejora: predicción por horas ?>
<h2>Próximas horas</h2>
<?php foreach ($avisosHoras as $aviso): ?>
    <p class="nota"><?= h($aviso) ?></p>
<?php endforeach; ?>
<div class="horas">
    <?php // Una tarjeta por hora: hora, icono del cielo, temperatura, lluvia (mm o %) y viento.
          // Si la probabilidad de lluvia pasa del 60 %, la tarjeta lleva la clase "mojada" (azul) ?>
    <?php $diaAnterior = ''; ?>
    <?php foreach ($proximas as $hora): ?>
        <?php
        $diaHora = date('Y-m-d', $hora['marca']);
        // Cuando empieza un día nuevo pongo un separador con su nombre (menos en la primera hora)
        if ($diaAnterior != '' && $diaHora != $diaAnterior) {
            echo '<div class="cambio-dia">' . h(nombreDia($diaHora)) . '</div>';
        }
        $diaAnterior = $diaHora;
        $mojada = $hora['probabilidad'] !== null && $hora['probabilidad'] > 60;
        ?>
        <div class="hora <?= $mojada ? 'mojada' : '' ?>">
            <?= date('H:00', $hora['marca']) ?>
            <?= iconoCielo($hora['codigoCielo'], $hora['cielo'], 36) ?>
            <strong><?= $hora['temperatura'] ?>º</strong>
            <?php // "Ip" = inapreciable (menos de 0,1 mm) ?>
            <?php if ($hora['lluviaMm'] != '' && $hora['lluviaMm'] != '0'): ?>
                <?= $hora['lluviaMm'] == 'Ip' ? '&lt;0,1' : h($hora['lluviaMm']) ?> mm<br>
            <?php elseif ($hora['probabilidad'] !== null): ?>
                <?= $hora['probabilidad'] ?> %<br>
            <?php endif; ?>
            <?= $hora['viento'] !== null ? $hora['viento'] . ' km/h' : '' ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (count($dias) > 0): // la gráfica y la tabla solo si hay datos ?>

<h2>Próximos días</h2>

<?php // viewBox: dibujo en un espacio de 800 x 420 que luego se adapta al ancho de la página ?>
<svg class="grafica" viewBox="0 0 800 420">

<?php

// Medidas de la gráfica (en las unidades del viewBox: 800 x 420)
$ancho = 800;
$margenIzquierdo = 50;                         // hueco a la izquierda para los grados
$margenSuperior = 30;
$abajo = 340;                                  // línea de abajo de la gráfica
$altoGrafica = $abajo - $margenSuperior;       // alto útil de la gráfica

$maximas = array_column($dias, 'maxima');      // todas las máximas en un array
$minimas = array_column($dias, 'minima');

$temperaturaMaxima = max($maximas) + 5;        // techo de la gráfica (5 grados de margen)
$temperaturaMinima = min($minimas) - 5;        // suelo de la gráfica
$rango = $temperaturaMaxima - $temperaturaMinima;   // cuántos grados caben de arriba a abajo

$numeroDias = count($dias);

// Mejora: con un solo día, ($numeroDias - 1) es 0 y la división daba error
if ($numeroDias > 1) {
    $separacionX = ($ancho - 100) / ($numeroDias - 1);
} else {
    $separacionX = 0;
}


// -------------------------
// Líneas horizontales
// -------------------------

for ($t = $temperaturaMinima; $t <= $temperaturaMaxima; $t += 5) {   // una línea cada 5 grados

    // Paso los grados a la coordenada Y. En SVG la Y crece hacia abajo,
    // por eso la temperatura más alta tiene la Y más pequeña (regla de tres con el rango)
    $y = $margenSuperior + ($temperaturaMaxima - $t) / $rango * $altoGrafica;

    echo '<line x1="40" x2="770" y1="' . $y . '" y2="' . $y . '" stroke="#eee" />';   // línea gris
    echo '<text x="5" y="' . ($y + 4) . '">' . $t . 'º</text>';                       // grados a la izquierda
}


// -------------------------
// Mejora: barras de probabilidad de lluvia (100 % = toda la altura)
// -------------------------

for ($i = 0; $i < $numeroDias; $i++) {

    if ($dias[$i]['lluvia'] === null) continue;    // sin dato de lluvia, no hay barra

    $x = $margenIzquierdo + $i * $separacionX;     // posición horizontal del día $i
    $altura = $dias[$i]['lluvia'] / 100 * $altoGrafica;

    // Rectángulo de 40 de ancho centrado en el día, que crece desde abajo
    echo '<rect class="lluvia" x="' . ($x - 20) . '" y="' . ($abajo - $altura) . '" width="40" height="' . $altura . '" />';

    if ($dias[$i]['lluvia'] > 0) {
        echo '<text x="' . $x . '" y="' . ($abajo - 4) . '" text-anchor="middle">' . $dias[$i]['lluvia'] . '%</text>';
    }
}


// -------------------------
// Líneas de máximas y mínimas
// -------------------------

// polyline necesita los puntos así: "x,y x,y x,y ..."
$puntosMaximas = "";
$puntosMinimas = "";

for ($i = 0; $i < $numeroDias; $i++) {

    $x = $margenIzquierdo + $i * $separacionX;

    // Regla de tres para pasar de grados a píxeles: cuanto más alta la temperatura, más arriba (y más pequeña,
    // porque en SVG la y crece hacia abajo). $rango = diferencia entre la temperatura más alta y la más baja
    $yMax = $margenSuperior + ($temperaturaMaxima - $dias[$i]['maxima']) / $rango * $altoGrafica;
    $yMin = $margenSuperior + ($temperaturaMaxima - $dias[$i]['minima']) / $rango * $altoGrafica;

    $puntosMaximas .= $x . "," . $yMax . " ";     // .= añade al final del texto
    $puntosMinimas .= $x . "," . $yMin . " ";
}

echo '<polyline class="maxima" points="' . $puntosMaximas . '" />';   // línea roja que une las máximas
echo '<polyline class="minima" points="' . $puntosMinimas . '" />';   // línea azul que une las mínimas


// -------------------------
// Puntos, valores y fechas
// -------------------------

for ($i = 0; $i < $numeroDias; $i++) {

    $x = $margenIzquierdo + $i * $separacionX;

    $yMax = $margenSuperior + ($temperaturaMaxima - $dias[$i]['maxima']) / $rango * $altoGrafica;
    $yMin = $margenSuperior + ($temperaturaMaxima - $dias[$i]['minima']) / $rango * $altoGrafica;

    // punto rojo y su valor encima
    echo '<circle cx="' . $x . '" cy="' . $yMax . '" r="5" fill="red" />';
    echo '<text x="' . $x . '" y="' . ($yMax - 10) . '" text-anchor="middle" fill="red">' . $dias[$i]['maxima'] . 'º</text>';

    // punto azul y su valor debajo
    echo '<circle cx="' . $x . '" cy="' . $yMin . '" r="5" fill="blue" />';
    echo '<text x="' . $x . '" y="' . ($yMin + 20) . '" text-anchor="middle" fill="blue">' . $dias[$i]['minima'] . 'º</text>';

    // Mejora: día de la semana en vez de la fecha suelta
    echo '<text x="' . $x . '" y="365" text-anchor="middle">' . h(nombreDia($dias[$i]['fecha'])) . '</text>';
}

?>

    <!-- Mejora: leyenda dentro de la gráfica -->
    <!-- Leyenda: una muestra de cada línea y de las barras con su texto -->
    <line x1="200" x2="225" y1="395" y2="395" class="maxima" />
    <text x="232" y="399">Máxima</text>
    <line x1="320" x2="345" y1="395" y2="395" class="minima" />
    <text x="352" y="399">Mínima</text>
    <rect x="440" y="388" width="25" height="14" class="lluvia" />
    <text x="472" y="399">Prob. de lluvia</text>

</svg>

<!-- Mejora: tabla con el detalle de cada día -->
<table>
    <tr>
        <th>Día</th><th>Cielo</th><th>Máx.</th><th>Mín.</th><th>Lluvia</th><th>Viento</th>
    </tr>
    <?php foreach ($dias as $d): // una fila por día ?>
    <tr>
        <td><?= h(nombreDia($d['fecha'])) ?></td>
        <td style="text-align:left"><?= iconoCielo($d['codigoCielo'], $d['cielo'], 32) ?> <?= h($d['cielo']) ?></td>
        <td style="color:red"><?= $d['maxima'] ?>º</td>
        <td style="color:blue"><?= $d['minima'] ?>º</td>
        <td><?= $d['lluvia'] === null ? '—' : $d['lluvia'] . ' %' ?></td><?php // guion si no hay dato ?>
        <td><?= h($d['viento']) ?></td>
    </tr>
    <?php endforeach; ?>
</table>

<footer>
    Fuente de los datos: © AEMET (Agencia Estatal de Meteorología).
</footer>

<?php endif; ?>

</main>

<script>
    // Mejora: autocompletado del municipio. Es el ejercicio del datalist, mejorado.
    let entrada = document.querySelector("#municipio")          // campo del buscador
    let lista = document.querySelector("#listaMunicipios")      // datalist con las sugerencias

    entrada.onkeyup = function(){                               // cada vez que se suelta una tecla
        let clave = this.value

        // Con menos de 2 letras no busco
        if(clave.length < 2){
            return
        }

        // pido las sugerencias (encodeURIComponent codifica las tildes y los espacios)
        fetch("municipios.php?clave=" + encodeURIComponent(clave))
        .then(function(resultado){ return resultado.json() })
        .then(function(municipios){                             // array [{codigo, nombre, provincia}, ...]
            lista.innerHTML = ""     // antes no se vaciaba y las opciones se repetían
            municipios.forEach(function(m){
                let opcion = document.createElement("option")   // una opción por municipio
                opcion.value = m.codigo + " - " + m.nombre + " (" + m.provincia + ")"   // "46145 - Xàtiva (Valencia/València)"
                lista.appendChild(opcion)
            })
        })
    }
</script>

</body>
</html>
