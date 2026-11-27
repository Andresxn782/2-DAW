<?php
/*
 * VISTA: solo genera el HTML. No se conecta a la base de datos.
 *
 * Mejoras de la primera versión: avisos, buscador, paginación, eliminar por POST con confirmación,
 * tipo de input según la columna, login partido, pantalla de Inicio y de Actividad.
 *
 * Mejoras de la segunda versión:
 *  - Menú lateral con iconos y secciones (Ventas, Almacén, Personal, Administración). En el móvil se esconde.
 *  - Nombres legibles: "Fecha de alta" en vez de fecha_alta, "Líneas de pedido" en vez de lineas_pedido.
 *  - En las tablas: nombres en vez de números (cliente "María López" en vez de 7), euros, fechas
 *    en formato español, estados con colores y aviso de stock bajo.
 *  - Ordenar pulsando la cabecera, filtros por estado y fechas y botón para exportar a CSV.
 *  - Formularios en dos columnas, con desplegables, el error junto a cada campo y campos calculados.
 *  - Ficha de pedido, factura imprimible, Inicio con gráficas y alertas, permisos y "Mi cuenta".
 *  - Todos los formularios POST llevan el token CSRF.
 *  - Avisos que desaparecen solos.
 *
 * Nota: en los métodos cierro PHP con ?> para escribir HTML normal y vuelvo a abrir con <?php.
 * <?= $x ?> es lo mismo que <?php echo $x; ?>
 */
class VelnoraVista {

    // Menú: secciones y tablas de cada una (solo se enseñan las que puede ver el rol)
    const SECCIONES = [
        'Ventas'   => ['clientes', 'pedidos', 'lineas_pedido', 'facturas', 'pagos'],
        'Almacén'  => ['productos', 'categorias', 'proveedores', 'almacenes', 'inventario'],
        'Personal' => ['empleados'],
    ];

    // Nombres bonitos de las tablas
    const NOMBRES_TABLAS = [
        'clientes' => 'Clientes', 'pedidos' => 'Pedidos', 'lineas_pedido' => 'Líneas de pedido',
        'facturas' => 'Facturas', 'pagos' => 'Pagos', 'productos' => 'Productos',
        'categorias' => 'Categorías', 'proveedores' => 'Proveedores', 'almacenes' => 'Almacenes',
        'inventario' => 'Inventario', 'empleados' => 'Empleados', 'usuarios' => 'Usuarios',
    ];

    // Una frase para cada tabla, debajo del título
    const DESCRIPCIONES = [
        'clientes' => 'Datos de contacto de tus clientes.',
        'pedidos' => 'Pedidos de los clientes. Pulsa «Ver» para ver la ficha completa.',
        'lineas_pedido' => 'Productos de cada pedido. El total del pedido y el stock se actualizan solos.',
        'facturas' => 'Facturas emitidas. Base, IVA, total y estado se calculan solos.',
        'pagos' => 'Cobros de las facturas. Al registrar un pago, la factura se marca como pagada.',
        'productos' => 'Catálogo con precio y stock.',
        'categorias' => 'Familias de productos.',
        'proveedores' => 'Empresas que te suministran los productos.',
        'almacenes' => 'Lugares donde guardas el material.',
        'inventario' => 'Unidades de cada producto en cada almacén.',
        'empleados' => 'Personal de la empresa.',
        'usuarios' => 'Personas que pueden entrar en el panel y su rol.',
    ];

    // Nombres bonitos de las columnas
    const ETIQUETAS = [
        'Identificador' => 'ID', 'id' => 'ID', 'apellidos' => 'Apellidos', 'telefono' => 'Teléfono',
        'direccion' => 'Dirección', 'codigo_postal' => 'Código postal', 'fecha_alta' => 'Fecha de alta',
        'descripcion' => 'Descripción', 'categoria_id' => 'Categoría', 'proveedor_id' => 'Proveedor',
        'cliente_id' => 'Cliente', 'empleado_id' => 'Empleado', 'pedido_id' => 'Pedido',
        'producto_id' => 'Producto', 'precio_unitario' => 'Precio unitario', 'numero' => 'Número',
        'base_imponible' => 'Base imponible', 'iva' => 'IVA', 'factura_id' => 'Factura',
        'metodo' => 'Método', 'referencia' => 'Referencia', 'almacen_id' => 'Almacén',
        'ubicacion' => 'Ubicación', 'contrasena' => 'Contraseña', 'idrol' => 'Rol',
    ];

    // Columnas que son dinero
    const DINERO = ['precio', 'total', 'importe', 'salario', 'precio_unitario', 'base_imponible', 'iva'];

    // Escapo el texto para que no se pueda meter HTML o JavaScript (XSS)
    private function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

    // Nombre bonito de una tabla; si no está en la lista, cambio _ por espacios y pongo mayúscula
    private function nombreTabla(string $tabla): string {
        return self::NOMBRES_TABLAS[$tabla] ?? ucfirst(str_replace('_', ' ', $tabla));
    }

    // Nombre bonito de una columna (igual que nombreTabla, pero con ETIQUETAS)
    private function etiqueta(string $campo): string {
        return self::ETIQUETAS[$campo] ?? ucfirst(str_replace('_', ' ', $campo));
    }

    // 1234.5 -> "1.234,50 €"
    private function euros(mixed $n): string {
        return number_format((float)$n, 2, ',', '.') . ' €';
    }

    // "2026-08-21" -> "21/08/2026"
    private function fecha(?string $f): string {
        if (!$f) return '';
        // strtotime convierte el texto en una fecha; si trae hora (más de 10 caracteres) la enseño también
        $t = strtotime($f);
        return $t ? date(strlen($f) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $t) : $f;
    }

    // Etiqueta de color para un estado
    private function estado(string $estado): string {
        // match es como un switch corto: según el estado elijo la clase de color del CSS
        $clase = match (mb_strtolower($estado)) {
            'pagada', 'entregado' => 'verde',
            'pendiente' => 'ambar',
            'preparando' => 'azul',
            'enviado' => 'morado',
            'cancelado' => 'gris',
            default => 'gris',
        };
        return '<span class="estado estado-' . $clase . '">' . $this->h($estado) . '</span>';
    }

