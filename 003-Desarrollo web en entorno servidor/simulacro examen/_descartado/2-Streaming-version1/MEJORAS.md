# Mejoras · Streaming

*Catálogo de 500 películas con scroll infinito (aplicación híbrida)*

index.html pide las películas a servidor.php con fetch, de 10 en 10. El servidor lee repositorio/titulos.json. Los vídeos están en video/ y las carátulas en repositorio/.

Para hacer las mejoras me ayudé de una IA (Claude). Yo elegí qué mejorar, revisé el código y lo probé en XAMPP. En el código, las mejoras están marcadas con comentarios que empiezan por «Mejora».

## Índice

1. Validar el parámetro multiplicador
2. Buscador y filtro por género en el servidor
3. Favoritos guardados en la sesión
4. El servidor dice si quedan más (hayMas)
5. Tarjeta con género y año
6. Mensajes de estado y control de errores
7. Portada tipo Netflix y destacada de la semana *(visual)*
8. Top 10 de las más vistas del mes *(visual)*
9. Filas por categoría y carruseles *(visual)*
10. Carátulas nuevas relacionadas con el título *(visual)*

## 1. Validar el parámetro multiplicador

**Qué mejora:** El número de página se convierte siempre en un entero mayor o igual que 0.

**Por qué:** Antes, si no llegaba, PHP daba un aviso, y con un valor negativo o con texto fallaba.

**Cómo lo he hecho:** Uso (int) y el operador ?? para dar un valor por defecto.

```php
$multiplicador = (int)($_GET['multiplicador'] ?? 0);
if ($multiplicador < 0) $multiplicador = 0;
```

## 2. Buscador y filtro por género en el servidor

**Qué mejora:** Hay una barra con un buscador por título y un desplegable de géneros.

**Por qué:** Con 500 películas es difícil encontrar una. Lo hago en el servidor para que el navegador reciba solo las que va a mostrar.

**Cómo lo he hecho:** Recorro las películas con foreach y me quedo con las que cumplen los filtros. mb_stripos busca sin distinguir mayúsculas. Los géneros del desplegable los da el servidor (accion=generos).

```php
if ($buscar != '' && mb_stripos($pelicula['titulo'], $buscar) === false) continue;
if ($genero != '' && $pelicula['genero'] != $genero) continue;
```

## 3. Favoritos guardados en la sesión

**Qué mejora:** Cada tarjeta tiene un corazón, y el botón «Mis favoritos» muestra solo esas películas.

**Por qué:** Para poder guardar las películas que te interesan y volver a ellas.

**Cómo lo he hecho:** Al pulsar el corazón se envía el id por POST (accion=favorito). El servidor lo añade o lo quita de $_SESSION['favoritos'] con array_search. stopPropagation() evita que se abra el vídeo al pulsar el corazón.

```php
$posicion = array_search($id, $_SESSION['favoritos']);
if ($posicion === false) {
    $_SESSION['favoritos'][] = $id;              // lo añado
} else {
    unset($_SESSION['favoritos'][$posicion]);    // lo quito
}
```

## 4. El servidor dice si quedan más (hayMas)

**Qué mejora:** La respuesta incluye el total de resultados y si quedan más películas.

**Por qué:** Antes el cliente lo adivinaba (si llegaban menos de 10). Con filtros, eso podía fallar.

**Cómo lo he hecho:** Calculo si (multiplicador + 1) × 10 es menor que el total. Si no quedan más, el cliente deja de pedir y muestra «Has llegado al final».

```php
'hayMas' => ($multiplicador + 1) * 10 < count($filtradas),
```

## 5. Tarjeta con género y año

**Qué mejora:** Debajo del título sale «Terror · 2025». La descripción pasa a la ventana del vídeo.

**Por qué:** La plantilla tenía [categoria] pero se rellenaba con la descripción, que además se cortaba.

**Cómo lo he hecho:** Cambié el textContent del párrafo y añadí un <p> de descripción en el reproductor.

## 6. Mensajes de estado y control de errores

**Qué mejora:** Mensajes como «Cargando...», «No hay películas que coincidan», «Has llegado al final» y «Este vídeo no está disponible».

