<?php
/*
 * Página principal del generador de imágenes con IA.
 * El ejercicio del profesor era un script de Python que se lanzaba desde la terminal.
 * Yo le he hecho una parte web:
 *  - Mejora: formulario con ideas en español, estilos y calidades.
 *  - Mejora: tiempo estimado según la media real de cada calidad y pantalla de espera.
 *  - Mejora: historial guardado en SQLite, con buscador, favoritas, vista en grande, descarga y borrado.
 *  - Mejora: mensajes de error claros.
 *
 * Segunda versión:
 *  - Mejora: formato (cuadrada, vertical u horizontal).
 *  - Mejora: opciones avanzadas: "lo que no quiero que salga" y semilla.
 *  - Mejora: botones "Variación" (mismas opciones, otra semilla) y "Repetir igual" (misma semilla).
 *  - Mejora: la pantalla de espera dice cuántas imágenes hay delante en la cola.
 */

session_start();
require 'bd.php';

// ---------- Mensajes que dejan generar.php y borrar.php ----------
// Los leo y los borro de la sesión, para que no salgan otra vez al recargar
$error = $_SESSION['error'] ?? '';
$detalle = $_SESSION['detalle'] ?? '';
$mensaje = $_SESSION['mensaje'] ?? '';
$nueva = (int)($_SESSION['nueva'] ?? 0);
// Lo último que eligió (para no perderlo si hubo un error). Si no hay nada, valores por defecto
$ultimo = ($_SESSION['ultimo'] ?? []) + ['prompt' => '', 'negativo' => '', 'pasos' => 1,
                                         'estilo' => 'ninguno', 'formato' => 'cuadrada', 'semilla' => ''];
unset($_SESSION['error'], $_SESSION['detalle'], $_SESSION['mensaje'], $_SESSION['nueva']);

// ---------- Mejora: buscador y filtro de favoritas en el historial ----------
$buscar = trim($_GET['buscar'] ?? '');
$soloFavoritas = isset($_GET['favoritas']);

// Monto el WHERE según los filtros, con parámetros para evitar la inyección SQL
$condiciones = [];
$parametros = [];
if ($buscar != '') {
    $condiciones[] = 'prompt LIKE :buscar';
    $parametros[':buscar'] = '%' . $buscar . '%';
}
if ($soloFavoritas) {
    $condiciones[] = 'favorita = 1';
}
$sql = 'SELECT * FROM imagenes';
if (count($condiciones) > 0) {
    $sql .= ' WHERE ' . implode(' AND ', $condiciones);   // implode une las condiciones con AND
}
$sql .= ' ORDER BY id DESC';

$consulta = $db->prepare($sql);
$consulta->execute($parametros);
$imagenes = $consulta->fetchAll(PDO::FETCH_ASSOC);

// Dirección de esta página con los filtros, para volver aquí después de marcar favorita o borrar
$estaPagina = 'index.php?' . http_build_query(['buscar' => $buscar] + ($soloFavoritas ? ['favoritas' => 1] : []));

// ---------- Resumen ----------
$total = (int)$db->query('SELECT COUNT(*) FROM imagenes')->fetchColumn();
$totalFavoritas = (int)$db->query('SELECT COUNT(*) FROM imagenes WHERE favorita = 1')->fetchColumn();

// Tiempo medio de cada calidad (AVG = media en SQL). Lo guardo como [pasos => media]
$mediaPorPasos = [];
foreach ($db->query('SELECT pasos, AVG(segundos) AS media FROM imagenes GROUP BY pasos') as $fila) {
    $mediaPorPasos[$fila['pasos']] = round($fila['media']);
}