    // Mejora visual: iconos dibujados con SVG (líneas). currentColor = el color del texto
    private function icono(string $nombre): string {
        // Cada icono son los trazos (path, circle, rect...) de un dibujo de 24 x 24
        $trazos = [
            'inicio' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
            'clientes' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
            'pedidos' => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>',
            'lineas_pedido' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
            'facturas' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8"/>',
            'pagos' => '<rect x="1" y="4" width="22" height="16" rx="2"/><path d="M1 10h22"/>',
            'productos' => '<path d="M21 16V8l-9-5-9 5v8l9 5 9-5z"/><path d="M3.3 7L12 12l8.7-5M12 22V12"/>',
            'categorias' => '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z"/><path d="M7 7h.01"/>',
            'proveedores' => '<path d="M1 3h15v13H1zM16 8h4l3 3v5h-7z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
            'almacenes' => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/>',
            'inventario' => '<path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>',
            'empleados' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
            'usuarios' => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="M11.4 11.6L21 2M16 7l3 3M19 4l2 2"/>',
            'permisos' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
            'actividad' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
            'perfil' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'salir' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
            'descargar' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
            'imprimir' => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
            'menu' => '<path d="M3 12h18M3 6h18M3 18h18"/>',
            'alerta' => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
            'mas' => '<path d="M12 5v14M5 12h14"/>',
            'ver' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        ];
        return '<svg class="icono" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
             . ($trazos[$nombre] ?? $trazos['lineas_pedido']) . '</svg>';
    }

    // Mejora: campo oculto con el token CSRF (va dentro de cada formulario POST)
    private function campoToken(): string {
        return '<input type="hidden" name="csrf" value="' . $this->h($_SESSION['csrf'] ?? '') . '">';
    }

    // Enlace a la misma página cambiando algunos parámetros de la URL (para ordenar y paginar sin perder filtros)
    private function enlace(array $cambios): string {
        // Junto los parámetros actuales de la URL con los que cambian, quito los vacíos
        // y http_build_query los convierte en texto: ?tabla=pedidos&orden=fecha&dir=DESC
        $parametros = array_merge($_GET, $cambios);
        return '?' . http_build_query(array_filter($parametros, fn($v) => $v !== '' && $v !== null));
    }

    // Cómo enseño un valor en el listado según su columna
    private function valorCelda(string $tabla, string $campo, mixed $valor, array $opciones): string {
        if ($campo === 'contrasena') return '••••••';                       // la contraseña no se enseña
        if ($valor === null || $valor === '') return '<span class="tenue">—</span>';
        if ($campo === 'estado') return $this->estado((string)$valor);     // estado: etiqueta de color
        if (isset($opciones[$campo])) {                                     // clave ajena o lista: el nombre
            return $this->h($opciones[$campo][$valor] ?? $valor);
        }
        if (in_array($campo, self::DINERO, true)) return '<span class="numero">' . $this->euros($valor) . '</span>';
        if (str_contains($campo, 'fecha')) return $this->fecha((string)$valor);
        if ($campo === 'stock' && (int)$valor < VelnoraModelo::STOCK_MINIMO) {
            return '<span class="estado estado-rojo">' . (int)$valor . ' · bajo</span>';
        }
        return $this->h($valor);
    }

    // ================================================================
    //  Estructura de la página
    // ================================================================

    // Principio del HTML de todas las páginas: cabecera <head> con el título y el CSS
    // (el ?v=3 obliga al navegador a descargar el CSS nuevo en vez de usar el guardado)
    public function principio(string $titulo = 'ScarletRed'): void { ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $this->h($titulo) ?></title>
<link rel="stylesheet" href="css/estilo.css?v=3">
</head>
<body>
<?php }

    // Final de la página: JavaScript para el menú del móvil y los avisos
    public function final(): void { ?>
<script>
  // Menú del móvil: el botón abre y cierra el menú lateral
  const botonMenu = document.getElementById('botonMenu');
  if (botonMenu) {
    botonMenu.addEventListener('click', function () {
      document.body.classList.toggle('menu-abierto');
    });
  }
  // Avisos: desaparecen solos a los 5 segundos (los de error se quedan)
  document.querySelectorAll('.aviso-ok').forEach(function (aviso) {
    setTimeout(function () { aviso.classList.add('ocultando'); }, 5000);
    setTimeout(function () { aviso.remove(); }, 5600);
  });
</script>
</body></html>
<?php }

    // $error: null, 'bloqueado' (5 fallos), 'caducada' (30 minutos sin actividad) u otro (datos incorrectos)
    public function login(?string $error = null): void { ?>
<div class="login-pantalla">
  <div class="login-marca">
    <div class="login-logo">S</div>
    <h1>ScarletRed</h1>
    <p>Gestiona clientes, pedidos, facturas y almacenes de tu empresa desde un solo panel.</p>
    <ul class="login-puntos">
      <li>Pedidos y facturas que se calculan solos</li>
      <li>Control de stock con avisos</li>
      <li>Permisos por rol e historial de cambios</li>
    </ul>
  </div>
  <div class="login-caja">
    <h2>Iniciar sesión</h2>
    <p class="login-sub">Introduce tus datos para entrar al panel</p>
<?php // Mensaje según el motivo por el que se vuelve al login ?>
<?php if ($error === 'bloqueado'): ?>
    <div class="aviso aviso-error">Demasiados intentos fallidos. Espera un minuto.</div>
<?php elseif ($error === 'caducada'): ?>
    <div class="aviso aviso-info">Tu sesión se ha cerrado tras 30 minutos sin actividad.</div>
<?php elseif ($error): ?>
    <div class="aviso aviso-error">Usuario o contraseña incorrectos.</div>
<?php endif; ?>
    <?php // El formulario se envía a login.php, que comprueba los datos ?>
    <form method="POST" action="login.php">
      <?= $this->campoToken() ?>
      <label for="usuario">Usuario</label><input id="usuario" type="text" name="usuario" autocomplete="username" required autofocus>
      <label for="contrasena">Contraseña</label><input id="contrasena" type="password" name="contrasena" autocomplete="current-password" required>
      <button class="boton boton-primario boton-login" type="submit">Acceder</button>
    </form>
  </div>
</div>
<?php }

    // Avisos: verde (ok) o rojo (error)
    public function mensaje(?array $mensaje): void {
        if (!$mensaje) return;
        $clase = $mensaje['tipo'] === 'ok' ? 'aviso-ok' : 'aviso-error';
        echo '<div class="aviso ' . $clase . '">' . $this->h($mensaje['texto']) . '</div>';
    }