**Por qué:** El usuario siempre sabe qué está pasando. Si el JSON no se puede leer, el servidor responde con un 500 en lugar de romperse.

**Cómo lo he hecho:** Un <p id="estado"> que relleno desde JavaScript. Al vídeo le añado el evento error. Si cambian los filtros mientras se carga, descarto la respuesta antigua.

## 7. Portada tipo Netflix y destacada de la semana · Visual

**Qué mejora:** Al entrar aparece en grande la película destacada de la semana, con su carátula desenfocada de fondo y los botones Reproducir y Mi lista. La cabecera queda fija y se oscurece al bajar.

**Por qué:** Antes la página era solo una rejilla de carátulas sin nada que destacara. Una portada ayuda a decidir qué ver.

**Cómo lo he hecho:** Nueva acción inicio en servidor.php. La destacada se elige con el número de semana del año (date('W')), así cambia sola cada lunes. El fondo es la misma imagen con filter: blur() y un degradado encima.

```php
$semana = (int)date('W');
$destacada = $peliculas[($semana * 37) % count($peliculas)];
```

## 8. Top 10 de las más vistas del mes · Visual

**Qué mejora:** Debajo de la destacada sale el top 10 del mes, con el puesto en un número grande hueco al lado de cada carátula.

**Por qué:** Es una forma rápida de enseñar lo más popular, como en las plataformas reales.

**Cómo lo he hecho:** Cada vez que se abre una película, el navegador llama a accion=ver y el servidor suma una vista en vistas.json (mes → id → vistas). Para el top ordeno con arsort, que mantiene el id. El número hueco es -webkit-text-stroke. vistas.json trae datos de ejemplo para que no salga vacío al principio.

```php
$vistas[$mes][$id] = ($vistas[$mes][$id] ?? 0) + 1;
file_put_contents('vistas.json', json_encode($vistas, JSON_FORCE_OBJECT));
...
arsort($contador);   // de más vistas a menos
```

## 9. Filas por categoría y carruseles · Visual

**Qué mejora:** Al bajar se van cargando filas horizontales por género (Acción, Terror, Ciencia ficción...), con flechas a los lados. Entre medias hay dos carruseles, de Animación y de Aventura, que pasan solos cada 4 segundos.

**Por qué:** Da más vida a la página y organiza las 500 películas por temas, en vez de mostrarlas todas seguidas.

**Cómo lo he hecho:** Reutilizo el IntersectionObserver del scroll infinito: en la portada carga la siguiente sección y en la búsqueda la siguiente página. Las filas usan overflow-x y scrollBy. El carrusel es una tira con display: flex que muevo con transform: translateX(-N × 100%) y un setInterval que se para al pasar el ratón.

```javascript
function irA(numero) {
  actual = numero;
  if (actual >= peliculas.length) actual = 0;   // vuelve a la primera
  pista.style.transform = "translateX(-" + (actual * 100) + "%)";
}
setInterval(function() { if (!pausado) irA(actual + 1); }, 4000);
```

## 10. Carátulas nuevas relacionadas con el título · Visual

**Qué mejora:** Las 500 carátulas son nuevas. Cada una muestra una escena según su título, con el título en grande, el género, el año y un acabado de cartel de cine (viñeta, grano y créditos abajo).

**Por qué:** Las carátulas originales eran dibujos muy parecidos entre sí que no tenían que ver con la película. Al hacer la portada tipo Netflix se notaba mucho.

**Cómo lo he hecho:** Con ayuda de la IA hice un script de Python con la librería Pillow que lee titulos.json y dibuja cada carátula. El final del título decide el ambiente: «bajo la lluvia» pone lluvia, «en llamas» fuego, «de las estrellas» un cielo estrellado. El principio decide el primer plano: «El reino» pone un castillo, «Los guardianes» tres figuras con lanzas. Guardé las antiguas en repositorio_original y añadí ?v=2 a la ruta de las imágenes para que el navegador no use las de la caché.

```javascript
const versionImagenes = "?v=2";
...
img.src = "repositorio/" + dato.imagen + versionImagenes;
```
