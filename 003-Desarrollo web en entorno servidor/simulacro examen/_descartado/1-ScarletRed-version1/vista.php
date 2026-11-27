<?php
/*
 * VISTA: solo genera el HTML. No se conecta a la base de datos.
 *
 * Mejoras que he añadido:
 *  - Avisos de éxito (verde) y de error (rojo).
 *  - Buscador y paginación en el listado.
 *  - Botón Eliminar dentro de un formulario POST, con confirmación.
 *  - El tipo de input depende de la columna (number, date, email, password).
 *  - La contraseña no se enseña nunca en la tabla.
 *  - Pantalla de Actividad para el administrador.
 *
 * Mejoras visuales:
 *  - Login nuevo: pantalla partida, a la izquierda la marca y a la derecha el formulario.
 *  - Cabecera con un círculo con la inicial del usuario.
 *  - Pantalla de Inicio con una tarjeta por tabla (cuántos registros tiene)
 *    y, para el administrador, las últimas acciones.
 *
 * Nota: en los métodos cierro PHP con ?> para escribir HTML normal y vuelvo a abrir con <?php.
 * <?= $x ?> es lo mismo que <?php echo $x; ?>
 */
class VelnoraVista {
    // Escapo el texto para que no se pueda meter HTML o JavaScript (XSS)
    // htmlspecialchars cambia < > " ' & por su código HTML, así se ven como texto
    private function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

    // Principio de la página: <head> con el título y el CSS
    public function principio(string $titulo='ScarletRed'): void { ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $this->h($titulo) ?></title>
<link rel="stylesheet" href="css/estilo.css?v=2"><?php // ?v=2 obliga al navegador a descargar el CSS nuevo (y no usar el guardado en caché) ?>
</head>
<body>
<?php }

    // Final de la página
    public function final(): void { echo '</body></html>'; }

    // $error: null si no hay error, 'bloqueado' si ha fallado 5 veces, otra cosa si los datos están mal
    public function login(?string $error=null): void { ?>
<div class="login-pantalla">
  <?php // Mejora visual: parte izquierda con la marca ?>
  <div class="login-marca">
    <div class="login-logo">S</div>
    <h1>ScarletRed</h1>
    <p>Gestiona clientes, pedidos, facturas y almacenes de tu empresa desde un solo panel.</p>
  </div>
  <?php // Parte derecha con el formulario ?>
  <div class="login-caja">
    <h2>Iniciar sesión</h2>
    <p class="login-sub">Introduce tus datos para entrar al panel</p>
<?php if($error==='bloqueado'): // ha fallado 5 veces ?>
<div class="aviso-error">Demasiados intentos fallidos. Espera un minuto.</div>
<?php elseif($error): // cualquier otro error: datos incorrectos ?>
<div class="aviso-error">Usuario o contraseña incorrectos.</div>
<?php endif; ?>
<?php // El formulario se envía por POST a login.php (así la contraseña no sale en la URL) ?>
<form method="POST" action="login.php">
  <label>Usuario</label><input type="text" name="usuario" autocomplete="username" required>
  <label>Contraseña</label><input type="password" name="contrasena" autocomplete="current-password" required>
  <input class="boton boton-primario boton-login" type="submit" value="Acceder">
</form></div></div><?php
    }

    // Mejora: aviso verde (ok) o rojo (error)
    public function mensaje(?array $mensaje): void {
        if (!$mensaje) return;                      // si no hay aviso, no pinto nada
        if ($mensaje['tipo'] === 'ok') {
            echo '<div class="aviso-ok">' . $this->h($mensaje['texto']) . '</div>';
        } else {
            echo '<div class="aviso-error">' . $this->h($mensaje['texto']) . '</div>';
        }
    }

    // Nombre bonito de una tabla: "lineas_pedido" -> "Lineas pedido"
    private function nombreTabla(string $tabla): string {
        return ucfirst(str_replace('_', ' ', $tabla));   // cambio _ por espacio y pongo la primera letra en mayúscula
    }

