<?php
/*
 * Portada de la carpeta 2-DAW (http://localhost/2-DAW/).
 * Antes aquí estaba el mapa curricular (Currículo ↔ Proyectos). Lo he quitado,
 * pero sigue guardado en index_original.php por si algún día lo quiero recuperar.
 *
 * - Los módulos (carpetas que empiezan por número) salen en tarjetas con sus unidades dentro.
 * - El resto de carpetas y los archivos sueltos salen debajo.
 * - Buscador con JavaScript que filtra módulos y unidades sin recargar.
 */

date_default_timezone_set('Europe/Madrid');

// Archivos que no quiero enseñar (son de la página o del mapa antiguo)
$ocultos = ['index.php', 'index_original.php', 'tema-oscuro.css', 'style.css', 'app.js', 'proyectos.sqlite'];

// Devuelve las subcarpetas de una carpeta, ordenadas por nombre
function subcarpetas($ruta) {
    $lista = [];
    foreach (scandir($ruta) as $nombre) {
        if ($nombre[0] != '.' && is_dir($ruta . '/' . $nombre)) {
            $lista[] = $nombre;
        }
    }
    return $lista;   // scandir ya las devuelve en orden alfabético
}

// Separa "003-Desarrollo web en entorno servidor" en ["003", "Desarrollo web en entorno servidor"]
function separarNumero($nombre) {
    if (preg_match('/^(\d+)\s*-\s*(.+)$/', $nombre, $partes)) {
        return [$partes[1], $partes[2]];
    }
    return ['', $nombre];
}

// Convierte una ruta en enlace: cada trozo con rawurlencode (espacios, tildes...)
function enlace($ruta) {
    return implode('/', array_map('rawurlencode', explode('/', $ruta))) . '/';
}

function h($texto) {
    return htmlspecialchars((string)$texto);
}

// ---------- Leer la carpeta ----------
$modulos = [];   // carpetas que empiezan por número
$otras = [];     // el resto de carpetas
$archivos = [];  // archivos sueltos

foreach (scandir(__DIR__) as $nombre) {
    if ($nombre[0] == '.' || in_array($nombre, $ocultos)) {
        continue;
    }
    $ruta = __DIR__ . '/' . $nombre;

    if (is_dir($ruta)) {
        [$numero, $titulo] = separarNumero($nombre);
        $carpeta = [
            'nombre'   => $nombre,
            'numero'   => $numero,
            'titulo'   => $titulo,
            'unidades' => subcarpetas($ruta),
            'fecha'    => filemtime($ruta),
        ];
        if ($numero != '') {
            $modulos[] = $carpeta;
        } else {
            $otras[] = $carpeta;
        }
    } else {
        $archivos[] = ['nombre' => $nombre, 'tamano' => filesize($ruta)];
    }
}