    // Cabecera, menú lateral y, en las tablas, el título con los botones.
    // $pantalla: 'inicio', 'actividad', 'permisos', 'perfil' o el nombre de una tabla
    public function abrePanel(string $nombre, array $tablas, bool $esAdmin, string $pantalla, string $accion = 'listar'): void { ?>
<?php // Cabecera de arriba: botón del menú (móvil), logo, nombre del usuario y botón de salir ?>
<header class="cabecera">
  <button class="boton-menu" id="botonMenu" type="button" aria-label="Abrir menú"><?= $this->icono('menu') ?></button>
  <a class="marca" href="index.php"><span class="marca-logo">S</span><strong>ScarletRed</strong><span class="marca-sub">Panel de gestión</span></a>
  <div class="usuario">
    <a class="usuario-enlace" href="?ver=perfil" title="Mi cuenta">
      <span class="avatar"><?= $this->h(mb_strtoupper(mb_substr($nombre, 0, 1))) ?></span>
      <span class="usuario-nombre"><?= $this->h($nombre) ?></span>
    </a>
    <a class="salir" href="matarsesion.php" title="Cerrar sesión"><?= $this->icono('salir') ?><span>Salir</span></a>
  </div>
</header>
<div class="contenedor">
<?php // Menú lateral: Inicio, las secciones con sus tablas, Administración (solo si tiene permiso) y Cuenta.
      // La clase "activo" marca la pantalla en la que estamos ?>
<nav class="menu">
  <a class="menu-enlace<?= $pantalla === 'inicio' ? ' activo' : '' ?>" href="index.php"><?= $this->icono('inicio') ?>Inicio</a>
  <?php foreach (self::SECCIONES as $seccion => $deLaSeccion):
          $visibles = array_values(array_intersect($deLaSeccion, $tablas));   // solo las que puede ver su rol
          if (!$visibles) continue; ?>
    <div class="menu-titulo"><?= $this->h($seccion) ?></div>
    <?php foreach ($visibles as $t): ?>
      <a class="menu-enlace<?= $pantalla === $t ? ' activo' : '' ?>" href="?tabla=<?= urlencode($t) ?>"><?= $this->icono($t) ?><?= $this->h($this->nombreTabla($t)) ?></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <?php if ($esAdmin || in_array('usuarios', $tablas)): ?>
    <div class="menu-titulo">Administración</div>
    <?php if (in_array('usuarios', $tablas)): ?>
      <a class="menu-enlace<?= $pantalla === 'usuarios' ? ' activo' : '' ?>" href="?tabla=usuarios"><?= $this->icono('usuarios') ?>Usuarios</a>
    <?php endif; ?>
    <?php if ($esAdmin): ?>
      <a class="menu-enlace<?= $pantalla === 'permisos' ? ' activo' : '' ?>" href="?ver=permisos"><?= $this->icono('permisos') ?>Permisos</a>
      <a class="menu-enlace<?= $pantalla === 'actividad' ? ' activo' : '' ?>" href="?ver=actividad"><?= $this->icono('actividad') ?>Actividad</a>
    <?php endif; ?>
  <?php endif; ?>
  <div class="menu-titulo">Cuenta</div>
  <a class="menu-enlace<?= $pantalla === 'perfil' ? ' activo' : '' ?>" href="?ver=perfil"><?= $this->icono('perfil') ?>Mi cuenta</a>
</nav>
<section class="contenido">
<?php if (isset(self::NOMBRES_TABLAS[$pantalla]) && isset($_GET['tabla'])): // título de las pantallas de tablas ?>
<div class="titulo-pagina">
  <div>
    <h1><?= $this->icono($pantalla) ?><?= $this->h($this->nombreTabla($pantalla)) ?></h1>
    <p><?= $this->h(self::DESCRIPCIONES[$pantalla] ?? '') ?></p>
  </div>
  <div class="botones">
  <?php if ($accion === 'listar'): ?>
    <?php // Mejora: exportar con los mismos filtros que se están viendo ?>
    <a class="boton" href="<?= $this->h($this->enlace(['ver' => 'exportar', 'pagina' => null])) ?>"><?= $this->icono('descargar') ?>Exportar CSV</a>
    <a class="boton boton-primario" href="?tabla=<?= urlencode($pantalla) ?>&accion=nuevo"><?= $this->icono('mas') ?>Añadir</a>
  <?php else: ?>
    <a class="boton" href="?tabla=<?= urlencode($pantalla) ?>">← Volver al listado</a>
  <?php endif; ?>
  </div>
</div>
<?php endif;
    }

    // Cierra las etiquetas que abrió abrePanel
    public function cierraPanel(): void { echo '</section></div>'; }

    // Mensaje cuando se pide algo que no existe o que el rol no puede ver
    public function noEncontrado(): void {
        echo '<div class="caja vacio">No se ha encontrado lo que buscas o no tienes permiso para verlo. <a href="index.php">Volver al inicio</a></div>';
    }

    // ================================================================
    //  Listado de una tabla
    // ================================================================

    // Buscador y filtros (van por GET para que queden en la URL)
    private function filtros(array $e): void {
        // Solo enseño los filtros de fecha si la tabla tiene columna fecha.
        // $hayFiltro sirve para enseñar el enlace "Quitar filtros"
        $tieneFecha = in_array('fecha', array_column($e['campos'], 'name'));
        $hayFiltro = $e['buscar'] !== '' || array_filter($e['filtros']); ?>
<form class="filtros" method="GET">
  <?php // Campos ocultos: la tabla y el orden actual, para no perderlos al filtrar ?>
  <input type="hidden" name="tabla" value="<?= $this->h($e['tabla']) ?>">
  <?php if ($e['orden'] !== ''): ?><input type="hidden" name="orden" value="<?= $this->h($e['orden']) ?>"><input type="hidden" name="dir" value="<?= $this->h($e['dir']) ?>"><?php endif; ?>
  <input type="search" name="buscar" value="<?= $this->h($e['buscar']) ?>" placeholder="Buscar en <?= $this->h(mb_strtolower($this->nombreTabla($e['tabla']))) ?>...">
  <?php if ($e['estados']): // Mejora: filtro por estado ?>
    <select name="estado">
      <option value="">Todos los estados</option>
      <?php foreach ($e['estados'] as $est): ?>
        <option value="<?= $this->h($est) ?>" <?= $e['filtros']['estado'] === $est ? 'selected' : '' ?>><?= $this->h($est) ?></option>
      <?php endforeach; ?>
    </select>
  <?php endif; ?>
  <?php if ($tieneFecha): // Mejora: filtro por fechas ?>
    <label class="filtro-fecha">Desde <input type="date" name="desde" value="<?= $this->h($e['filtros']['desde']) ?>"></label>
    <label class="filtro-fecha">Hasta <input type="date" name="hasta" value="<?= $this->h($e['filtros']['hasta']) ?>"></label>
  <?php endif; ?>
  <button class="boton" type="submit">Filtrar</button>
  <?php if ($hayFiltro): ?><a class="quitar" href="?tabla=<?= urlencode($e['tabla']) ?>">Quitar filtros</a><?php endif; ?>
  <span class="contador"><?= $e['total'] ?> registro<?= $e['total'] === 1 ? '' : 's' ?></span>
</form>
<?php }

