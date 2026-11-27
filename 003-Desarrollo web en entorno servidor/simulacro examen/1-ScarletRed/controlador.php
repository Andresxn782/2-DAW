<?php
/*
 * CONTROLADOR: recibe lo que llega por GET y POST, decide qué hacer y llama al modelo.
 *
 * Mejoras de la primera versión:
 *  - Eliminar por POST, mensajes de aviso en la sesión, try/catch y registro de actividad.
 *
 * Mejoras de la segunda versión:
 *  - Token CSRF en todos los formularios: un código secreto por sesión que solo tiene mi página.
 *  - La sesión se cierra sola tras 30 minutos sin hacer nada.
 *  - Validación por tipo de dato, con el error junto a cada campo y sin perder lo escrito.
 *  - Transacciones y cálculos automáticos (totales, IVA, estado de pago y stock).
 *  - No deja borrar un registro si otros dependen de él (por ejemplo, un cliente con pedidos).
 *  - Ordenar, filtrar, exportar a CSV, ficha de pedido, factura imprimible,
 *    permisos de cada rol y cambio de contraseña.
 */
class VelnoraControlador {
    private VelnoraModelo $modelo;

    // Minutos sin actividad antes de cerrar la sesión
    const MINUTOS_SESION = 30;

    // Mejora: columnas que se calculan solas. El usuario no las puede escribir.
    const CALCULADOS = [
        'pedidos'  => ['total'],
        'facturas' => ['base_imponible', 'iva', 'total', 'estado'],
    ];

    // Mejora: valores fijos para algunos desplegables
    const LISTAS = [
        'pedidos' => ['estado' => ['Pendiente', 'Preparando', 'Enviado', 'Entregado', 'Cancelado']],
        'pagos'   => ['metodo' => ['Transferencia', 'Tarjeta', 'Bizum', 'Efectivo']],
    ];

    // Nombre de cada rol (el resto se llaman "Rol 3", "Rol 4"...)
    const NOMBRES_ROLES = [1 => 'Administrador', 2 => 'Ventas'];

    // El controlador recibe el modelo ya creado (en index.php) y lo guarda para usarlo en todas sus funciones
    public function __construct(VelnoraModelo $modelo) {
        $this->modelo = $modelo;
    }

    // Devuelve el modelo, por si otra parte (la vista) necesita pedirle datos directamente
    public function modelo(): VelnoraModelo { return $this->modelo; }

    // ================================================================
    //  Sesión y seguridad
    // ================================================================

    // Comprueba usuario y contraseña. Si son correctos, guarda sus datos en la sesión.
    public function login(string $usuario, string $contrasena): bool {
        $fila = $this->modelo->autentica($usuario, $contrasena);
        if (!$fila) return false;
        session_regenerate_id(true);                // nuevo id de sesión al entrar (evita el robo de sesión)
        // Guardo en la sesión lo que necesito en las demás páginas: la "llave" que dice que ha entrado,
        // su rol (para los permisos), su nombre (para la cabecera), su usuario y la hora de su última acción
        $_SESSION['llave'] = 'velnora';
        $_SESSION['rol'] = $fila['rol'];
        $_SESSION['nombre'] = $fila['nombre'];
        $_SESSION['usuario'] = $fila['usuario'];
        $_SESSION['ultima_actividad'] = time();
        $this->modelo->registraActividad($fila['usuario'], 'login', '-', '-');
        return true;
    }

