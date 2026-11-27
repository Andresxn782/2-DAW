# Mejoras · Generador de imágenes con IA

*Web en PHP + SQLite que usa un modelo de IA (Stable Diffusion) ejecutado en local con Python*

Parte del ejercicio de clase 002-difusores.py (tema 010, IA para imágenes), que era un script de Python para la terminal. index.php muestra el formulario y el historial, generar.php valida y llama a generar.py, cola.php dice cuántas imágenes hay en la cola, favorito.php y borrar.php cambian el historial y bd.php tiene la configuración y la base de datos generador.db. Necesita Python 3.12 con PyTorch y diffusers, y el modelo SD-Turbo (unos 2,5 GB) guardado en la carpeta modelo. En mi portátil tarda unos 21 s con calidad Rápida y unos 34 s con Mejor.

Para hacer las mejoras me ayudé de una IA (Claude). Yo elegí qué mejorar, revisé el código y lo probé en XAMPP. En el código, las mejoras están marcadas con comentarios que empiezan por «Mejora».

## Índice

1. Una página web para el script de Python
2. Funciona sin tarjeta NVIDIA (CPU + SD-Turbo)
3. Ideas en español y estilos
4. El texto del usuario nunca va dentro del comando
5. Validación en el servidor
6. Historial en SQLite con galería
7. Buscador y favoritas
8. Pantalla de espera con tiempo estimado
9. Control de errores con explicación
10. Borrar por POST y con confirmación
11. Interfaz nueva
12. Formato de la imagen
13. Lo que no quiero que salga (prompt negativo)
14. Semilla, Variación e Igual
15. Cola de espera real

## 1. Una página web para el script de Python

**Qué mejora:** Ya no hace falta la terminal: se escribe la descripción en un formulario, se elige estilo y calidad y la imagen sale en la página.

**Por qué:** El ejercicio original tenía el texto escrito dentro del código y guardaba siempre resultado.png encima del anterior. Para cambiar la imagen había que editar el archivo. Así no lo puede usar nadie que no sepa programar.

**Cómo lo he hecho:** El formulario va por POST a generar.php. PHP ejecuta el script con shell_exec y espera a que termine. Python recibe el nombre del archivo y el número de pasos con sys.argv y escribe al final «OK» y los segundos que ha tardado, que PHP lee con preg_match.

```php
$comando = escapeshellarg($python) . ' '
         . escapeshellarg(__DIR__ . '/generar.py') . ' '
         . $nombre . ' ' . $pasos . ' 2>&1';
$salida = shell_exec($comando);
```

## 2. Funciona sin tarjeta NVIDIA (CPU + SD-Turbo)

**Qué mejora:** El generador funciona en mi portátil, que tiene una gráfica AMD integrada (Ryzen 7 5700U): unos 21 segundos por imagen con 1 paso y unos 34 con 4.

**Por qué:** El código del profesor usaba pipe.to("cuda"), que solo existe en tarjetas NVIDIA, así que en mi ordenador no arrancaba. Con Stable Diffusion 1.5 en el procesador y 30 pasos, cada imagen tarda varios minutos.

**Cómo lo he hecho:** Lo ejecuto en la CPU y cambio el modelo por SD-Turbo, de la misma familia pero preparado para hacer la imagen en 1-4 pasos. Descargo la versión ligera (fp16) pero trabajo en float32, que es lo que va bien en CPU. El modelo se guarda en la carpeta modelo del proyecto.

```php
pipe = AutoPipelineForText2Image.from_pretrained(
    "stabilityai/sd-turbo",
    variant="fp16",
    torch_dtype=torch.float32,
    cache_dir=os.path.join(carpeta, "modelo"),
)
pipe = pipe.to("cpu")   # el original usaba "cuda"
```

## 3. Ideas en español y estilos

**Qué mejora:** Hay ideas de ejemplo en español que se pulsan para rellenar el texto, y siete estilos para elegir (foto realista, acuarela, dibujo animado, arte digital, óleo, pixel art o ninguno).

**Por qué:** Quien no sabe qué escribir tiene por dónde empezar. El modelo entiende el español, pero el estilo sale mucho mejor si se lo pides en inglés, y eso no lo sabe un usuario normal.

**Cómo lo he hecho:** En bd.php hay un array con cada estilo: el nombre en español, un número romano para la tarjeta y unas palabras en inglés. generar.php añade esas palabras al final del texto antes de pasárselo a la IA, pero en el historial guardo el texto original. En la página, cada estilo es un radio escondido dentro de su label, que cambia de color con :has(input:checked).

```php
$estilos = [
    'acuarela' => ['Acuarela', 'II', ', watercolor painting'],
    ...
];
$textoParaLaIA = $prompt . $estilos[$estilo][2];
```