    // Paginación (lleva la búsqueda, los filtros y el orden)
    private function paginacion(int $pagina, int $paginas): void {
        if ($paginas <= 1) return;
        // ‹ página anterior, un enlace por cada página y › siguiente. La actual lleva la clase "actual"
        echo '<div class="paginacion">';
        if ($pagina > 1) echo '<a href="' . $this->h($this->enlace(['pagina' => $pagina - 1])) . '">‹</a>';
        for ($i = 1; $i <= $paginas; $i++) {
            $clase = $i === $pagina ? ' class="actual"' : '';
            echo '<a' . $clase . ' href="' . $this->h($this->enlace(['pagina' => $i])) . '">' . $i . '</a>';
        }
        if ($pagina < $paginas) echo '<a href="' . $this->h($this->enlace(['pagina' => $pagina + 1])) . '">›</a>';
        echo '</div>';
    }

    // Listado de una tabla: filtros, cabecera con las columnas, una fila por registro
    // con sus botones (Ver/Imprimir, Editar, Eliminar) y la paginación debajo
    public function pintaTabla(array $e): void {
        $tabla = $e['tabla'];
        $pk = $e['pk'];
        $this->filtros($e); ?>
<div class="caja tabla-contenedor"><table>
<thead><tr>
<?php foreach ($e['campos'] as $c):
        // Mejora: ordenar pulsando la cabecera. Si ya está ordenado por esa columna, cambio el sentido
        $n = $c['name'];
        $activa = $e['orden'] === $n;
        $dir = ($activa && $e['dir'] === 'ASC') ? 'DESC' : 'ASC';
        $flecha = $activa ? ($e['dir'] === 'ASC' ? ' ↑' : ' ↓') : ''; ?>
  <th><a class="<?= $activa ? 'ordenada' : '' ?>" href="<?= $this->h($this->enlace(['orden' => $n, 'dir' => $dir, 'pagina' => null])) ?>"><?= $this->h($this->etiqueta($n)) ?><?= $flecha ?></a></th>
<?php endforeach; ?>
  <th class="th-acciones">Acciones</th>
</tr></thead>
<tbody>
<?php // Si no hay registros, una fila que ocupa todas las columnas (colspan) con el aviso ?>
<?php if (!$e['datos']): ?>
  <tr><td colspan="<?= count($e['campos']) + 1 ?>" class="vacio">No hay registros<?= $e['buscar'] !== '' || array_filter($e['filtros']) ? ' con estos filtros' : '' ?>.</td></tr>
<?php endif; ?>
<?php // Una fila por registro y una celda por columna (valorCelda decide cómo se enseña cada valor) ?>
<?php foreach ($e['datos'] as $fila): ?>
  <tr>
  <?php foreach ($e['campos'] as $c): ?>
    <td><?= $this->valorCelda($tabla, $c['name'], $fila[$c['name']] ?? null, $e['opciones']) ?></td>
  <?php endforeach; ?>
    <td class="acciones">
    <?php if ($tabla === 'pedidos'): // Mejora: ficha del pedido ?>
      <a class="accion" href="?ver=pedido&id=<?= urlencode((string)$fila['id']) ?>"><?= $this->icono('ver') ?>Ver</a>
    <?php elseif ($tabla === 'facturas'): // Mejora: factura imprimible ?>
      <a class="accion" href="?ver=factura&factura=<?= urlencode((string)$fila['id']) ?>" target="_blank"><?= $this->icono('imprimir') ?>Imprimir</a>
    <?php endif; ?>
    <?php if ($pk): ?>
      <a class="accion" href="?tabla=<?= urlencode($tabla) ?>&accion=editar&id=<?= urlencode((string)$fila[$pk]) ?>">Editar</a>
      <?php // Eliminar va por POST (con el token) y pide confirmación con confirm() de JavaScript ?>
      <form method="POST" class="form-eliminar" onsubmit="return confirm('¿Seguro que quieres eliminar este registro?')">
        <?= $this->campoToken() ?>
        <input type="hidden" name="eliminar" value="<?= $this->h($fila[$pk]) ?>">
        <button type="submit" class="accion accion-peligro">Eliminar</button>
      </form>
    <?php endif; ?>
    </td>
  </tr>
<?php endforeach; ?>
</tbody></table></div>
<?php $this->paginacion($e['pagina'], $e['paginas']);
    }

    // ================================================================
    //  Formulario
    // ================================================================

    // Tipo de input según la columna (el navegador ayuda: teclado numérico, calendario...)
    private function tipoInput(array $campo): string {
        $nombre = $campo['name'];
        $tipo = strtoupper($campo['type']);
        if ($nombre === 'contrasena') return 'password';
        if ($nombre === 'email') return 'email';
        if ($nombre === 'telefono') return 'tel';
        if (str_contains($nombre, 'fecha')) return 'date';
        if ($tipo === 'INTEGER' || $tipo === 'REAL') return 'number';
        return 'text';
    }

