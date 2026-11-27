# Mejoras · Predicción del tiempo con AEMET

*Consumo de un servicio web XML con cURL, SimpleXML y gráfica SVG*

index.php descarga la predicción de AEMET, la lee y dibuja la gráfica. municipios.php da el autocompletado y provincias.php los nombres de las provincias.

Para hacer las mejoras me ayudé de una IA (Claude). Yo elegí qué mejorar, revisé el código y lo probé en XAMPP. En el código, las mejoras están marcadas con comentarios que empiezan por «Mejora».

## Índice

1. Elegir el municipio con autocompletado
2. municipios.php sin inyección SQL y sin tildes
3. Caché de 30 minutos
4. Control de errores
5. División entre cero corregida
6. Lluvia, leyenda y tabla

## 1. Elegir el municipio con autocompletado

**Qué mejora:** Se puede ver la predicción de cualquier municipio de España, no solo de València.

**Por qué:** En el original el código 46250 estaba fijo en el programa.

**Cómo lo he hecho:** Reutilicé municipios.db del ejercicio del datalist. El código de AEMET son 5 cifras: provincia (CPRO, 2) y municipio (CMUN, 3). Al escribir, JavaScript pide sugerencias a municipios.php y rellena el datalist. index.php comprueba con ctype_digit que son 5 números y que el municipio existe.

```php
'codigo' => sprintf('%02d%03d', $fila['CPRO'], $fila['CMUN']),   // 46 y 250 -> "46250"
```

## 2. municipios.php sin inyección SQL y sin tildes

**Qué mejora:** El buscador de municipios ya no mete el texto del usuario en el SQL y encuentra «Xàtiva» aunque escribas «xativa».

**Por qué:** El ejercicio original hacía LIKE '%".$_GET['clave']."%' (inyección SQL). Además, devolvía texto separado por comas y no vaciaba el datalist, así que las opciones se repetían.

**Cómo lo he hecho:** Recorro los municipios y comparo en PHP con una función normaliza() que pasa a minúsculas y quita las tildes con strtr. Devuelvo como mucho 15 resultados en JSON.

```php
function normaliza($texto) {
    $texto = mb_strtolower($texto, 'UTF-8');
    return strtr($texto, ['á' => 'a', 'à' => 'a', 'é' => 'e', ... ]);
}
```

## 3. Caché de 30 minutos

**Qué mejora:** El XML se guarda en la carpeta cache/ y durante 30 minutos no se vuelve a pedir.

**Por qué:** La página carga más rápido y no se satura el servicio de AEMET.

**Cómo lo he hecho:** Compruebo con filemtime() cuándo se guardó la copia.

```php
if (file_exists($archivoCache) && time() - filemtime($archivoCache) < 30 * 60) {
    $respuesta = file_get_contents($archivoCache);
}
```

## 4. Control de errores

**Qué mejora:** Si AEMET no responde, se usa la última copia guardada o un XML de ejemplo de València, y sale un aviso amarillo.

**Por qué:** Antes, si fallaba la conexión, la página se rompía. Ahora funciona aunque no haya internet.

**Cómo lo he hecho:** cURL con un tiempo máximo de 10 segundos. Compruebo el código HTTP 200, uso @simplexml_load_string y compruebo si devuelve false.

```php
curl_setopt($curl, CURLOPT_TIMEOUT, 10);
$respuesta = curl_exec($curl);
$codigoHttp = curl_getinfo($curl, CURLINFO_HTTP_CODE);
```

## 5. División entre cero corregida

**Qué mejora:** La gráfica ya no falla si la predicción trae un solo día.

**Por qué:** La separación horizontal se calculaba dividiendo entre (número de días - 1), que con un solo día vale 0.

**Cómo lo he hecho:** Con un if, si solo hay un día la separación es 0.

```php
if ($numeroDias > 1) {
    $separacionX = ($ancho - 100) / ($numeroDias - 1);
} else {
    $separacionX = 0;
}
```

## 6. Lluvia, leyenda y tabla

**Qué mejora:** La gráfica tiene barras con la probabilidad de lluvia, valores en cada punto, días de la semana y una leyenda. Debajo hay una tabla con el cielo y el viento.

**Por qué:** El XML trae mucha más información que las temperaturas y se aprovechaba poco.

**Cómo lo he hecho:** Recorro prob_precipitacion, estado_cielo y viento de cada día. Dibujo un <rect> por día en el SVG. Los días de la semana los saco con date('w').