## 4. El texto del usuario nunca va dentro del comando

**Qué mejora:** Lo que escribe el usuario se guarda en un archivo de texto y Python lo lee de ahí.

**Por qué:** Si metiera el texto directamente en el comando, alguien podría escribir algo como «; borra todo» y colar otro comando en el ordenador (inyección de comandos).

**Cómo lo he hecho:** generar.php guarda el texto en peticiones/NOMBRE.txt y solo pasa al comando el nombre del archivo, que invento yo con la fecha y un número al azar, y el número de pasos, que ya está validado. Además uso escapeshellarg para las rutas. Al terminar borro el archivo de texto.

```php
$nombre = date('Ymd_His') . '_' . rand(1000, 9999);
file_put_contents('peticiones/' . $nombre . '.txt', $textoParaLaIA);
```

## 5. Validación en el servidor

**Qué mejora:** La descripción tiene que tener entre 3 y 300 caracteres, la calidad solo puede ser 1, 2 o 4 pasos y el estilo tiene que ser uno de la lista.

**Por qué:** Aunque el HTML tenga required y maxlength, se puede saltar. Sin comprobarlo en PHP, alguien podría lanzar una generación con un texto enorme o con 500 pasos y dejar el ordenador bloqueado.

**Cómo lo he hecho:** Cuento las letras con mb_strlen (strlen contaría las tildes como dos) y compruebo calidad y estilo con isset sobre sus arrays (solo valen los valores de la lista). Si algo está mal, guardo el aviso en la sesión y vuelvo al formulario sin perder lo escrito.

```php
if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 300) {
    $_SESSION['error'] = 'Escribe una descripción de entre 3 y 300 caracteres.';
    header('Location: index.php');
    exit;
}
if (!isset($estilos[$estilo])) $estilo = 'ninguno';
```

## 6. Historial en SQLite con galería

**Qué mejora:** Cada imagen se guarda en la base de datos y aparece en una galería con su texto, estilo, calidad, lo que tardó y la fecha. Se puede descargar o «Repetir» con el mismo texto, estilo y calidad.

**Por qué:** Antes cada imagen nueva sobrescribía resultado.png y la anterior se perdía.

**Cómo lo he hecho:** Tabla imagenes con CREATE TABLE IF NOT EXISTS. Para añadir las columnas estilo y favorita a una base de datos que ya existía uso ALTER TABLE dentro de try/catch: si la columna ya está, SQLite da un error que capturo y sigo. El botón Repetir lee los atributos data-prompt, data-estilo y data-pasos con JavaScript.

```php
try {
    $db->exec("ALTER TABLE imagenes ADD COLUMN estilo TEXT NOT NULL DEFAULT 'ninguno'");
} catch (PDOException $e) {
    // la columna ya existía
}
```

## 7. Buscador y favoritas

**Qué mejora:** Encima del historial hay un buscador por texto y la opción «Solo favoritas». Cada imagen tiene una estrella para marcarla.

**Por qué:** Cuando hay muchas imágenes cuesta encontrar una concreta, y así se pueden apartar las que más gustan.

**Cómo lo he hecho:** El buscador va por GET y monto el WHERE con LIKE y un parámetro, como en ScarletRed. La estrella es un formulario POST a favorito.php, que cambia el valor con favorita = 1 - favorita. Al terminar vuelvo a la misma búsqueda, pero solo si la dirección empieza por index.php, para que nadie use la página para redirigir a otra web.

```php
UPDATE imagenes SET favorita = 1 - favorita WHERE id = :id
```

## 8. Pantalla de espera con tiempo estimado

**Qué mejora:** Mientras se genera aparece una pantalla con un círculo que gira, los segundos que llevas y cuánto suele tardar esa calidad.

**Por qué:** Generar tarda más de 20 segundos. Sin aviso parece que la página se ha colgado y el usuario vuelve a pulsar. Además, PHP corta por defecto a los 30 segundos.

**Cómo lo he hecho:** La media de cada calidad la saco con AVG y GROUP BY y la guardo en el atributo data-media de cada opción. Al enviar el formulario, JavaScript desactiva el botón, enseña la pantalla y cuenta con setInterval. En PHP subo el límite con set_time_limit(300) y redirijo al terminar (POST → redirección → GET).

```sql
SELECT pasos, AVG(segundos) AS media
FROM imagenes GROUP BY pasos
```

## 9. Control de errores con explicación

**Qué mejora:** Si algo falla (no está Python, faltan librerías, no hay memoria...) sale un aviso rojo con las últimas líneas del error.