    // Cabecera, menú lateral y título de la página.
    // $pantalla puede ser 'tabla', 'inicio' o 'actividad' (sirve para marcar el enlace del menú)
    public function abrePanel(string $nombre, array $tablas, string $tabla, string $accion, bool $esAdmin, string $pantalla='tabla'): void { ?>
<header>
  <div class="marca"><span class="marca-logo">S</span><strong>ScarletRed</strong><span class="marca-sub">Panel de administración</span></div>
  <div class="usuario">
    <?php // Mejora visual: círculo con la primera letra del nombre (mb_substr para que funcione con tildes) ?>
    <span class="avatar"><?= $this->h(mb_strtoupper(mb_substr($nombre, 0, 1))) ?></span>
    <span><?= $this->h($nombre) ?></span>
    <a class="salir" href="matarsesion.php">Cerrar sesión</a>
  </div>
</header>
<main>
<nav>
  <?php // Mejora visual: enlace a la pantalla de Inicio ?>
  <a class="nav-link<?= $pantalla==='inicio' ? ' activo' : '' ?>" href="index.php">Inicio</a>
  <div class="nav-titulo">Administración</div>
  <?php foreach($tablas as $t): // un enlace por cada tabla que puede ver su rol ?>
    <?php // Marco con la clase "activo" el enlace de la tabla en la que estoy ?>
    <a class="nav-link<?= ($pantalla==='tabla' && $t===$tabla) ? ' activo' : '' ?>" href="?tabla=<?= urlencode($t) ?>"><?= $this->h($this->nombreTabla($t)) ?></a>
  <?php endforeach; ?>
  <?php if($esAdmin): // Mejora: enlace a la actividad, solo para el administrador ?>
    <div class="nav-titulo nav-separado">Seguridad</div>
    <a class="nav-link<?= $pantalla==='actividad' ? ' activo' : '' ?>" href="?ver=actividad">Actividad</a>
  <?php endif; ?>
</nav>
<section>
<?php if($pantalla==='tabla'): // el título con el botón solo sale en las pantallas de tablas ?>
<div class="titulo-pagina">
  <div><h1><?= $this->h($this->nombreTabla($tabla)) ?></h1><p>Gestiona los registros de <?= $this->h($tabla) ?>.</p></div>
  <?php if($accion==='listar'): // en el listado, botón para añadir ?>
    <a class="boton boton-primario" href="?tabla=<?= urlencode($tabla) ?>&accion=nuevo">Añadir nuevo</a>
  <?php else: // en el formulario, botón para volver ?>
    <a class="boton" href="?tabla=<?= urlencode($tabla) ?>">← Volver al listado</a>
  <?php endif; ?>
</div>
<?php endif;
    }

    // Cierra lo que abrió abrePanel()
    public function cierraPanel(): void { echo '</section></main>'; }

    // Mejora: buscador. Va por GET para que la búsqueda quede en la URL
    private function buscador(string $tabla, string $buscar, int $total): void { ?>
<form class="buscador" method="GET">
  <?php // campo oculto para no perder la tabla al buscar ?>
  <input type="hidden" name="tabla" value="<?= $this->h($tabla) ?>">
  <input type="search" name="buscar" value="<?= $this->h($buscar) ?>" placeholder="Buscar en <?= $this->h($tabla) ?>...">
  <input class="boton" type="submit" value="Buscar">
  <?php if($buscar!==''): // si hay una búsqueda, enlace para quitarla ?><a href="?tabla=<?= urlencode($tabla) ?>">Quitar filtro</a><?php endif; ?>
  <span class="contador"><?= $total ?> registros</span>
</form><?php
    }

    // Mejora: enlaces de paginación (llevan también la búsqueda para no perderla)
    private function paginacion(string $tabla, string $buscar, int $pagina, int $paginas): void {
        if ($paginas <= 1) return;                  // con una sola página no hace falta
        echo '<div class="paginacion">';
        for ($i = 1; $i <= $paginas; $i++) {        // un enlace por página
            $url = '?tabla=' . urlencode($tabla) . '&buscar=' . urlencode($buscar) . '&pagina=' . $i;
            if ($i === $pagina) {
                echo '<a class="actual" href="' . $url . '">' . $i . '</a>';   // la página actual va marcada
            } else {
                echo '<a href="' . $url . '">' . $i . '</a>';
            }
        }
        echo '</div>';
    }