$simulacro = enlace('003-Desarrollo web en entorno servidor/simulacro examen');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2º DAW · Andrés</title>
    <style>
        /* Estilo elegante: casi negro, grises cálidos y un único detalle dorado */
        :root {
            --fondo: #0e0e10;
            --tarjeta: #151518;
            --hover: #1b1b1f;
            --borde: #26262b;
            --texto: #e9e6df;
            --suave: #8c8880;
            --acento: #c8a96a;
            --serif: Georgia, "Times New Roman", serif;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: system-ui, "Segoe UI", Arial, sans-serif;
            background: var(--fondo);
            color: var(--texto);
            letter-spacing: 0.01em;
        }

        a { color: inherit; text-decoration: none; }

        /* ---------- Cabecera ---------- */
        header {
            max-width: 1250px;
            margin: 0 auto;
            padding: 48px 40px 32px;
            border-bottom: 1px solid var(--borde);
        }

        .arriba {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 20px;
        }

        .marca { display: flex; align-items: center; gap: 18px; }

        /* Monograma: iniciales en serif dentro de un círculo fino dorado */
        .logo {
            width: 56px; height: 56px;
            border-radius: 50%;
            border: 1px solid var(--acento);
            color: var(--acento);
            display: flex; align-items: center; justify-content: center;
            font-family: var(--serif);
            font-size: 1.25rem;
            letter-spacing: 0.05em;
            flex-shrink: 0;
        }

        h1 {
            margin: 0;
            font-family: var(--serif);
            font-weight: normal;
            font-size: 2.3rem;
            letter-spacing: 0;
        }

        .sub {
            margin: 6px 0 0;
            color: var(--suave);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.14em;
        }

        .estado, .ruta {
            display: flex; gap: 18px; flex-wrap: wrap;
            align-items: center;
            color: var(--suave);
            font-size: 0.85rem;
        }

        .ruta a:hover, .estado a:hover { color: var(--texto); }

        .estado .ok::before {
            content: "";
            display: inline-block;
            width: 6px; height: 6px;
            border-radius: 50%;
            background: var(--acento);
            margin-right: 8px;
            vertical-align: middle;
        }

        .barra { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 30px; align-items: center; }

        #buscador {
            flex: 1;
            max-width: 520px;
            padding: 12px 2px;
            border: 0;
            border-bottom: 1px solid var(--borde);
            background: transparent;
            color: var(--texto);
            font: inherit;
            font-size: 1rem;
            transition: border-color 0.2s;
        }

        #buscador:focus { outline: none; border-bottom-color: var(--acento); }
        #buscador::placeholder { color: var(--suave); }

        .boton {
            padding: 10px 18px;
            border: 1px solid var(--borde);
            border-radius: 2px;
            color: var(--suave);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            transition: color 0.2s, border-color 0.2s;
        }

        .boton:hover { color: var(--texto); border-color: var(--suave); }
        .boton.destacado { border-color: var(--acento); color: var(--acento); }
        .boton.destacado:hover { background: var(--acento); color: var(--fondo); }

        main { max-width: 1250px; margin: 0 auto; padding: 12px 40px 40px; }

        /* Títulos de sección con una línea fina al lado */
        h2 {
            display: flex;
            align-items: center;
            gap: 16px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.2em;
            color: var(--suave);
            margin: 40px 0 18px;
        }

        h2::after {
            content: "";
            flex: 1;
            height: 1px;
            background: var(--borde);
        }

        /* ---------- Tarjetas ---------- */
        .rejilla {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 12px;
        }

        .tarjeta {
            background: var(--tarjeta);
            border: 1px solid var(--borde);
            padding: 20px;
            display: flex;
            gap: 14px;
            align-items: flex-start;
            transition: background 0.2s;
        }

        .tarjeta:hover { background: var(--hover); border-color: #3a3426; }
        .tarjeta:hover strong { color: var(--acento); }

        .icono {
            font-family: var(--serif);
            color: var(--acento);
            font-size: 1.05rem;
            min-width: 26px;
            padding-top: 1px;
        }

        .tarjeta strong {
            display: block;
            font-weight: 500;
            word-break: break-word;
            transition: color 0.2s;
        }

        .tarjeta small { color: var(--suave); display: block; margin-top: 4px; font-size: 0.8rem; }

        .etiqueta {
            display: inline-block;
            margin-top: 8px;
            font-size: 0.68rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: var(--suave);
            border: 1px solid var(--borde);
            padding: 2px 7px;
        }

        .etiqueta.web { color: var(--acento); border-color: #4a3f2a; }

        .oculto { display: none !important; }
        .sin-resultados { color: var(--suave); display: none; }

        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--borde); }

        footer {
            max-width: 1250px;
            margin: 0 auto;
            padding: 28px 40px 40px;
            border-top: 1px solid var(--borde);
            color: var(--suave);
            font-size: 0.78rem;
        }

        footer a { border-bottom: 1px solid var(--borde); }
        footer a:hover { color: var(--texto); }

        @media (max-width: 600px) {
            header, main, footer { padding-left: 20px; padding-right: 20px; }
            h1 { font-size: 1.8rem; }
        }

        /* ---------- Módulos (solo en 2-DAW) ---------- */
        .modulos {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 12px;
        }

        .modulo { background: var(--tarjeta); border: 1px solid var(--borde); padding: 26px; }

        .modulo-cabecera { display: flex; gap: 18px; align-items: baseline; }

        .numero {
            font-family: var(--serif);
            color: var(--acento);
            font-size: 1.6rem;
        }

        .modulo h3 {
            margin: 0;
            font-family: var(--serif);
            font-weight: normal;
            font-size: 1.3rem;
            line-height: 1.25;
        }

        .modulo h3 a:hover { color: var(--acento); }
        .modulo small { color: var(--suave); font-size: 0.78rem; display: block; margin-top: 6px; }

        .unidades {
            list-style: none;
            padding: 0;
            margin: 18px 0 0;
            border-top: 1px solid var(--borde);
            max-height: 270px;
            overflow-y: auto;
        }

        .unidades a {
            display: flex;
            gap: 12px;
            padding: 9px 0;
            font-size: 0.9rem;
            border-bottom: 1px solid #1d1d22;
            transition: color 0.2s, padding 0.2s;
        }

        .unidades a:hover { color: var(--acento); padding-left: 6px; }
        .unidades .n { color: var(--suave); font-size: 0.78rem; min-width: 30px; padding-top: 2px; }
    </style>
</head>
<body>