**Por qué:** Antes, si fallaba, simplemente no aparecía la imagen y no se sabía por qué. Gracias a esto vi que en mi PC faltaba Python (salía el acceso directo de la Microsoft Store).

**Cómo lo he hecho:** Añado 2>&1 al comando para recibir también los errores. Doy la imagen por buena solo si existe el archivo y Python ha escrito «OK». Si no, guardo el error en la sesión y lo enseño escapado con htmlspecialchars. Además, bd.php usa la ruta completa de python.exe si existe.

## 10. Borrar por POST y con confirmación

**Qué mejora:** Cada imagen tiene un botón Borrar que pregunta antes y elimina el registro y el archivo PNG.

**Por qué:** Igual que en ScarletRed: las acciones que borran datos no deben ir por un enlace GET.

**Cómo lo he hecho:** Formulario pequeño con el id en un campo oculto y onsubmit con confirm(). borrar.php busca el archivo con una consulta preparada, lo borra con unlink y después borra la fila.

## 11. Interfaz nueva

**Qué mejora:** Cabecera con resumen (imágenes, favoritas y tiempo medio de cada calidad), formulario en 3 pasos a la izquierda y la última imagen en grande a la derecha, con contador de caracteres. Al pulsar una imagen se abre en grande.

**Por qué:** El ejercicio original no tenía interfaz. Con los pasos numerados se entiende qué hay que hacer sin explicaciones.

**Cómo lo he hecho:** Estilo sobrio: casi negro, títulos en serif (Georgia) y un único color dorado, igual que mis portadas de localhost. CSS con variables (:root), grid de dos columnas que pasa a una en móvil (@media), tarjetas para estilos y calidades, animación @keyframes para el círculo de espera y el elemento <dialog> con showModal() para ver la imagen en grande.

```php
.creador {
    display: grid;
    grid-template-columns: 1.3fr 1fr;
    gap: 20px;
}
@media (max-width: 850px) {
    .creador { grid-template-columns: 1fr; }
}
```

## 12. Formato de la imagen

**Qué mejora:** Se puede elegir imagen cuadrada (512 × 512), vertical (384 × 576) u horizontal (576 × 384).

**Por qué:** Para un fondo de móvil o una portada no sirve solo la cuadrada.

**Cómo lo he hecho:** En bd.php hay un array con los formatos permitidos. PHP solo pasa a Python el ancho y el alto de un formato de la lista, y Python vuelve a comprobarlo.

```php
$formatos = [
    'cuadrada'   => ['Cuadrada',   512, 512],
    'vertical'   => ['Vertical',   384, 576],
    'horizontal' => ['Horizontal', 576, 384],
];
```

## 13. Lo que no quiero que salga (prompt negativo)

**Qué mejora:** En Opciones avanzadas se puede escribir lo que no quieres en la imagen, por ejemplo «texto, borroso».

**Por qué:** A veces el modelo mete letras o deformaciones.

**Cómo lo he hecho:** El texto va en un archivo aparte (NOMBRE_no.txt), nunca en el comando. En Python el negative_prompt solo funciona si guidance_scale es mayor que 0, así que lo subo a 1,5 cuando hay texto negativo (tarda un poco más).

```python
guia = 1.5 if negativo else 0.0
imagen = pipe(prompt=texto, negative_prompt=negativo or None,
              guidance_scale=guia, generator=generador, ...).images[0]
```

## 14. Semilla, Variación e Igual

**Qué mejora:** Cada imagen guarda su semilla. «Igual» repite exactamente la misma imagen y «Variación» hace otra con el mismo texto.

**Por qué:** Sin semilla no había manera de repetir una imagen que te gustaba.

**Cómo lo he hecho:** Si no se escribe semilla, PHP elige una con random_int. Python crea torch.Generator con esa semilla. Se valida con ctype_digit.

```python
generador = torch.Generator("cpu").manual_seed(semilla)   # misma semilla = misma imagen
```

## 15. Cola de espera real

**Qué mejora:** Si dos personas generan a la vez, la segunda espera su turno y ve cuántas hay delante, en vez de recibir un error.

**Por qué:** Antes había un archivo ocupado.txt y la segunda petición fallaba.

**Cómo lo he hecho:** Tabla cola en SQLite: cada petición mete su turno y espera hasta que no haya uno anterior. cola.php devuelve en JSON cuántas hay y la pantalla de espera lo consulta cada 2 segundos. Cierro la sesión con session_write_close para no bloquear al resto, uso un timeout en la base de datos y register_shutdown_function para liberar el turno aunque haya un error.

```php
register_shutdown_function(function () use ($db, $turno) {
    $db->prepare('DELETE FROM cola WHERE id = :turno')->execute([':turno' => $turno]);
});
```