    // Listado de una tabla. $estado es el array que prepara el controlador en procesaCrud()
    public function pintaTabla(array $estado): void {
        $datos = $estado['datos'];
        $campos = $estado['campos'];
        $pk = $estado['pk'];
        $tabla = $estado['tabla'];
        $this->buscador($tabla, $estado['buscar'], $estado['total']); ?>
<div class="caja tabla-contenedor"><table>
<?php // cabecera: un <th> por cada columna, más la columna de acciones ?>
<thead><tr><?php foreach($campos as $c): ?><th><?= $this->h(ucfirst($c['name'])) ?></th><?php endforeach; ?><th>Acciones</th></tr></thead>
<tbody>
<?php if(!$datos): // si no hay filas, un mensaje que ocupa todas las columnas (colspan) ?>
  <tr><td colspan="<?= count($campos)+1 ?>" class="vacio">No hay registros.</td></tr>
<?php endif; ?>
<?php foreach($datos as $fila): // una fila por registro ?><tr>
  <?php foreach($campos as $c): $n=$c['name']; // una celda por columna ?>
    <?php if($n==='contrasena'): // Mejora: la contraseña no se enseña ?>
      <td>••••••</td>
    <?php else: ?>
      <td><?= $this->h($fila[$n] ?? '') ?></td>
    <?php endif; ?>
  <?php endforeach; ?>
  <td class="acciones">
  <?php if($pk): // solo se puede editar o borrar si la tabla tiene clave ?>
    <a href="?tabla=<?= urlencode($tabla) ?>&accion=editar&id=<?= urlencode((string)$fila[$pk]) ?>">Editar</a>
    <?php // Mejora: eliminar con un formulario POST y confirm() para preguntar antes ?>
    <?php // si se pulsa Cancelar, confirm() devuelve false y el formulario no se envía ?>
    <form method="POST" class="form-eliminar" onsubmit="return confirm('¿Seguro que quieres eliminar este registro?')">
      <input type="hidden" name="eliminar" value="<?= $this->h($fila[$pk]) ?>">
      <button type="submit" class="eliminar">Eliminar</button>
    </form>
  <?php endif; ?>
  </td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php $this->paginacion($tabla, $estado['buscar'], $estado['pagina'], $estado['paginas']);   // debajo, los números de página
    }

    // Mejora: elijo el tipo de input según el nombre o el tipo de la columna
    // (así el navegador ayuda: no deja escribir letras en un número, saca un calendario en las fechas...)
    private function tipoInput(array $campo): string {
        $nombre = $campo['name'];
        $tipo = strtoupper($campo['type']);
        if ($nombre === 'contrasena') return 'password';
        if ($nombre === 'email') return 'email';
        if (str_contains($nombre, 'fecha')) return 'date';
        if ($tipo === 'INTEGER' || $tipo === 'REAL') return 'number';
        return 'text';
    }