    // Formulario para añadir o editar un registro: un campo por columna.
    // Cada campo puede ser: calculado (solo lectura), desplegable o un input normal
    public function pintaFormulario(array $e): void {
        $editando = $e['accion'] === 'editar';
        $pk = $e['pk'];
        $registro = $e['registro']; ?>
<div class="caja formulario-caja">
<h2><?= $editando ? 'Editar registro' : 'Nuevo registro' ?> <span class="tenue">· <?= $this->h($this->nombreTabla($e['tabla'])) ?></span></h2>
<form method="POST" class="formulario" novalidate>
<?= $this->campoToken() ?>
<?php foreach ($e['campos'] as $c):
        // Para cada columna preparo: nombre, tipo de input, valor actual, si es obligatoria,
        // si tiene error y si se calcula sola
        $n = $c['name'];
        $tipo = $this->tipoInput($c);
        $valor = $registro[$n] ?? '';
        if ($tipo === 'password') $valor = '';      // la contraseña nunca se rellena
        $obligatorio = ($c['notnull'] == 1 && $n !== $pk) || ($e['tabla'] === 'lineas_pedido' && in_array($n, ['pedido_id', 'producto_id', 'cantidad']));
        $error = $e['errores'][$n] ?? '';
        $calculado = in_array($n, $e['calculados'], true);

        if ($n === $pk && !$editando) continue;     // al crear, la clave la pone SQLite: no la enseño ?>
  <div class="campo<?= $error ? ' con-error' : '' ?>">
    <label for="campo_<?= $this->h($n) ?>"><?= $this->h($this->etiqueta($n)) ?><?= $obligatorio ? ' <span class="obligatorio">*</span>' : '' ?></label>
    <?php if ($calculado): // Mejora: campos que se calculan solos ?>
      <input id="campo_<?= $this->h($n) ?>" type="text" value="<?= $this->h(in_array($n, self::DINERO) && $valor !== '' ? $this->euros($valor) : $valor) ?>" placeholder="Se calcula solo" readonly>
      <small class="ayuda">Se calcula automáticamente.</small>
    <?php elseif (isset($e['opciones'][$n])): // Mejora: desplegable en vez de escribir el número ?>
      <select id="campo_<?= $this->h($n) ?>" name="<?= $this->h($n) ?>" <?= $obligatorio ? 'required' : '' ?>>
        <option value="">— Elige una opción —</option>
        <?php foreach ($e['opciones'][$n] as $id => $texto): ?>
          <option value="<?= $this->h($id) ?>" <?= (string)$valor === (string)$id ? 'selected' : '' ?>><?= $this->h($texto) ?></option>
        <?php endforeach; ?>
      </select>
    <?php else: ?>
      <input id="campo_<?= $this->h($n) ?>" type="<?= $tipo ?>" <?= strtoupper($c['type']) === 'REAL' ? 'step="0.01"' : '' ?>
        name="<?= $this->h($n) ?>" value="<?= $this->h($valor) ?>"
        <?= ($editando && $n === $pk) ? 'readonly' : '' ?> <?= $obligatorio ? 'required' : '' ?>
        <?= ($tipo === 'password' && $editando) ? 'placeholder="Déjalo vacío para no cambiarla"' : '' ?>
        <?= ($e['tabla'] === 'lineas_pedido' && $n === 'precio_unitario') ? 'placeholder="Vacío = precio del producto"' : '' ?>
        <?= ($e['tabla'] === 'facturas' && $n === 'numero' && !$editando) ? 'placeholder="Vacío = número automático"' : '' ?>>
    <?php endif; ?>
    <?php if ($error): // Mejora: el error junto a su campo ?><small class="error"><?= $this->h($error) ?></small><?php endif; ?>
  </div>
<?php endforeach; ?>
  <?php // El botón se llama "actualizar" o "insertar": así el controlador sabe qué hacer ?>
  <div class="formulario-botones">
    <button class="boton boton-primario" type="submit" name="<?= $editando ? 'actualizar' : 'insertar' ?>" value="1"><?= $editando ? 'Guardar cambios' : 'Añadir registro' ?></button>
    <a class="boton" href="?tabla=<?= urlencode($e['tabla']) ?>">Cancelar</a>
  </div>
</form></div>
<?php }