// ---------- Imagen para la columna de la derecha ----------
// La recién generada; si no hay, la última del historial
if ($nueva > 0) {
    $consulta = $db->prepare('SELECT * FROM imagenes WHERE id = :id');
    $consulta->execute([':id' => $nueva]);
    $destacada = $consulta->fetch(PDO::FETCH_ASSOC);
} else {
    $destacada = $db->query('SELECT * FROM imagenes ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
}

// Ideas para quien no sabe qué escribir
$ideas = [
    'Un zorro rojo en un bosque nevado',
    'La ciudad de Valencia al atardecer',
    'Una cafetería acogedora con luces cálidas',
    'Un pequeño robot leyendo un libro',
    'Un faro en un acantilado durante una tormenta',
    'Un astronauta paseando por un campo de girasoles',
];

// Función corta para no escribir htmlspecialchars todo el rato
function h($texto) {
    return htmlspecialchars((string)$texto);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generador de imágenes con IA</title>
    <link rel="stylesheet" href="estilo.css?v=4">
</head>
<body>

<header>
    <div class="marca">
        <span class="logo">IA</span>
        <div>
            <h1>Generador de imágenes con IA</h1>
            <p>Describe una imagen y la inteligencia artificial la dibuja en tu propio ordenador.</p>
        </div>
    </div>
    <!-- Resumen -->
    <div class="resumen">
        <div><strong><?= $total ?></strong><span>imágenes</span></div>
        <div><strong><?= $totalFavoritas ?></strong><span>favoritas</span></div>
        <?php foreach ($calidades as $numero => $texto): ?>
            <div>
                <strong><?= isset($mediaPorPasos[$numero]) ? $mediaPorPasos[$numero] . ' s' : '—' ?></strong>
                <span><?= $texto ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</header>

<main>

    <!-- ---------- Mensajes ---------- -->
    <?php if ($error != ''): ?>
        <div class="aviso error">
            <?= h($error) ?>
            <?php if ($detalle != ''): ?>
                <pre><?= h($detalle) ?></pre>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($mensaje != ''): ?>
        <div class="aviso correcto"><?= h($mensaje) ?></div>
    <?php endif; ?>

    <div class="creador">

        <!-- ---------- Columna izquierda: formulario ---------- -->
        <form id="formulario" class="tarjeta" action="generar.php" method="post">

            <div class="paso"><span>1</span> ¿Qué imagen quieres?</div>
            <textarea id="prompt" name="prompt" rows="3" maxlength="300" required
                      placeholder="Por ejemplo: un zorro rojo en un bosque nevado"><?= h($ultimo['prompt']) ?></textarea>
            <div class="bajo-texto">
                <span class="ayuda">Puedes escribir en español; en inglés suele salir más fiel.</span>
                <span id="contador" class="contador">0 / 300</span>
            </div>

            <div class="ideas">
                <?php foreach ($ideas as $idea): ?>
                    <button type="button" class="idea"><?= h($idea) ?></button>
                <?php endforeach; ?>
            </div>

            <div class="paso"><span>2</span> Elige un estilo</div>
            <div class="estilos">
                <?php foreach ($estilos as $clave => $datos): ?>
                    <!-- Cada estilo es un radio escondido dentro de su label: al pulsar la tarjeta se marca -->
                    <label class="opcion-estilo">
                        <input type="radio" name="estilo" value="<?= $clave ?>" <?= $clave == $ultimo['estilo'] ? 'checked' : '' ?>>
                        <span class="icono"><?= $datos[1] ?></span>
                        <span><?= $datos[0] ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="paso"><span>3</span> Formato y calidad</div>
            <!-- Mejora: formato. El dibujito es un rectángulo con la forma de la imagen -->
            <div class="formatos">
                <?php foreach ($formatos as $clave => $datos): ?>
                    <label class="opcion-formato">
                        <input type="radio" name="formato" value="<?= $clave ?>" <?= $clave == $ultimo['formato'] ? 'checked' : '' ?>>
                        <span class="forma forma-<?= $clave ?>"></span>
                        <span><?= $datos[0] ?></span>
                        <small><?= $datos[1] ?> × <?= $datos[2] ?></small>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="calidades">
                <?php foreach ($calidades as $numero => $texto): ?>
                    <!-- data-media guarda los segundos de media, para el tiempo estimado -->
                    <label class="opcion-calidad">
                        <input type="radio" name="pasos" value="<?= $numero ?>"
                               data-media="<?= $mediaPorPasos[$numero] ?? '' ?>"
                               <?= $numero == $ultimo['pasos'] ? 'checked' : '' ?>>
                        <strong><?= $texto ?></strong>
                        <small><?= $numero ?> paso<?= $numero > 1 ? 's' : '' ?>
                            <?= isset($mediaPorPasos[$numero]) ? '· ≈ ' . $mediaPorPasos[$numero] . ' s' : '' ?></small>
                    </label>
                <?php endforeach; ?>
            </div>

            <!-- Mejora: opciones avanzadas. <details> se abre y se cierra solo, sin JavaScript -->
            <details class="avanzadas" <?= ($ultimo['negativo'] != '' || $ultimo['semilla'] != '') ? 'open' : '' ?>>
                <summary>Opciones avanzadas</summary>
                <label for="negativo">Lo que no quiero que salga</label>
                <input type="text" id="negativo" name="negativo" maxlength="200" value="<?= h($ultimo['negativo']) ?>"
                       placeholder="Por ejemplo: texto, borroso, personas (mejor en inglés: text, blurry, people)">
                <p class="ayuda">Hace que tarde un poco más.</p>
                <label for="semilla">Semilla</label>
                <input type="text" id="semilla" name="semilla" inputmode="numeric" value="<?= h($ultimo['semilla']) ?>"
                       placeholder="Vacío = al azar">
                <p class="ayuda">Con el mismo texto y la misma semilla sale exactamente la misma imagen.</p>
            </details>

            <button type="submit" id="botonGenerar" class="boton-grande">Generar imagen</button>
        </form>

        <!-- ---------- Columna derecha: última imagen ---------- -->
        <section class="tarjeta vista">
            <?php if ($destacada): ?>
                <?php if ($nueva > 0): ?>
                    <span class="etiqueta-nueva">¡Recién creada!</span>
                <?php else: ?>
                    <span class="etiqueta-nueva gris">Última imagen</span>
                <?php endif; ?>
                <img src="<?= h($destacada['archivo']) ?>" alt="<?= h($destacada['prompt']) ?>" class="abrir-visor">
                <p class="texto">«<?= h($destacada['prompt']) ?>»</p>
                <p class="datos">
                    <?= $estilos[$destacada['estilo']][0] ?? 'Sin estilo' ?>
                    · <?= $formatos[$destacada['formato'] ?? 'cuadrada'][0] ?? '' ?>
                    · <?= $calidades[$destacada['pasos']] ?? $destacada['pasos'] . ' pasos' ?>
                    · <?= $destacada['segundos'] ?> s
                    <?php if ($destacada['semilla']): ?>· semilla <?= h($destacada['semilla']) ?><?php endif; ?>
                </p>
                <a class="boton" href="<?= h($destacada['archivo']) ?>" download>Descargar</a>
            <?php else: ?>
                <div class="vacio-vista">
                    <p>Aquí aparecerá tu imagen.<br>Prueba con una de las ideas.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- ---------- Historial ---------- -->
    <section id="historial">
        <div class="cabecera-historial">
            <h2>Historial</h2>
            <!-- El buscador va por GET: así la búsqueda se queda en la URL -->
            <form class="buscador" method="get" action="index.php#historial">
                <input type="search" name="buscar" value="<?= h($buscar) ?>" placeholder="Buscar por texto...">
                <label><input type="checkbox" name="favoritas" <?= $soloFavoritas ? 'checked' : '' ?>> Solo favoritas</label>
                <button type="submit">Buscar</button>
                <?php if ($buscar != '' || $soloFavoritas): ?>
                    <a href="index.php#historial">Quitar filtros</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (count($imagenes) == 0): ?>
            <p class="vacio">
                <?= $total == 0 ? 'Todavía no has generado ninguna imagen.' : 'No hay imágenes que coincidan con la búsqueda.' ?>
            </p>
        <?php else: ?>
            <div class="galeria">
                <?php foreach ($imagenes as $imagen): ?>
                    <article class="foto">
                        <div class="marco">
                            <img src="<?= h($imagen['archivo']) ?>" alt="<?= h($imagen['prompt']) ?>" loading="lazy" class="abrir-visor">
                            <!-- Estrella de favorita: formulario POST -->
                            <form action="favorito.php" method="post" class="estrella">
                                <input type="hidden" name="id" value="<?= $imagen['id'] ?>">
                                <input type="hidden" name="volver" value="<?= h($estaPagina) ?>">
                                <button type="submit" title="Favorita" class="<?= $imagen['favorita'] ? 'activa' : '' ?>">★</button>
                            </form>
                        </div>
                        <p class="texto"><?= h($imagen['prompt']) ?></p>
                        <p class="datos">
                            <?= $estilos[$imagen['estilo']][0] ?? '' ?>
                            · <?= $formatos[$imagen['formato'] ?? 'cuadrada'][0] ?? '' ?>
                            · <?= $calidades[$imagen['pasos']] ?? $imagen['pasos'] ?>
                            · <?= $imagen['segundos'] ?> s
                            · <?= date('d/m H:i', strtotime($imagen['fecha'])) ?>
                        </p>
                        <div class="acciones">
                            <!-- data-* guarda los datos para los botones "Variación" y "Repetir igual" -->
                            <button type="button" class="repetir" title="Mismas opciones, otra semilla"
                                    data-prompt="<?= h($imagen['prompt']) ?>" data-estilo="<?= h($imagen['estilo']) ?>"
                                    data-pasos="<?= $imagen['pasos'] ?>" data-formato="<?= h($imagen['formato'] ?? 'cuadrada') ?>"
                                    data-negativo="<?= h($imagen['negativo'] ?? '') ?>" data-semilla="">Variación</button>
                            <?php if ($imagen['semilla']): ?>
                                <button type="button" class="repetir repetir-igual" title="Misma semilla: sale la misma imagen"
                                        data-prompt="<?= h($imagen['prompt']) ?>" data-estilo="<?= h($imagen['estilo']) ?>"
                                        data-pasos="<?= $imagen['pasos'] ?>" data-formato="<?= h($imagen['formato'] ?? 'cuadrada') ?>"
                                        data-negativo="<?= h($imagen['negativo'] ?? '') ?>" data-semilla="<?= h($imagen['semilla']) ?>">Igual</button>
                            <?php endif; ?>
                            <a href="<?= h($imagen['archivo']) ?>" download>Descargar</a>
                            <form action="borrar.php" method="post" onsubmit="return confirm('¿Seguro que quieres borrar esta imagen?')">
                                <input type="hidden" name="id" value="<?= $imagen['id'] ?>">
                                <input type="hidden" name="volver" value="<?= h($estaPagina) ?>">
                                <button type="submit" class="borrar">Borrar</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</main>

<footer>
    Imágenes generadas con el modelo SD-Turbo (Stable Diffusion) ejecutado en local con Python · Simulacro 2º DAW
</footer>

<!-- Mejora: ver la imagen en grande. <dialog> es una ventana que trae HTML -->
<dialog id="visor">
    <img id="visorImagen" src="" alt="">
    <p id="visorTexto"></p>
    <button type="button" id="cerrarVisor">Cerrar</button>
</dialog>

<!-- Mejora: pantalla de espera mientras se genera -->
<div id="esperando" class="esperando" hidden>
    <div class="caja-espera">
        <div class="girando"></div>
        <h2>Creando tu imagen...</h2>
        <p>Llevas <strong id="segundos">0</strong> segundos</p>
        <p id="estimado" class="ayuda"></p>
        <p id="cola" class="cola" hidden></p>
    </div>
</div>

<script>
    const cajaTexto = document.getElementById('prompt');
    const contador = document.getElementById('contador');

    // Mejora: contador de caracteres
    function actualizarContador() {
        contador.textContent = cajaTexto.value.length + ' / 300';
    }
    cajaTexto.addEventListener('input', actualizarContador);
    actualizarContador();

    // Ideas: copian su texto en la caja
    document.querySelectorAll('.idea').forEach(function (boton) {
        boton.addEventListener('click', function () {
            cajaTexto.value = boton.textContent;
            actualizarContador();
            cajaTexto.focus();
        });
    });

    // Variación / Repetir igual: copian el texto y marcan las mismas opciones.
    // "Variación" deja la semilla vacía (sale otra imagen parecida); "Igual" pone la misma semilla.
    document.querySelectorAll('.repetir').forEach(function (boton) {
        boton.addEventListener('click', function () {
            cajaTexto.value = boton.dataset.prompt;     // dataset.prompt = atributo data-prompt
            const estilo = document.querySelector('input[name="estilo"][value="' + boton.dataset.estilo + '"]');
            const pasos = document.querySelector('input[name="pasos"][value="' + boton.dataset.pasos + '"]');
            const formato = document.querySelector('input[name="formato"][value="' + boton.dataset.formato + '"]');
            if (estilo) estilo.checked = true;
            if (pasos) pasos.checked = true;
            if (formato) formato.checked = true;
            document.getElementById('negativo').value = boton.dataset.negativo;
            document.getElementById('semilla').value = boton.dataset.semilla;
            // Si hay algo en las opciones avanzadas, las abro para que se vea
            document.querySelector('.avanzadas').open = boton.dataset.negativo != '' || boton.dataset.semilla != '';
            actualizarContador();
            window.scrollTo({ top: 0, behavior: 'smooth' });
            cajaTexto.focus();
        });
    });

    // Visor: al pulsar una imagen se abre en grande
    const visor = document.getElementById('visor');
    document.querySelectorAll('.abrir-visor').forEach(function (imagen) {
        imagen.addEventListener('click', function () {
            document.getElementById('visorImagen').src = imagen.src;
            document.getElementById('visorTexto').textContent = imagen.alt;   // textContent: sin HTML
            visor.showModal();
        });
    });
    document.getElementById('cerrarVisor').addEventListener('click', function () {
        visor.close();
    });

    // Mejora: pantalla de espera con contador y tiempo estimado
    document.getElementById('formulario').addEventListener('submit', function () {
        document.getElementById('botonGenerar').disabled = true;   // para no enviarlo dos veces
        document.getElementById('esperando').hidden = false;

        // La calidad marcada tiene en data-media los segundos de media
        const calidad = document.querySelector('input[name="pasos"]:checked');
        if (calidad && calidad.dataset.media != '') {
            document.getElementById('estimado').textContent =
                'Con esta calidad suele tardar unos ' + calidad.dataset.media + ' segundos.';
        } else {
            document.getElementById('estimado').textContent = 'Suele tardar menos de un minuto.';
        }

        let segundos = 0;
        setInterval(function () {
            segundos++;
            document.getElementById('segundos').textContent = segundos;
        }, 1000);

        // Mejora: cada 2 segundos pregunto a cola.php cuántas imágenes hay en la cola.
        // Si hay más de una (la mía y otras), aviso de cuántas van delante.
        setInterval(async function () {
            try {
                const respuesta = await fetch('cola.php');
                const datos = await respuesta.json();     // {enCola: 2, generando: true}
                const textoCola = document.getElementById('cola');
                if (datos.enCola > 1) {
                    const delante = datos.enCola - 1;
                    textoCola.textContent = 'En cola: ' + delante + (delante == 1 ? ' imagen va' : ' imágenes van') + ' delante de la tuya.';
                    textoCola.hidden = false;
                } else {
                    textoCola.hidden = true;
                }
            } catch (error) {
                // si falla la consulta no pasa nada: sigue esperando igual
            }
        }, 2000);
    });
</script>

</body>
</html>