    // Cierra la sesión
    // Cierra la sesión: apunta la salida en la actividad, vacía $_SESSION,
    // borra la cookie de la sesión del navegador (poniéndole una fecha pasada) y destruye la sesión
    public function logout(): void {
        if (isset($_SESSION['usuario'])) {
            $this->modelo->registraActividad($_SESSION['usuario'], 'logout', '-', '-');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    // ¿Ha hecho login? Lo sé porque al entrar guardé la "llave" en la sesión
    public function haEntrado(): bool {
        return isset($_SESSION['llave']);
    }

    // Mejora: si lleva más de 30 minutos sin hacer nada, cierro la sesión.
    // Devuelve true si ha caducado.
    public function sesionCaducada(): bool {
        if (!$this->haEntrado()) return false;
        // time() da los segundos actuales: si desde la última acción han pasado más de
        // MINUTOS_SESION × 60 segundos, cierro la sesión y devuelvo true (caducada)
        $ultima = $_SESSION['ultima_actividad'] ?? time();
        if (time() - $ultima > self::MINUTOS_SESION * 60) {
            $this->logout();
            return true;
        }
        $_SESSION['ultima_actividad'] = time();     // ha hecho algo: vuelvo a empezar a contar
        return false;
    }

    // Mejora: token CSRF. Creo un código aleatorio por sesión y lo pongo oculto en cada formulario.
    // Si alguien prepara otra web que envía un formulario a la mía, no sabe el código y lo rechazo.
    public function preparaToken(): void {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));   // 64 caracteres aleatorios
        }
    }

    // Compruebo el token de un formulario. hash_equals compara sin dar pistas por el tiempo que tarda.
    public function tokenValido(): bool {
        return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
    }

    // El rol 1 es el administrador
    public function esAdmin(): bool {
        return isset($_SESSION['rol']) && $_SESSION['rol'] == 1;
    }

    // Nombre que se enseña de un rol: 1 -> "Administrador", 2 -> "Ventas", el resto "Rol N"
    public function nombreRol(mixed $rol): string {
        return self::NOMBRES_ROLES[(int)$rol] ?? 'Rol ' . (int)$rol;
    }

    // Tablas que puede ver el usuario que ha entrado
    public function tablasPermitidas(): array {
        return $this->modelo->dameTablasRol($_SESSION['rol'] ?? '');
    }

    // ¿Puede el usuario que ha entrado ver esta tabla? (está en la lista de su rol)
    public function puedeVer(string $tabla): bool {
        return in_array($tabla, $this->tablasPermitidas(), true);
    }

    // Lee ?tabla= de la URL. Si pide una tabla que su rol no puede ver, le doy la primera de su lista.
    public function tablaSolicitada(): string {
        $permitidas = $this->tablasPermitidas();
        $tabla = $_GET['tabla'] ?? ($permitidas[0] ?? 'clientes');
        if (!in_array($tabla, $permitidas, true)) $tabla = $permitidas[0] ?? 'clientes';
        return $tabla;
    }

    // Avisos que se enseñan después de redirigir
    // Guardo el aviso en la sesión porque justo después redirijo a otra página:
    // así el aviso "sobrevive" a la redirección y se enseña en la página siguiente
    private function ponMensaje(string $tipo, string $texto): void {
        $_SESSION['mensaje'] = ['tipo' => $tipo, 'texto' => $texto];
    }

    // Lee el aviso y lo borra de la sesión (para que solo salga una vez)
    public function tomaMensaje(): ?array {
        $mensaje = $_SESSION['mensaje'] ?? null;
        unset($_SESSION['mensaje']);
        return $mensaje;
    }

    // Usuario que ha entrado (para apuntarlo en la actividad)
    private function usuario(): string {
        return $_SESSION['usuario'] ?? 'desconocido';
    }

    // ================================================================
    //  CRUD de las tablas
    // ================================================================

    // Opciones de los desplegables de una tabla: claves ajenas, listas fijas y roles
    public function opcionesTabla(string $tabla): array {
        $opciones = [];
        // 1) Claves ajenas: por ejemplo cliente_id -> lista de clientes de la tabla clientes
        foreach ($this->modelo->dameClavesAjenas($tabla) as $columna => $destino) {
            $opciones[$columna] = $this->modelo->dameOpciones($destino['tabla'], $destino['campo']);
        }
        // 2) Listas fijas (estado del pedido, método de pago)
        foreach (self::LISTAS[$tabla] ?? [] as $columna => $valores) {
            $opciones[$columna] = array_combine($valores, $valores);   // ['Pendiente' => 'Pendiente', ...]
        }
        // 3) En usuarios, la columna rol es una lista con los roles que existen
        if ($tabla === 'usuarios') {
            foreach (array_keys($this->modelo->dameRoles()) as $idrol) {
                $opciones['rol'][$idrol] = $this->nombreRol($idrol);
            }
        }
        return $opciones;
    }

    // Lee el orden y los filtros de la URL
    private function leeListado(string $tabla): array {
        return [
            // Todo llega por GET (en la URL), así se puede compartir o recargar un listado filtrado.
            // Si no viene un valor, ?? pone uno por defecto
            'buscar' => trim($_GET['buscar'] ?? ''),
            'orden' => $_GET['orden'] ?? '',
            'dir' => ($_GET['dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC',
            'filtros' => [
                'estado' => $_GET['estado'] ?? '',
                'desde' => $_GET['desde'] ?? '',
                'hasta' => $_GET['hasta'] ?? '',
            ],
        ];
    }

    // Vuelve al formulario con los errores y lo que había escrito
    private function vuelveAlFormulario(string $tabla, array $datos, array $errores, string $pk): never {
        // Si hay errores, guardo lo escrito y los errores en la sesión y vuelvo al formulario
        // (editar o nuevo): así el usuario no pierde lo que había escrito
        $_SESSION['formulario'] = ['datos' => $datos, 'errores' => $errores];
        $this->ponMensaje('error', 'Revisa los campos marcados en rojo.');
        if (isset($_POST['actualizar'])) {
            header('Location:index.php?tabla=' . urlencode($tabla) . '&accion=editar&id=' . urlencode((string)($datos[$pk] ?? '')));
        } else {
            header('Location:index.php?tabla=' . urlencode($tabla) . '&accion=nuevo');
        }
        exit();
    }

    // Hace la acción que toque (insertar, actualizar, eliminar o listar) y devuelve los datos para la vista.
    // Se llama ANTES de pintar nada, porque puede redirigir con header().
    public function procesaCrud(string $tabla): array {
        // Acción que se pide en la URL: listar (por defecto), nuevo o editar
        $accion = $_GET['accion'] ?? 'listar';
        $campos = $this->modelo->dameCampos($tabla);
        $pk = $this->modelo->dameClavePrimaria($tabla);

        // Si llega un formulario (POST): primero compruebo el token y luego borro o guardo
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->tokenValido()) {
                $this->ponMensaje('error', 'El formulario ha caducado. Vuelve a intentarlo.');
                $this->redirigeTabla($tabla);
            }

            // Quito del POST los botones y el token, que no son columnas
            $datos = $_POST;
            unset($datos['insertar'], $datos['actualizar'], $datos['eliminar'], $datos['csrf']);
            // Mejora: las columnas calculadas no se pueden escribir desde el formulario
            foreach (self::CALCULADOS[$tabla] ?? [] as $calculado) unset($datos[$calculado]);

            if (isset($_POST['eliminar']) && $pk) {
                $this->elimina($tabla, $pk, $_POST['eliminar']);
            } elseif (isset($_POST['insertar']) || isset($_POST['actualizar'])) {
                $this->guarda($tabla, $pk ?? '', $datos);
            }
            $this->redirigeTabla($tabla);           // después de un POST redirijo (así al recargar no se repite)
        }

        // Formulario: datos que traía si volvemos por un error, los del registro al editar,
        // o valores iniciales que vienen en la URL al crear (por ejemplo ?pedido_id=5)
        $registro = [];
        $errores = [];
        // Al editar, cargo el registro de la base de datos
        if ($accion === 'editar' && isset($_GET['id']) && $pk) {
            $registro = $this->modelo->dameRegistro($tabla, $pk, $_GET['id']);
        }
        // Al crear, relleno los campos que vengan en la URL (por ejemplo el pedido al añadir una línea)
        if ($accion === 'nuevo') {
            foreach ($campos as $c) {
                if (isset($_GET[$c['name']])) $registro[$c['name']] = $_GET[$c['name']];
            }
            if (in_array('fecha', array_column($campos, 'name')) && empty($registro['fecha'])) {
                $registro['fecha'] = date('Y-m-d');  // por defecto, la fecha de hoy
            }
        }
        // Si venimos de un error, pongo encima lo que había escrito el usuario y sus errores
        if (isset($_SESSION['formulario'])) {
            $registro = array_merge($registro, $_SESSION['formulario']['datos']);
            $errores = $_SESSION['formulario']['errores'];
            unset($_SESSION['formulario']);
        }

        // Listado: buscador, filtros, orden y paginación
        $listado = $this->leeListado($tabla);
        // Paginación: 10 registros por página. ceil redondea hacia arriba (25 registros = 3 páginas).
        // min y max evitan que alguien pida la página 0 o la 999 tocando la URL
        $porPagina = 10;
        $total = $this->modelo->cuentaDatos($tabla, $listado['buscar'], $listado['filtros']);
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = min(max(1, (int)($_GET['pagina'] ?? 1)), $paginas);

        // Devuelvo todo lo que necesita la vista en un solo array (el + une dos arrays)
        return $listado + [
            'tabla' => $tabla,
            'accion' => $accion,
            'campos' => $campos,
            'pk' => $pk,
            'registro' => $registro,
            'errores' => $errores,
            'opciones' => $this->opcionesTabla($tabla),
            'calculados' => self::CALCULADOS[$tabla] ?? [],
            'estados' => $this->modelo->dameEstados($tabla),
            'pagina' => $pagina,
            'paginas' => $paginas,
            'total' => $total,
            'datos' => $accion === 'listar'
                ? $this->modelo->dameDatos($tabla, $listado['buscar'], $pagina, $porPagina, $listado['filtros'], $listado['orden'], $listado['dir'])
                : [],
        ];
    }

    // Inserta o actualiza, con validación, transacción y cálculos automáticos
    private function guarda(string $tabla, string $pk, array $datos): void {
        $editando = isset($_POST['actualizar']);

        // 1) Validación: obligatorios y tipo de cada dato
        $errores = $this->modelo->validaDatos($tabla, $datos);
        $vacio = $this->modelo->campoObligatorioVacio($tabla, $datos);
        if ($vacio !== '') $errores[$vacio] = 'Este campo es obligatorio.';
        if ($tabla === 'usuarios' && !$editando && trim($datos['contrasena'] ?? '') === '') {
            $errores['contrasena'] = 'Escribe una contraseña.';
        }

        // Al editar necesito el registro de antes (para la actividad y para el stock)
        $antes = $editando ? $this->modelo->dameRegistro($tabla, $pk, $datos[$pk] ?? '') : [];

        // 2) Líneas de pedido: precio por defecto y comprobar que hay stock suficiente
        if ($tabla === 'lineas_pedido') {
            // Una línea de pedido siempre necesita su pedido y su producto
            if (empty($datos['pedido_id'])) $errores['pedido_id'] = 'Elige el pedido.';
            if (empty($datos['producto_id'])) $errores['producto_id'] = 'Elige el producto.';
        }
        if ($tabla === 'lineas_pedido' && !$errores) {
            // Si no se escribe precio, uso el precio actual del producto
            if (trim($datos['precio_unitario'] ?? '') === '' && !empty($datos['producto_id'])) {
                $datos['precio_unitario'] = $this->modelo->precioProducto($datos['producto_id']);
            }
            // Stock disponible del producto para comprobar que no se vende más de lo que hay
            $disponible = $this->modelo->stockProducto($datos['producto_id'] ?? 0);
            if ($antes && $antes['producto_id'] == ($datos['producto_id'] ?? null)) {
                $disponible += (int)$antes['cantidad'];   // las unidades que ya tenía esta línea vuelven a contar
            }
            if ((int)($datos['cantidad'] ?? 0) > $disponible) {
                $errores['cantidad'] = 'Solo quedan ' . $disponible . ' unidades de este producto.';
            }
        }

        // 3) Facturas nuevas: número automático si se deja vacío (F-2026-0021)
        if ($tabla === 'facturas' && !$editando && trim($datos['numero'] ?? '') === '') {
            $datos['numero'] = 'F-' . date('Y') . '-' . str_pad((string)($this->modelo->cuentaDatos('facturas') + 1), 4, '0', STR_PAD_LEFT);
        }

        if ($errores) $this->vuelveAlFormulario($tabla, $datos, $errores, $pk);

        // 4) Guardar todo dentro de una transacción
        try {
            // A partir de aquí, hasta confirmaTransaccion, todo se guarda junto o no se guarda nada
            $this->modelo->empiezaTransaccion();
            // Si estoy editando actualizo el registro; si es nuevo lo inserto y me quedo con su id
            if ($editando) {
                $id = $datos[$pk] ?? null;
                $this->modelo->actualizaDatos($tabla, $pk, $id, $datos);
            } else {
                $id = $this->modelo->insertaDatos($tabla, $datos);
            }
            // Cálculos automáticos (stock, totales, IVA...) y apunte en la actividad con lo que ha cambiado
            $this->despuesDeGuardar($tabla, $antes, $datos, (string)$id);
            $this->modelo->registraActividad($this->usuario(), $editando ? 'actualizar' : 'insertar', $tabla, (string)$id,
                                             $editando ? $this->cambios($antes, $datos) : '');
            $this->modelo->confirmaTransaccion();
            $this->ponMensaje('ok', $editando ? 'Registro actualizado correctamente.' : 'Registro añadido correctamente.');
        } catch (PDOException $e) {
            $this->modelo->deshazTransaccion();     // algo ha fallado: no se guarda nada
            $mensaje = str_contains($e->getMessage(), 'UNIQUE') ? 'Ya existe un registro con ese valor.' : 'No se ha podido guardar. Revisa los datos.';
            $this->ponMensaje('error', $mensaje);
        }
    }

    // Mejora: cálculos automáticos después de guardar (dentro de la transacción)
    private function despuesDeGuardar(string $tabla, array $antes, array $datos, string $id): void {
        if ($tabla === 'lineas_pedido') {
            // El stock: devuelvo lo que tenía la línea antes y quito lo nuevo
            if ($antes) $this->modelo->cambiaStock($antes['producto_id'], (int)$antes['cantidad']);
            $this->modelo->cambiaStock($datos['producto_id'], -(int)$datos['cantidad']);
            // Recalculo el pedido (y su factura). Si la línea ha cambiado de pedido, también el antiguo
            $this->modelo->recalculaPedido($datos['pedido_id']);
            if ($antes && $antes['pedido_id'] != $datos['pedido_id']) $this->modelo->recalculaPedido($antes['pedido_id']);
        }
        if ($tabla === 'facturas') {
            $this->modelo->recalculaFactura($id);   // copia el total del pedido y calcula base e IVA
        }
        if ($tabla === 'pagos') {
            if (!empty($datos['factura_id'])) $this->modelo->recalculaEstadoFactura($datos['factura_id']);
            if ($antes && $antes['factura_id'] != ($datos['factura_id'] ?? null)) $this->modelo->recalculaEstadoFactura($antes['factura_id']);
        }
    }

    // Mejora: borrar comprobando antes si otros registros dependen de este
    private function elimina(string $tabla, string $pk, mixed $id): void {
        // Si hay registros que dependen de este, no lo borro y digo cuántos son y de qué tabla
        $dependientes = $this->modelo->quienDepende($tabla, $id);
        if ($dependientes) {
            $lista = [];
            foreach ($dependientes as $otra => $cuantos) $lista[] = $cuantos . ' en ' . str_replace('_', ' ', $otra);
            $this->ponMensaje('error', 'No se puede eliminar: tiene registros asociados (' . implode(', ', $lista) . '). Bórralos o cámbialos primero.');
            return;
        }
        try {
            $this->modelo->empiezaTransaccion();
            // Guardo cómo era antes de borrarlo: lo necesito para devolver el stock y para la actividad
            $antes = $this->modelo->dameRegistro($tabla, $pk, $id);
            $this->modelo->eliminaDatos($tabla, $pk, $id);
            // Si borro una línea, el stock vuelve y el pedido se recalcula; si borro un pago, la factura
            // Si borro una línea de pedido, sus unidades vuelven al stock y el pedido se recalcula.
            // Si borro un pago, la factura puede volver a estar "Pendiente"
            if ($tabla === 'lineas_pedido' && $antes) {
                $this->modelo->cambiaStock($antes['producto_id'], (int)$antes['cantidad']);
                $this->modelo->recalculaPedido($antes['pedido_id']);
            }
            if ($tabla === 'pagos' && $antes) $this->modelo->recalculaEstadoFactura($antes['factura_id']);
            $this->modelo->registraActividad($this->usuario(), 'eliminar', $tabla, (string)$id, $this->resumenRegistro($antes));
            $this->modelo->confirmaTransaccion();
            $this->ponMensaje('ok', 'Registro eliminado correctamente.');
        } catch (PDOException $e) {
            $this->modelo->deshazTransaccion();
            $this->ponMensaje('error', 'No se ha podido eliminar el registro.');
        }
    }

    // Mejora: texto con lo que ha cambiado, por ejemplo "telefono: 600111222 → 611000000"
    private function cambios(array $antes, array $despues): string {
        $partes = [];
        foreach ($despues as $campo => $valor) {
            if (!array_key_exists($campo, $antes) || (string)$antes[$campo] === (string)$valor) continue;
            if ($campo === 'contrasena') {
                if ($valor !== '') $partes[] = 'contraseña cambiada';   // nunca guardo la contraseña
                continue;
            }
            $partes[] = $campo . ': ' . $antes[$campo] . ' → ' . $valor;
        }
        return implode('; ', $partes);
    }

    // Los primeros datos de un registro borrado, para saber qué era
    private function resumenRegistro(array $fila): string {
        unset($fila['contrasena']);
        return implode(' · ', array_slice(array_filter(array_map('strval', $fila), fn($v) => $v !== ''), 0, 4));
    }

    // ================================================================
    //  Mejora: exportar a CSV (se abre con Excel)
    // ================================================================
    public function exportaCsv(string $tabla): never {
        $listado = $this->leeListado($tabla);
        $filas = $this->modelo->dameDatos($tabla, $listado['buscar'], 1, 0, $listado['filtros'], $listado['orden'], $listado['dir']);
        $columnas = array_values(array_diff($this->modelo->dameNombresCampos($tabla), ['contrasena']));   // sin contraseñas

        // Cabeceras HTTP: le digo al navegador que es un archivo para descargar
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $tabla . '_' . date('Y-m-d') . '.csv"');

        $salida = fopen('php://output', 'w');       // php://output = escribir directamente en la respuesta
        fwrite($salida, "\xEF\xBB\xBF");            // BOM: para que Excel lea bien las tildes
        fputcsv($salida, $columnas, ';');           // Excel en español usa ; como separador
        foreach ($filas as $fila) {
            // Cada fila de la tabla es una línea del CSV con las mismas columnas que la cabecera
            $linea = [];
            foreach ($columnas as $c) $linea[] = $fila[$c];
            fputcsv($salida, $linea, ';');
        }
        fclose($salida);
        $this->modelo->registraActividad($this->usuario(), 'exportar', $tabla, count($filas) . ' filas');
        exit();
    }

    // ================================================================
    //  Mejora: ficha de pedido y factura
    // ================================================================
    public function fichaPedido(mixed $id): ?array {
        if (!$this->puedeVer('pedidos') && !$this->puedeVer('facturas')) return null;
        return $this->modelo->dameFichaPedido($id);
    }

    // Pedido de una factura (la factura imprimible se monta a partir de su pedido)
    public function pedidoDeFactura(mixed $facturaId): mixed {
        return $this->modelo->pedidoDeFactura($facturaId);
    }

    // ================================================================
    //  Mejora: pantalla de Inicio
    // ================================================================
    public function datosInicio(): array {
        // resumen = número de registros de cada tabla que puede ver; ultimas = 6 últimas acciones (solo admin)
        $datos = ['resumen' => [], 'ultimas' => array_slice($this->actividad(), 0, 6)];
        foreach ($this->tablasPermitidas() as $tabla) {
            $datos['resumen'][$tabla] = $this->modelo->cuentaDatos($tabla);
        }
        // Cada bloque solo lo ve quien tiene acceso a esa tabla
        if ($this->puedeVer('facturas')) {
            $datos['cifras'] = $this->modelo->dameCifras();
            $datos['pendientes'] = $this->modelo->facturasPendientes();
        }
        if ($this->puedeVer('pedidos')) {
            $datos['ventas'] = $this->modelo->ventasPorDia();
            $datos['masVendidos'] = $this->modelo->masVendidos();
        }
        if ($this->puedeVer('productos')) {
            $datos['stockBajo'] = $this->modelo->stockBajo();
        }
        return $datos;
    }

    // ================================================================
    //  Mejora: permisos de los roles (solo administrador)
    // ================================================================
    public function procesaPermisos(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->esAdmin()) return;
        if (!$this->tokenValido()) {
            $this->ponMensaje('error', 'El formulario ha caducado. Vuelve a intentarlo.');
        } else {
            // Las casillas del formulario llegan como permisos[2][] = 'clientes', permisos[2][] = 'pedidos'...
            // También se puede crear un rol nuevo (rol_nuevo) con sus tablas (tablas_nuevo)
            $permisos = $_POST['permisos'] ?? [];   // [idrol => [tablas...]]
            $nuevo = (int)($_POST['rol_nuevo'] ?? 0);
            if ($nuevo > 1 && !isset($permisos[$nuevo])) $permisos[$nuevo] = $_POST['tablas_nuevo'] ?? [];
            foreach ($permisos as $idrol => $tablas) {
                if ((int)$idrol === 1) continue;    // el administrador siempre lo ve todo
                $this->modelo->guardaPermisos((int)$idrol, (array)$tablas);
            }
            $this->modelo->registraActividad($this->usuario(), 'permisos', 'roles', '-');
            $this->ponMensaje('ok', 'Permisos guardados.');
        }
        header('Location:index.php?ver=permisos');
        exit();
    }

    // ================================================================
    //  Mejora: cambiar mi contraseña
    // ================================================================
    public function procesaPerfil(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        // Compruebo, en este orden: token, longitud mínima, que las dos nuevas coinciden y la contraseña actual.
        // Después de un POST siempre redirijo para que al recargar no se envíe otra vez
        $actual = $_POST['actual'] ?? '';
        $nueva = $_POST['nueva'] ?? '';
        if (!$this->tokenValido()) {
            $this->ponMensaje('error', 'El formulario ha caducado. Vuelve a intentarlo.');
        } elseif (mb_strlen($nueva) < 6) {
            $this->ponMensaje('error', 'La contraseña nueva tiene que tener al menos 6 caracteres.');
        } elseif ($nueva !== ($_POST['repite'] ?? '')) {
            $this->ponMensaje('error', 'Las dos contraseñas nuevas no coinciden.');
        } elseif (!$this->modelo->cambiaContrasena($this->usuario(), $actual, $nueva)) {
            $this->ponMensaje('error', 'La contraseña actual no es correcta.');
        } else {
            $this->modelo->registraActividad($this->usuario(), 'actualizar', 'usuarios', $this->usuario(), 'contraseña cambiada');
            $this->ponMensaje('ok', 'Contraseña cambiada correctamente.');
        }
        header('Location:index.php?ver=perfil');
        exit();
    }

    // Solo el administrador puede ver la actividad
    public function actividad(): array {
        return $this->esAdmin() ? $this->modelo->dameActividad() : [];
    }

    // Vuelve al listado de la tabla (never = esta función nunca vuelve, siempre acaba en exit)
    private function redirigeTabla(string $tabla): never {
        header('Location:index.php?tabla=' . urlencode($tabla));
        exit();
    }
}