    // ================================================================
    //  Mejora: ficha de pedido
    // ================================================================
    // Ficha completa de un pedido: título con su estado, tres tarjetas (cliente, total y factura),
    // la tabla de productos con base, IVA y total, y la tabla de pagos.
    // $pagado = suma de los importes de todos los pagos
    public function pintaFichaPedido(array $p, bool $puedeLineas, bool $puedePagos): void {
        $factura = $p['factura'];
        $pagado = array_sum(array_column($p['pagos'], 'importe')); ?>
<div class="titulo-pagina">
  <div>
    <h1><?= $this->icono('pedidos') ?>Pedido <?= (int)$p['id'] ?> <?= $this->estado((string)$p['estado']) ?></h1>
    <p>Hecho el <?= $this->fecha($p['fecha']) ?><?= $p['empleado'] ? ' · atendido por ' . $this->h($p['empleado']) : '' ?></p>
  </div>
  <div class="botones">
    <a class="boton" href="?tabla=pedidos">← Pedidos</a>
    <a class="boton" href="?tabla=pedidos&accion=editar&id=<?= (int)$p['id'] ?>">Editar pedido</a>
    <?php if ($factura): ?>
      <a class="boton boton-primario" href="?ver=factura&pedido=<?= (int)$p['id'] ?>" target="_blank"><?= $this->icono('imprimir') ?>Imprimir factura</a>
    <?php endif; ?>
  </div>
</div>

<?php // Tres tarjetas con el cliente, el total del pedido y la factura (o un enlace para crearla) ?>
<div class="ficha-datos">
  <div class="caja">
    <h3>Cliente</h3>
    <p class="ficha-grande"><?= $this->h($p['cliente'] ?: 'Sin cliente') ?></p>
    <p class="tenue"><?= $this->h($p['email']) ?><?= $p['telefono'] ? ' · ' . $this->h($p['telefono']) : '' ?></p>
    <p class="tenue"><?= $this->h(trim(($p['direccion'] ?? '') . ', ' . ($p['codigo_postal'] ?? '') . ' ' . ($p['ciudad'] ?? ''), ', ')) ?></p>
  </div>
  <div class="caja">
    <h3>Total del pedido</h3>
    <p class="ficha-grande"><?= $this->euros($p['total']) ?></p>
    <p class="tenue"><?= count($p['lineas']) ?> producto<?= count($p['lineas']) === 1 ? '' : 's' ?> · IVA incluido</p>
  </div>
  <div class="caja">
    <h3>Factura</h3>
    <?php if ($factura): ?>
      <p class="ficha-grande"><?= $this->h($factura['numero']) ?> <?= $this->estado((string)$factura['estado']) ?></p>
      <p class="tenue">Cobrado <?= $this->euros($pagado) ?> de <?= $this->euros($factura['total']) ?></p>
    <?php else: ?>
      <p class="ficha-grande tenue">Sin factura</p>
      <a href="?tabla=facturas&accion=nuevo&pedido_id=<?= (int)$p['id'] ?>">Crear factura →</a>
    <?php endif; ?>
  </div>
</div>

<div class="caja tabla-contenedor">
  <div class="caja-cabecera">
    <h3>Productos</h3>
    <?php if ($puedeLineas): ?><a class="boton boton-pequeno" href="?tabla=lineas_pedido&accion=nuevo&pedido_id=<?= (int)$p['id'] ?>"><?= $this->icono('mas') ?>Añadir producto</a><?php endif; ?>
  </div>
  <table>
    <thead><tr><th>Producto</th><th class="derecha">Cantidad</th><th class="derecha">Precio</th><th class="derecha">Importe</th></tr></thead>
    <tbody>
    <?php if (!$p['lineas']): ?><tr><td colspan="4" class="vacio">Este pedido todavía no tiene productos.</td></tr><?php endif; ?>
    <?php foreach ($p['lineas'] as $l): ?>
      <tr><td><?= $this->h($l['producto']) ?></td><td class="derecha"><?= (int)$l['cantidad'] ?></td>
          <td class="derecha"><?= $this->euros($l['precio_unitario']) ?></td><td class="derecha"><strong><?= $this->euros($l['importe']) ?></strong></td></tr>
    <?php endforeach; ?>
    </tbody>
    <?php // Pagos de la factura. El botón "Registrar pago" ya lleva en la URL lo que falta por cobrar ?>
    <?php if ($factura): ?>
    <tfoot>
      <tr><td colspan="3" class="derecha">Base imponible</td><td class="derecha"><?= $this->euros($factura['base_imponible']) ?></td></tr>
      <tr><td colspan="3" class="derecha">IVA (21 %)</td><td class="derecha"><?= $this->euros($factura['iva']) ?></td></tr>
      <tr class="fila-total"><td colspan="3" class="derecha">Total</td><td class="derecha"><?= $this->euros($factura['total']) ?></td></tr>
    </tfoot>
    <?php endif; ?>
  </table>
</div>

<?php if ($factura): ?>
<?php // Productos del pedido. Si tiene factura, debajo salen base imponible, IVA y total (tfoot) ?>
<div class="caja tabla-contenedor">
  <div class="caja-cabecera">
    <h3>Pagos</h3>
    <?php if ($puedePagos && $factura['estado'] !== 'Pagada'): ?><a class="boton boton-pequeno" href="?tabla=pagos&accion=nuevo&factura_id=<?= (int)$factura['id'] ?>&importe=<?= round($factura['total'] - $pagado, 2) ?>"><?= $this->icono('mas') ?>Registrar pago</a><?php endif; ?>
  </div>
  <table>
    <thead><tr><th>Fecha</th><th>Método</th><th>Referencia</th><th class="derecha">Importe</th></tr></thead>
    <tbody>
    <?php if (!$p['pagos']): ?><tr><td colspan="4" class="vacio">Todavía no se ha cobrado nada.</td></tr><?php endif; ?>
    <?php foreach ($p['pagos'] as $pago): ?>
      <tr><td><?= $this->fecha($pago['fecha']) ?></td><td><?= $this->h($pago['metodo']) ?></td><td><?= $this->h($pago['referencia']) ?></td><td class="derecha"><?= $this->euros($pago['importe']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif;
    }

    // ================================================================
    //  Mejora: factura imprimible (página aparte, se puede guardar como PDF)
    // ================================================================
    // Factura en una página aparte con estilo de papel. Los botones llevan la clase "no-imprimir"
    // y el CSS (@media print) los esconde al imprimir
    public function pintaFactura(array $p): void {
        $f = $p['factura'];
        if (!$f) { $this->noEncontrado(); return; } ?>
<div class="factura">
  <div class="factura-botones no-imprimir">
    <button class="boton boton-primario" type="button" onclick="window.print()"><?= $this->icono('imprimir') ?>Imprimir o guardar como PDF</button>
    <a class="boton" href="index.php?ver=pedido&id=<?= (int)$p['id'] ?>">Volver al pedido</a>
  </div>
  <div class="factura-hoja">
    <div class="factura-cabecera">
      <div>
        <div class="factura-logo"><span class="marca-logo">S</span> ScarletRed S.L.</div>
        <p>C/ Colón 22, 46004 València<br>CIF B12345678 · info@scarletred.es</p>
      </div>
      <div class="factura-titulo">
        <h1>FACTURA</h1>
        <p><strong><?= $this->h($f['numero']) ?></strong><br>Fecha: <?= $this->fecha($f['fecha']) ?><br>Pedido: <?= (int)$p['id'] ?></p>
      </div>
    </div>
    <div class="factura-cliente">
      <h3>Facturar a</h3>
      <p><strong><?= $this->h($p['cliente']) ?></strong><br>
         <?= $this->h($p['direccion']) ?><br>
         <?= $this->h($p['codigo_postal']) ?> <?= $this->h($p['ciudad']) ?><?= $p['provincia'] ? ' (' . $this->h($p['provincia']) . ')' : '' ?><br>
         <?= $this->h($p['email']) ?></p>
    </div>
    <table class="factura-tabla">
      <thead><tr><th>Concepto</th><th class="derecha">Cantidad</th><th class="derecha">Precio</th><th class="derecha">Importe</th></tr></thead>
      <tbody>
      <?php foreach ($p['lineas'] as $l): ?>
        <tr><td><?= $this->h($l['producto']) ?></td><td class="derecha"><?= (int)$l['cantidad'] ?></td><td class="derecha"><?= $this->euros($l['precio_unitario']) ?></td><td class="derecha"><?= $this->euros($l['importe']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="factura-totales">
      <div><span>Base imponible</span><span><?= $this->euros($f['base_imponible']) ?></span></div>
      <div><span>IVA 21 %</span><span><?= $this->euros($f['iva']) ?></span></div>
      <div class="factura-total"><span>Total</span><span><?= $this->euros($f['total']) ?></span></div>
    </div>
    <p class="factura-estado">Estado: <?= $this->estado((string)$f['estado']) ?></p>
    <p class="factura-pie">Los precios incluyen IVA. Gracias por confiar en ScarletRed.</p>
  </div>
</div>
<?php }

    // ================================================================
    //  Mejora: pantalla de Inicio con cifras, gráfica y alertas
    // ================================================================

    // Gráfica de barras dibujada con SVG (sin librerías): una barra por día
    private function graficaVentas(array $ventas): string {
        if (!$ventas) return '<p class="vacio">Todavía no hay ventas.</p>';
        // Medidas del dibujo y el total más alto (las barras se calculan en proporción a él).
        // ?: 1 evita dividir entre 0 si todas las ventas fueran 0
        $ancho = 640; $alto = 220; $margen = 30;
        $maximo = max(array_column($ventas, 'total')) ?: 1;
        $hueco = ($ancho - $margen) / count($ventas);             // espacio para cada barra
        // En SVG la y crece hacia abajo: por eso la barra empieza en $alto - $h
        $svg = '<svg class="grafica" viewBox="0 0 ' . $ancho . ' ' . ($alto + 30) . '" role="img" aria-label="Ventas por día">';
        foreach ([0, 0.5, 1] as $parte) {                          // líneas de guía al 0 %, 50 % y 100 %
            $y = $alto - $parte * ($alto - 20);
            $svg .= '<line x1="' . $margen . '" x2="' . $ancho . '" y1="' . $y . '" y2="' . $y . '" class="guia"/>';
            $svg .= '<text x="' . ($margen - 4) . '" y="' . ($y + 4) . '" class="eje" text-anchor="end">' . round($maximo * $parte / 1000, 1) . 'k</text>';
        }
        foreach ($ventas as $i => $v) {
            $h = ($v['total'] / $maximo) * ($alto - 20);            // regla de tres: altura proporcional al total
            $x = $margen + $i * $hueco + $hueco * 0.15;
            $svg .= '<rect class="barra" x="' . round($x, 1) . '" y="' . round($alto - $h, 1) . '" width="' . round($hueco * 0.7, 1) . '" height="' . round($h, 1) . '" rx="3">'
                  . '<title>' . $this->fecha($v['dia']) . ': ' . $this->euros($v['total']) . '</title></rect>';
            if ($i % 3 === 0) {                                     // pongo la fecha cada 3 barras para que no se pisen
                $svg .= '<text x="' . round($x + $hueco * 0.35, 1) . '" y="' . ($alto + 18) . '" class="eje" text-anchor="middle">' . date('d/m', strtotime($v['dia'])) . '</text>';
            }
        }
        return $svg . '</svg>';
    }

    // Pantalla de Inicio. Cada bloque solo sale si el controlador ha mandado sus datos
    // (es decir, si el rol del usuario puede ver esa tabla)
    public function pintaInicio(string $nombre, array $d): void { ?>
<div class="bienvenida">
  <h1>Hola, <?= $this->h($nombre) ?></h1>
  <p>Resumen de la empresa a <?= date('d/m/Y') ?>.</p>
</div>

<?php // Cifras de arriba: facturado, pendiente de cobro (enlace al filtro), pedidos y clientes ?>
<?php if (isset($d['cifras'])): $c = $d['cifras']; ?>
<div class="cifras">
  <div class="cifra"><span>Facturado</span><strong><?= $this->euros($c['facturado']) ?></strong></div>
  <a class="cifra cifra-alerta" href="?tabla=facturas&estado=Pendiente"><span>Pendiente de cobro</span><strong><?= $this->euros($c['pendiente']) ?></strong><small><?= (int)$c['facturas_pendientes'] ?> facturas sin cobrar</small></a>
  <?php if (isset($d['resumen']['pedidos'])): ?><a class="cifra" href="?tabla=pedidos"><span>Pedidos</span><strong><?= $d['resumen']['pedidos'] ?></strong></a><?php endif; ?>
  <?php if (isset($d['resumen']['clientes'])): ?><a class="cifra" href="?tabla=clientes"><span>Clientes</span><strong><?= $d['resumen']['clientes'] ?></strong></a><?php endif; ?>
</div>
<?php endif; ?>

<div class="inicio-rejilla">
  <?php if (isset($d['ventas'])): ?>
  <div class="caja caja-ancha">
    <h3>Ventas por día</h3>
    <?= $this->graficaVentas($d['ventas']) ?>
  </div>
  <div class="caja">
    <h3>Más vendidos</h3>
    <?php $maxUnidades = max(array_column($d['masVendidos'], 'unidades') ?: [1]); ?>
    <?php foreach ($d['masVendidos'] as $p): // barras horizontales con CSS: el ancho es el % respecto al primero ?>
      <div class="barra-h">
        <div class="barra-h-texto"><span><?= $this->h($p['nombre']) ?></span><span><?= (int)$p['unidades'] ?> uds.</span></div>
        <div class="barra-h-fondo"><div class="barra-h-relleno" style="width: <?= round($p['unidades'] / $maxUnidades * 100) ?>%"></div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php // Lista de productos con poco stock; cada uno enlaza a su formulario para editarlo ?>
  <?php if (isset($d['stockBajo'])): ?>
  <div class="caja">
    <h3><?= $this->icono('alerta') ?>Stock bajo <span class="tenue">(menos de <?= VelnoraModelo::STOCK_MINIMO ?>)</span></h3>
    <?php if (!$d['stockBajo']): ?><p class="tenue">Todo el stock está bien.</p><?php endif; ?>
    <ul class="lista">
    <?php foreach ($d['stockBajo'] as $p): ?>
      <li><a href="?tabla=productos&accion=editar&id=<?= (int)$p['id'] ?>"><?= $this->h($p['nombre']) ?></a><span class="estado estado-rojo"><?= (int)$p['stock'] ?> uds.</span></li>
    <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <?php // Facturas sin cobrar; cada una enlaza a la ficha de su pedido ?>
  <?php if (isset($d['pendientes'])): ?>
  <div class="caja">
    <h3>Facturas sin cobrar</h3>
    <?php if (!$d['pendientes']): ?><p class="tenue">No hay facturas pendientes.</p><?php endif; ?>
    <ul class="lista">
    <?php foreach ($d['pendientes'] as $f): ?>
      <li><a href="?ver=pedido&id=<?= (int)$f['pedido_id'] ?>"><?= $this->h($f['numero']) ?> · <?= $this->h($f['cliente']) ?></a><strong><?= $this->euros($f['total']) ?></strong></li>
    <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <?php // Últimas acciones del historial (solo las ve el administrador) ?>
  <?php if ($d['ultimas']): ?>
  <div class="caja">
    <h3>Últimas acciones</h3>
    <ul class="lista">
    <?php foreach ($d['ultimas'] as $f): ?>
      <li><span><span class="etiqueta etiqueta-<?= $this->h($f['accion']) ?>"><?= $this->h($f['accion']) ?></span> <?= $this->h($f['usuario']) ?><?= $f['tabla'] !== '-' ? ' · ' . $this->h($this->nombreTabla($f['tabla'])) : '' ?></span><span class="tenue"><?= $this->fecha($f['fecha']) ?></span></li>
    <?php endforeach; ?>
    </ul>
    <a href="?ver=actividad">Ver toda la actividad →</a>
  </div>
  <?php endif; ?>
</div>

<?php // Una tarjeta por cada tabla que puede ver, con su número de registros ?>
<h2 class="subtitulo">Tus tablas</h2>
<div class="tarjetas">
<?php foreach ($d['resumen'] as $tabla => $total): ?>
  <a class="tarjeta" href="?tabla=<?= urlencode($tabla) ?>">
    <?= $this->icono($tabla) ?>
    <span class="tarjeta-numero"><?= $total ?></span>
    <span class="tarjeta-nombre"><?= $this->h($this->nombreTabla($tabla)) ?></span>
  </a>
<?php endforeach; ?>
</div>
<?php }

    // ================================================================
    //  Mejora: permisos de cada rol
    // ================================================================
    // Tabla de permisos: una fila por tabla y una columna por rol, con casillas.
    // La última columna sirve para crear un rol nuevo ($siguiente = el número de rol que toca)
    public function pintaPermisos(array $roles, array $tablasDatos, array $nombresRoles): void {
        $siguiente = $roles ? max(array_keys($roles)) + 1 : 3; ?>
<div class="titulo-pagina"><div><h1><?= $this->icono('permisos') ?>Permisos</h1><p>Marca qué tablas puede ver cada rol. Los usuarios se crean en <a href="?tabla=usuarios">Usuarios</a>.</p></div></div>
<form method="POST" class="caja tabla-contenedor">
  <?= $this->campoToken() ?>
  <table class="tabla-permisos">
    <thead><tr><th>Tabla</th>
      <?php foreach ($roles as $idrol => $rol): ?>
        <th class="centro"><?= $this->h($nombresRoles[$idrol] ?? 'Rol ' . $idrol) ?><br><small class="tenue"><?= $rol['usuarios'] ? $this->h(implode(', ', $rol['usuarios'])) : 'sin usuarios' ?></small></th>
      <?php endforeach; ?>
      <th class="centro">Rol nuevo<br><input class="rol-nuevo" type="number" name="rol_nuevo" min="3" value="<?= $siguiente ?>"></th>
    </tr></thead>
    <tbody>
    <?php foreach ($tablasDatos as $tabla): ?>
      <tr><td><?= $this->icono($tabla) ?> <?= $this->h($this->nombreTabla($tabla)) ?></td>
      <?php foreach ($roles as $idrol => $rol): ?>
        <td class="centro">
          <?php if ($idrol === 1): // el administrador lo ve todo siempre ?>
            <input type="checkbox" checked disabled title="El administrador ve todas las tablas">
          <?php else: ?>
            <input type="checkbox" name="permisos[<?= $idrol ?>][]" value="<?= $this->h($tabla) ?>" <?= in_array($tabla, $rol['tablas'], true) ? 'checked' : '' ?>>
          <?php endif; ?>
        </td>
      <?php endforeach; ?>
        <td class="centro"><input type="checkbox" name="tablas_nuevo[]" value="<?= $this->h($tabla) ?>"></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php foreach ($roles as $idrol => $rol): // para que un rol sin ninguna casilla también se guarde (vacío) ?>
    <?php if ($idrol !== 1): ?><input type="hidden" name="permisos[<?= $idrol ?>][]" value=""><?php endif; ?>
  <?php endforeach; ?>
  <div class="formulario-botones"><button class="boton boton-primario" type="submit">Guardar permisos</button>
  <span class="tenue">El rol nuevo solo se crea si marcas alguna tabla. Después asígnaselo a un usuario.</span></div>
</form>
<?php }

    // ================================================================
    //  Mejora: Mi cuenta (cambiar la contraseña)
    // ================================================================
    // Mi cuenta: mis datos y el formulario para cambiar la contraseña (lo procesa procesaPerfil)
    public function pintaPerfil(string $usuario, string $nombre, string $rol): void { ?>
<div class="titulo-pagina"><div><h1><?= $this->icono('perfil') ?>Mi cuenta</h1><p>Tus datos y tu contraseña.</p></div></div>
<div class="ficha-datos">
  <div class="caja"><h3>Nombre</h3><p class="ficha-grande"><?= $this->h($nombre) ?></p></div>
  <div class="caja"><h3>Usuario</h3><p class="ficha-grande"><?= $this->h($usuario) ?></p></div>
  <div class="caja"><h3>Rol</h3><p class="ficha-grande"><?= $this->h($rol) ?></p></div>
</div>
<div class="caja formulario-caja">
  <h2>Cambiar contraseña</h2>
  <form method="POST" class="formulario formulario-una">
    <?= $this->campoToken() ?>
    <div class="campo"><label for="actual">Contraseña actual</label><input id="actual" type="password" name="actual" autocomplete="current-password" required></div>
    <div class="campo"><label for="nueva">Contraseña nueva</label><input id="nueva" type="password" name="nueva" minlength="6" autocomplete="new-password" required><small class="ayuda">Mínimo 6 caracteres.</small></div>
    <div class="campo"><label for="repite">Repite la contraseña nueva</label><input id="repite" type="password" name="repite" minlength="6" autocomplete="new-password" required></div>
    <div class="formulario-botones"><button class="boton boton-primario" type="submit">Cambiar contraseña</button></div>
  </form>
</div>
<?php }

    // Pantalla de actividad (ahora con el detalle de lo que cambió)
    // Tabla con el historial: fecha, usuario, acción, tabla, registro y qué cambió
    public function pintaActividad(array $filas): void { ?>
<div class="titulo-pagina"><div><h1><?= $this->icono('actividad') ?>Actividad</h1><p>Últimas 100 acciones realizadas en el panel.</p></div></div>
<div class="caja tabla-contenedor"><table>
<thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Tabla</th><th>Registro</th><th>Detalle</th></tr></thead>
<tbody>
<?php if (!$filas): ?><tr><td colspan="6" class="vacio">Todavía no hay actividad.</td></tr><?php endif; ?>
<?php foreach ($filas as $f): ?>
  <tr><td><?= $this->fecha($f['fecha']) ?></td><td><?= $this->h($f['usuario']) ?></td>
  <td><span class="etiqueta etiqueta-<?= $this->h($f['accion']) ?>"><?= $this->h($f['accion']) ?></span></td>
  <td><?= $f['tabla'] !== '-' ? $this->h($this->nombreTabla($f['tabla'])) : '—' ?></td><td><?= $this->h($f['registro']) ?></td>
  <td class="detalle"><?= $this->h($f['detalle'] ?? '') ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php }
}