<header>
    <div class="arriba">
        <div class="marca">
            <a class="logo" href="/" title="Volver a localhost">AR</a>
            <div>
                <h1>2º DAW</h1>
                <p class="sub">Desarrollo de Aplicaciones Web · CEAC FP</p>
            </div>
        </div>
        <div class="ruta"><span><a href="/">localhost</a> &nbsp;/&nbsp; 2-DAW</span></div>
    </div>
    <div class="barra">
        <input type="search" id="buscador" placeholder="Buscar módulo o unidad…  (pulsa / para escribir)" autofocus>
        <a class="boton destacado" href="<?= h($simulacro) ?>">Simulacro de examen</a>
        <a class="boton" href="/">← localhost</a>
    </div>
</header>

<main>
    <h2>Módulos (<?= count($modulos) ?>)</h2>
    <div class="modulos">
        <?php foreach ($modulos as $i => $modulo): ?>
            <section class="modulo buscable">
                <div class="modulo-cabecera">
                    <span class="numero"><?= h($modulo['numero']) ?></span>
                    <div>
                        <h3><a href="<?= h(enlace($modulo['nombre'])) ?>"><?= h($modulo['titulo']) ?></a></h3>
                        <small><?= count($modulo['unidades']) ?> unidades · modificado el <?= date('d/m/Y', $modulo['fecha']) ?></small>
                    </div>
                </div>
                <ul class="unidades">
                    <?php foreach ($modulo['unidades'] as $unidad): ?>
                        <?php [$numero, $titulo] = separarNumero($unidad); ?>
                        <li class="unidad">
                            <a href="<?= h(enlace($modulo['nombre'] . '/' . $unidad)) ?>">
                                <span class="n"><?= h($numero) ?></span>
                                <span><?= h($titulo) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <p class="sin-resultados" id="sinResultados">No hay ningún módulo ni unidad con ese nombre.</p>

    <?php if (count($otras) > 0): ?>
        <h2>Otras carpetas</h2>
        <div class="rejilla">
            <?php foreach ($otras as $carpeta): ?>
                <a class="tarjeta buscable" href="<?= h(enlace($carpeta['nombre'])) ?>">
                    <span class="icono"><?= h(mb_strtoupper(mb_substr($carpeta['nombre'], 0, 1))) ?></span>
                    <span>
                        <strong><?= h($carpeta['nombre']) ?></strong>
                        <small><?= count($carpeta['unidades']) ?> carpetas · <?= date('d/m/Y', $carpeta['fecha']) ?></small>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (count($archivos) > 0): ?>
        <h2>Archivos</h2>
        <div class="rejilla">
            <?php foreach ($archivos as $archivo): ?>
                <a class="tarjeta buscable" href="<?= h(rawurlencode($archivo['nombre'])) ?>">
                    <!-- La extensión del archivo (md, py...) en vez de un icono -->
                    <span class="icono"><?= h(strtolower(pathinfo($archivo['nombre'], PATHINFO_EXTENSION))) ?></span>
                    <span>
                        <strong><?= h($archivo['nombre']) ?></strong>
                        <small><?= round($archivo['tamano'] / 1024, 1) ?> KB</small>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<footer>
    C:\xaampp\htdocs\2-DAW · El mapa curricular anterior está guardado en <a href="index_original.php">index_original.php</a>
</footer>

<script>
    const buscador = document.getElementById('buscador');

    // Filtra mientras escribes. En los módulos, si coincide el nombre del módulo
    // se ven todas sus unidades; si no, solo las unidades que coinciden.
    buscador.addEventListener('input', function () {
        const texto = buscador.value.toLowerCase();
        let visibles = 0;

        document.querySelectorAll('.buscable').forEach(function (bloque) {
            if (bloque.classList.contains('modulo')) {
                const titulo = bloque.querySelector('h3').textContent.toLowerCase();
                const coincideModulo = titulo.includes(texto);
                let unidadesVisibles = 0;

                bloque.querySelectorAll('.unidad').forEach(function (unidad) {
                    const coincide = coincideModulo || unidad.textContent.toLowerCase().includes(texto);
                    unidad.classList.toggle('oculto', !coincide);   // toggle(clase, condición)
                    if (coincide) unidadesVisibles++;
                });

                const seVe = coincideModulo || unidadesVisibles > 0;
                bloque.classList.toggle('oculto', !seVe);
                if (seVe) visibles++;
            } else {
                const seVe = bloque.textContent.toLowerCase().includes(texto);
                bloque.classList.toggle('oculto', !seVe);
                if (seVe) visibles++;
            }
        });

        document.getElementById('sinResultados').style.display = visibles == 0 ? 'block' : 'none';
    });

    // Atajo: pulsar "/" pone el cursor en el buscador
    document.addEventListener('keydown', function (evento) {
        if (evento.key == '/' && document.activeElement != buscador) {
            evento.preventDefault();
            buscador.focus();
        }
    });
</script>

</body>
</html>