    // Formulario para añadir o editar un registro
    public function pintaFormulario(array $campos, array $registro, ?string $pk, string $accion): void {
        $editando = $accion === 'editar'; ?>
<div class="caja formulario-caja"><h2><?= $editando ? 'Editar registro' : 'Añadir nuevo registro' ?></h2>
<form method="POST">
<?php foreach($campos as $c):                   // un campo por cada columna
        $n = $c['name'];
        $tipo = $this->tipoInput($c);
        $valor = $registro[$n] ?? '';               // al editar, el valor que ya tenía
        if ($tipo === 'password') $valor = '';     // la contraseña nunca se rellena
        $obligatorio = $c['notnull'] == 1 && $n !== $pk;   // NOT NULL = obligatorio (menos la clave) ?>
  <div class="campo">
    <label><?= $this->h(ucfirst($n)) ?><?= $obligatorio ? ' *' : '' ?></label>
    <?php if($n===$pk && !$editando): // al crear, la clave la pone SQLite ?>
      <input type="text" name="<?= $this->h($n) ?>" value="" placeholder="Automático" readonly>
    <?php else: // readonly: al editar, la clave no se puede cambiar; required: no deja enviarlo vacío ?>
      <input type="<?= $tipo ?>" <?= $c['type']==='REAL' ? 'step="0.01"' : '' ?> name="<?= $this->h($n) ?>" value="<?= $this->h($valor) ?>"
        <?= ($editando && $n===$pk) ? 'readonly' : '' ?> <?= $obligatorio ? 'required' : '' ?>
        <?= ($tipo==='password' && $editando) ? 'placeholder="Déjalo vacío para no cambiarla"' : '' ?>>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
  <?php // el name del botón (insertar o actualizar) le dice al controlador qué hacer ?>
  <input class="boton boton-primario" type="submit" name="<?= $editando ? 'actualizar' : 'insertar' ?>" value="<?= $editando ? 'Actualizar' : 'Añadir registro' ?>">
</form></div><?php
    }

    // Mejora visual: pantalla de Inicio con un resumen de cada tabla
    // $resumen es un array tabla => número de registros
    public function pintaInicio(string $nombre, array $resumen, array $ultimas): void { ?>
<div class="bienvenida">
  <h1>Hola, <?= $this->h($nombre) ?></h1>
  <p>Este es el resumen de los datos a los que tienes acceso.</p>
</div>
<div class="tarjetas">
<?php foreach($resumen as $tabla => $total): ?>
  <?php // Cada tarjeta es un enlace a su tabla ?>
  <a class="tarjeta" href="?tabla=<?= urlencode($tabla) ?>">
    <span class="tarjeta-numero"><?= $total ?></span>
    <span class="tarjeta-nombre"><?= $this->h($this->nombreTabla($tabla)) ?></span>
    <span class="tarjeta-ir">Ver registros →</span>
  </a>
<?php endforeach; ?>
</div>
<?php if($ultimas): // Solo le llegan acciones al administrador ?>
<h2 class="subtitulo">Últimas acciones</h2>
<div class="caja">
  <ul class="ultimas">
  <?php foreach($ultimas as $f): ?>
    <li>
      <?php // la clase etiqueta-insertar, etiqueta-eliminar... le da un color distinto a cada acción ?>
      <span class="etiqueta etiqueta-<?= $this->h($f['accion']) ?>"><?= $this->h($f['accion']) ?></span>
      <strong><?= $this->h($f['usuario']) ?></strong>
      <?= $f['tabla'] !== '-' ? 'en ' . $this->h($f['tabla']) : '' ?>
      <span class="fecha"><?= $this->h($f['fecha']) ?></span>
    </li>
  <?php endforeach; ?>
  </ul>
  <a href="?ver=actividad">Ver toda la actividad →</a>
</div>
<?php endif;
    }

    // Mejora: pantalla de actividad (solo se puede mirar)
    public function pintaActividad(array $filas): void { ?>
<div class="titulo-pagina"><div><h1>Actividad</h1><p>Últimas 100 acciones realizadas en el panel.</p></div></div>
<div class="caja tabla-contenedor"><table>
<thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Tabla</th><th>Registro</th></tr></thead>
<tbody>
<?php if(!$filas): ?><tr><td colspan="5" class="vacio">Todavía no hay actividad.</td></tr><?php endif; ?>
<?php foreach($filas as $f): // una fila por acción ?>
  <tr><td><?= $this->h($f['fecha']) ?></td><td><?= $this->h($f['usuario']) ?></td>
  <td><span class="etiqueta etiqueta-<?= $this->h($f['accion']) ?>"><?= $this->h($f['accion']) ?></span></td>
  <td><?= $this->h($f['tabla']) ?></td><td><?= $this->h($f['registro']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div><?php
    }
}
