<?php
/*
 * MODELO: es la única clase que se conecta a la base de datos (SQLite con PDO).
 *
 * Mejoras de la primera versión:
 *  - Contraseñas con password_hash / password_verify en vez de md5.
 *  - Buscador y paginación (LIKE, LIMIT y OFFSET).
 *  - Comprobar los campos obligatorios antes de guardar.
 *  - Tabla "actividad" para guardar quién hace cada cosa.
 *
 * Mejoras de la segunda versión:
 *  - Claves ajenas activadas (PRAGMA foreign_keys) y aviso de qué registros dependen de otro antes de borrar.
 *  - Listas desplegables: saco las opciones de las tablas relacionadas (cliente, producto...).
 *  - Ordenar por columnas y filtrar por estado y por fechas.
 *  - Validación de cada dato según su tipo (email, teléfono, números, fechas...).
 *  - Totales automáticos: total del pedido, base, IVA y total de la factura, estado de pago y stock.
 *  - Transacciones: o se guarda todo o no se guarda nada.
 *  - Ficha completa de un pedido, datos para las gráficas de Inicio, exportar a CSV,
 *    permisos de cada rol y cambio de contraseña.
 *  - La actividad guarda también qué ha cambiado (antes → después).
 */
class VelnoraModelo {
    private PDO $bd;                                // aquí guardo la conexión; private = solo se usa dentro de la clase

    // IVA que aplico a las facturas (los precios de las líneas ya lo llevan incluido)
    const IVA = 0.21;

    // Por debajo de estas unidades aviso de que queda poco stock
    const STOCK_MINIMO = 20;

    // El constructor se ejecuta solo al hacer new VelnoraModelo('empresa.db')
    public function __construct(string $basededatos) {
        date_default_timezone_set('Europe/Madrid');                             // hora de España para las fechas

        $this->bd = new PDO('sqlite:' . $basededatos);                          // abro la conexión con el archivo .db
        $this->bd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);     // si una consulta falla, lanza una excepción
        $this->bd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC); // las filas llegan como $fila['columna']

        // Mejora: SQLite trae las claves ajenas desactivadas por defecto. Las activo para que
        // no se pueda, por ejemplo, poner un pedido a un cliente que no existe.
        $this->bd->exec('PRAGMA foreign_keys = ON');

        // Tabla de actividad (IF NOT EXISTS: si ya está creada no pasa nada)
        // Columnas: id (número automático), fecha y hora, usuario que lo hizo,
        // acción (entrar, añadir, editar...), tabla afectada y registro (su id)
        $this->bd->exec('CREATE TABLE IF NOT EXISTS actividad (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fecha TEXT,
            usuario TEXT,
            accion TEXT,
            tabla TEXT,
            registro TEXT
        )');

        // Mejora: columna nueva para guardar qué ha cambiado. Si ya existe, SQLite da un error
        // que no importa, por eso lo capturo y sigo.
        try {
            $this->bd->exec('ALTER TABLE actividad ADD COLUMN detalle TEXT');
        } catch (PDOException $e) {
            // la columna ya existía
        }
    }

    // ================================================================
    //  Utilidades
    // ================================================================

    // Compruebo que el nombre de una tabla o columna solo tiene letras, números y _
    // (los nombres de tabla no se pueden pasar como parámetro en PDO)
    private function identificador(string $nombre): string {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $nombre)) {
            throw new InvalidArgumentException('Identificador SQL no válido');
        }
        return '"' . $nombre . '"';                 // en SQLite los nombres van entre comillas dobles
    }

    // Mejora: transacciones. Mientras está abierta, los cambios no se guardan de verdad hasta confirmar.
    // Si algo falla a mitad, se deshace todo (por ejemplo, la línea de pedido Y el cambio de stock).
    public function empiezaTransaccion(): void { $this->bd->beginTransaction(); }
    // commit: guarda de verdad todos los cambios hechos desde beginTransaction
    public function confirmaTransaccion(): void { $this->bd->commit(); }
    // rollBack: deshace todos los cambios hechos desde beginTransaction
    public function deshazTransaccion(): void {
        if ($this->bd->inTransaction()) $this->bd->rollBack();   // solo si hay una abierta
    }

    // Columnas de la tabla (nombre, tipo, si es obligatoria, si es clave...)
    public function dameCampos(string $tabla): array {
        $tablaSQL = $this->identificador($tabla);
        return $this->bd->query("PRAGMA table_info($tablaSQL)")->fetchAll();   // PRAGMA table_info describe la tabla
    }

    // Solo los nombres de las columnas: ['id', 'nombre', ...]
    public function dameNombresCampos(string $tabla): array {
        return array_column($this->dameCampos($tabla), 'name');
    }

    // Busca cuál es la columna clave primaria (id, Identificador...)
    public function dameClavePrimaria(string $tabla): ?string {
        foreach ($this->dameCampos($tabla) as $campo) {
            if ((int)$campo['pk'] === 1) return $campo['name'];
        }
        return null;
    }

    // ================================================================
    //  Claves ajenas y listas desplegables
    // ================================================================

    // Mejora: qué columnas de la tabla apuntan a otra tabla.
    // Devuelve por ejemplo ['cliente_id' => ['tabla' => 'clientes', 'campo' => 'Identificador']]
    public function dameClavesAjenas(string $tabla): array {
        // PRAGMA foreign_key_list devuelve una fila por cada clave ajena de la tabla:
        // "from" = mi columna, "table" = la tabla a la que apunta, "to" = la columna de esa tabla
        $tablaSQL = $this->identificador($tabla);
        $claves = [];
        foreach ($this->bd->query("PRAGMA foreign_key_list($tablaSQL)") as $fila) {
            $claves[$fila['from']] = ['tabla' => $fila['table'], 'campo' => $fila['to']];
        }
        return $claves;
    }

    // Texto que enseño de cada registro de una tabla en las listas desplegables.
    // Si la tabla tiene nombre (y apellidos), uso eso; en pedidos y facturas, el número y la fecha.
    private function columnaEtiqueta(string $tabla): string {
        // Devuelvo un trozo de SQL (no un valor): || une textos en SQLite, como el punto en PHP
        $campos = $this->dameNombresCampos($tabla);
        if ($tabla === 'pedidos') return "'Pedido ' || id || ' · ' || fecha";
        if ($tabla === 'facturas') return "numero || ' · ' || printf('%.2f', total) || ' €'";
        if (in_array('nombre', $campos) && in_array('apellidos', $campos)) return "nombre || ' ' || IFNULL(apellidos, '')";
        if (in_array('nombre', $campos)) return 'nombre';
        return $this->identificador($this->dameClavePrimaria($tabla) ?? 'rowid');
    }

    // Mejora: opciones para un desplegable: [id => 'texto', ...]
    public function dameOpciones(string $tabla, string $campo): array {
        $tablaSQL = $this->identificador($tabla);
        $campoSQL = $this->identificador($campo);
        // valor = lo que se guarda (el id); texto = lo que ve el usuario en la lista
        $sql = "SELECT $campoSQL AS valor, " . $this->columnaEtiqueta($tabla) . " AS texto FROM $tablaSQL ORDER BY texto";
        $opciones = [];
        foreach ($this->bd->query($sql) as $fila) {
            $opciones[$fila['valor']] = $fila['texto'];
        }
        return $opciones;
    }

    // Mejora: antes de borrar, miro si hay registros en otras tablas que dependen de este.
    // Devuelve por ejemplo ['pedidos' => 3]. Si no depende nada, un array vacío.
    public function quienDepende(string $tabla, mixed $id): array {
        // Recorro todas las tablas de la base de datos (sqlite_master guarda la lista de tablas)
        // y, en cada una, sus claves ajenas. Si alguna apunta a $tabla, cuento cuántas filas
        // tienen ese id: si hay alguna, ese registro no se puede borrar.
        $dependientes = [];
        $tablas = $this->bd->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tablas as $otra) {
            foreach ($this->dameClavesAjenas($otra) as $columna => $destino) {
                if ($destino['tabla'] !== $tabla) continue;   // esta clave apunta a otra tabla
                $st = $this->bd->prepare('SELECT COUNT(*) FROM ' . $this->identificador($otra)
                                       . ' WHERE ' . $this->identificador($columna) . ' = :id');
                $st->execute([':id' => $id]);
                $cuantos = (int)$st->fetchColumn();
                if ($cuantos > 0) $dependientes[$otra] = $cuantos;
            }
        }
        return $dependientes;
    }

    // ================================================================
    //  Listados: buscador, filtros, orden y paginación
    // ================================================================

    // Monta el WHERE con el texto buscado y los filtros (estado, desde, hasta).
    // Devuelve el trozo de SQL y los valores de los parámetros.
    private function filtroBusqueda(string $tabla, string $buscar, array $filtros = []): array {
        $condiciones = [];
        $parametros = [];
        $campos = $this->dameNombresCampos($tabla);

        // Buscador: el texto puede estar en cualquier columna (por eso van unidas con OR)
        if ($buscar !== '') {
            // Una condición "columna LIKE :bN" por cada columna; el % de delante y de detrás
            // significa "cualquier texto", así encuentra "ana" dentro de "Mariana"
            $partes = [];
            foreach ($campos as $numero => $campo) {
                $partes[] = $this->identificador($campo) . ' LIKE :b' . $numero;
                $parametros[':b' . $numero] = '%' . $buscar . '%';
            }
            $condiciones[] = '(' . implode(' OR ', $partes) . ')';
        }

        // Mejora: filtros. Solo los aplico si la tabla tiene esa columna
        if (($filtros['estado'] ?? '') !== '' && in_array('estado', $campos)) {
            $condiciones[] = 'estado = :estado';
            $parametros[':estado'] = $filtros['estado'];
        }
        if (($filtros['desde'] ?? '') !== '' && in_array('fecha', $campos)) {
            $condiciones[] = 'fecha >= :desde';      // las fechas están como 2026-08-21, así se comparan bien como texto
            $parametros[':desde'] = $filtros['desde'];
        }
        if (($filtros['hasta'] ?? '') !== '' && in_array('fecha', $campos)) {
            $condiciones[] = 'fecha <= :hasta';
            $parametros[':hasta'] = $filtros['hasta'];
        }

        // Si hay condiciones las uno con AND (se tienen que cumplir todas); si no hay, no pongo WHERE
        $sql = $condiciones ? ' WHERE ' . implode(' AND ', $condiciones) : '';
        return ['sql' => $sql, 'parametros' => $parametros];
    }

    // Mejora: ORDER BY seguro. Solo dejo ordenar por columnas que existen y en ASC o DESC.
    private function ordenSQL(string $tabla, string $orden, string $direccion): string {
        // Si la columna no existe (alguien ha tocado la URL), ordeno por la clave primaria
        if (!in_array($orden, $this->dameNombresCampos($tabla), true)) {
            $orden = $this->dameClavePrimaria($tabla) ?? '';
        }
        if ($orden === '') return '';
        // Cualquier cosa que no sea DESC se convierte en ASC: así nunca entra texto raro en el SQL
        $direccion = strtoupper($direccion) === 'DESC' ? 'DESC' : 'ASC';
        return ' ORDER BY ' . $this->identificador($orden) . ' ' . $direccion;
    }

    // Cuenta los registros (para saber cuántas páginas hay)
    public function cuentaDatos(string $tabla, string $buscar = '', array $filtros = []): int {
        $filtro = $this->filtroBusqueda($tabla, $buscar, $filtros);
        $st = $this->bd->prepare('SELECT COUNT(*) FROM ' . $this->identificador($tabla) . $filtro['sql']);
        $st->execute($filtro['parametros']);
        return (int)$st->fetchColumn();
    }

    // Devuelve los registros de una página, ya filtrados y ordenados.
    // Si $porPagina es 0, los devuelvo todos (lo uso para exportar a CSV).
    public function dameDatos(string $tabla, string $buscar = '', int $pagina = 1, int $porPagina = 10,
                              array $filtros = [], string $orden = '', string $direccion = 'ASC'): array {
        $filtro = $this->filtroBusqueda($tabla, $buscar, $filtros);
        $sql = 'SELECT * FROM ' . $this->identificador($tabla) . $filtro['sql'] . $this->ordenSQL($tabla, $orden, $direccion);
        if ($porPagina > 0) {
            $desde = ($pagina - 1) * $porPagina;    // página 1 -> desde 0, página 2 -> desde 10...
            $sql .= ' LIMIT ' . (int)$porPagina . ' OFFSET ' . (int)$desde;
        }
        $st = $this->bd->prepare($sql);
        $st->execute($filtro['parametros']);
        return $st->fetchAll();
    }

    // Valores distintos de la columna estado (para el desplegable del filtro)
    public function dameEstados(string $tabla): array {
        if (!in_array('estado', $this->dameNombresCampos($tabla))) return [];
        return $this->bd->query('SELECT DISTINCT estado FROM ' . $this->identificador($tabla) . ' ORDER BY estado')
                        ->fetchAll(PDO::FETCH_COLUMN);
    }

    // Un solo registro buscándolo por su clave
    public function dameRegistro(string $tabla, string $pk, mixed $id): array {
        $tabla = $this->identificador($tabla);
        $pk = $this->identificador($pk);
        // fetch() devuelve false si no hay fila; ?: [] lo cambia por un array vacío
        $st = $this->bd->prepare("SELECT * FROM $tabla WHERE $pk = :id LIMIT 1");
        $st->execute([':id' => $id]);
        return $st->fetch() ?: [];
    }

    // ================================================================
    //  Validación
    // ================================================================

    // Si falta un campo obligatorio (NOT NULL) devuelvo su nombre. Si está todo bien, ''.
    public function campoObligatorioVacio(string $tabla, array $datos): string {
        // Recorro las columnas: me salto la clave primaria (la pone SQLite) y las que no son
        // NOT NULL. Si una obligatoria llega vacía, devuelvo su nombre para avisar.
        $pk = $this->dameClavePrimaria($tabla);
        foreach ($this->dameCampos($tabla) as $campo) {
            $nombre = $campo['name'];
            if ($nombre === $pk || (int)$campo['notnull'] !== 1) continue;
            if (isset($datos[$nombre]) && trim($datos[$nombre]) === '') return $nombre;
        }
        return '';
    }

    // Mejora: compruebo cada dato según su columna. Devuelve [campo => mensaje] con los errores.
    // Es la validación "de verdad": la del navegador (type="email", required...) se puede saltar.
    public function validaDatos(string $tabla, array $datos): array {
        $errores = [];
        $tipos = array_column($this->dameCampos($tabla), 'type', 'name');   // ['precio' => 'REAL', ...]
        $noNegativos = ['precio', 'stock', 'total', 'importe', 'salario', 'unidades', 'precio_unitario', 'base_imponible', 'iva'];

        foreach ($datos as $campo => $valor) {
            $valor = trim((string)$valor);
            if ($valor === '' || !isset($tipos[$campo])) continue;   // los vacíos ya los controla campoObligatorioVacio

            if ($campo === 'email' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                $errores[$campo] = 'El email no es válido.';
            } elseif ($campo === 'telefono' && !preg_match('/^\+?[0-9 ]{9,15}$/', $valor)) {
                $errores[$campo] = 'Escribe un teléfono de 9 a 15 cifras.';
            } elseif ($campo === 'codigo_postal' && !preg_match('/^[0-9]{5}$/', $valor)) {
                $errores[$campo] = 'El código postal tiene 5 cifras.';
            } elseif (str_contains($campo, 'fecha')) {
                // checkdate comprueba que el día existe (no deja poner 31 de febrero)
                // "2026-02-31" -> ['2026', '02', '31']; checkdate(mes, día, año) dice si existe esa fecha
                $partes = explode('-', $valor);
                if (count($partes) !== 3 || !checkdate((int)$partes[1], (int)$partes[2], (int)$partes[0])) {
                    $errores[$campo] = 'La fecha no es válida.';
                }
            // Columnas numéricas: tiene que ser un número, la cantidad mayor que 0 y los precios/stock no negativos
            } elseif (in_array(strtoupper($tipos[$campo]), ['INTEGER', 'REAL'])) {
                if (!is_numeric($valor)) {
                    $errores[$campo] = 'Tiene que ser un número.';
                } elseif ($campo === 'cantidad' && $valor <= 0) {
                    $errores[$campo] = 'La cantidad tiene que ser mayor que 0.';
                } elseif (in_array($campo, $noNegativos) && $valor < 0) {
                    $errores[$campo] = 'No puede ser negativo.';
                }
            }
        }
        return $errores;
    }

    // ================================================================
    //  Insertar, actualizar y borrar
    // ================================================================

    // En la tabla usuarios guardo la contraseña cifrada con password_hash
    private function cifraContrasena(string $tabla, array $datos): array {
        if ($tabla === 'usuarios' && isset($datos['contrasena'])) {
            if ($datos['contrasena'] === '') {
                unset($datos['contrasena']);        // al editar, si se deja vacía no se cambia
            } else {
                $datos['contrasena'] = password_hash($datos['contrasena'], PASSWORD_DEFAULT);
            }
        }
        return $datos;
    }

    // Los desplegables que se dejan en "— Sin asignar —" llegan vacíos: los guardo como NULL
    private function vaciosANull(string $tabla, array $datos): array {
        foreach ($this->dameClavesAjenas($tabla) as $columna => $destino) {
            if (isset($datos[$columna]) && $datos[$columna] === '') $datos[$columna] = null;
        }
        return $datos;
    }

    // Inserta un registro nuevo y devuelve su id
    public function insertaDatos(string $tabla, array $datos): string {
        // Preparo los datos: contraseña cifrada y desplegables vacíos como NULL.
        // Después me quedo solo con las columnas que existen en la tabla (y quito la clave primaria,
        // que la pone SQLite), para que nadie pueda colar un campo inventado en el formulario.
        $datos = $this->vaciosANull($tabla, $this->cifraContrasena($tabla, $datos));
        $permitidos = $this->dameNombresCampos($tabla);
        $pk = $this->dameClavePrimaria($tabla);
        $filtrados = [];
        foreach ($datos as $campo => $valor) {
            if (!in_array($campo, $permitidos, true)) continue;   // si no es una columna de la tabla, lo ignoro
            if ($campo === $pk && $valor === '') continue;        // la clave vacía la pone SQLite
            $filtrados[$campo] = $valor;
        }
        if (!$filtrados) throw new RuntimeException('No hay datos para insertar');

        // Monto el INSERT con marcadores (:nombre, :email...) y luego doy el valor de cada uno con bindValue.
        // array_map aplica una función a cada elemento; fn($c) => ... es una función corta (flecha)
        $cols = array_map(fn($c) => $this->identificador($c), array_keys($filtrados));
        $marcas = array_map(fn($c) => ':' . $c, array_keys($filtrados));
        $st = $this->bd->prepare('INSERT INTO ' . $this->identificador($tabla)
                               . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $marcas) . ')');
        foreach ($filtrados as $campo => $valor) $st->bindValue(':' . $campo, $valor);
        $st->execute();
        return $this->bd->lastInsertId();
    }

    // Actualiza el registro que tiene ese id
    public function actualizaDatos(string $tabla, string $pk, mixed $id, array $datos): void {
        // Igual que al insertar: solo columnas que existen y nunca la clave primaria
        $datos = $this->vaciosANull($tabla, $this->cifraContrasena($tabla, $datos));
        $permitidos = $this->dameNombresCampos($tabla);
        $filtrados = [];
        foreach ($datos as $campo => $valor) {
            if ($campo !== $pk && in_array($campo, $permitidos, true)) $filtrados[$campo] = $valor;
        }
        if (!$filtrados) return;
        // UPDATE tabla SET col1 = :col1, col2 = :col2 WHERE clave = :__pk
        // (uso :__pk para que no choque con el nombre de ninguna columna)
        $sets = array_map(fn($c) => $this->identificador($c) . ' = :' . $c, array_keys($filtrados));
        $st = $this->bd->prepare('UPDATE ' . $this->identificador($tabla) . ' SET ' . implode(',', $sets)
                               . ' WHERE ' . $this->identificador($pk) . ' = :__pk');
        foreach ($filtrados as $campo => $valor) $st->bindValue(':' . $campo, $valor);
        $st->bindValue(':__pk', $id);
        $st->execute();
    }

    // Borra el registro que tiene ese id
    public function eliminaDatos(string $tabla, string $pk, mixed $id): void {
        $st = $this->bd->prepare('DELETE FROM ' . $this->identificador($tabla) . ' WHERE ' . $this->identificador($pk) . ' = :id');
        $st->execute([':id' => $id]);
    }

    // ================================================================
    //  Mejora: cálculos automáticos (pedidos, facturas, pagos y stock)
    // ================================================================

    // Si una línea de pedido llega sin precio, pongo el precio actual del producto
    public function precioProducto(mixed $productoId): float {
        $st = $this->bd->prepare('SELECT precio FROM productos WHERE id = :id');
        $st->execute([':id' => $productoId]);
        return (float)$st->fetchColumn();
    }

    // Unidades que quedan de un producto
    public function stockProducto(mixed $productoId): int {
        $st = $this->bd->prepare('SELECT stock FROM productos WHERE id = :id');
        $st->execute([':id' => $productoId]);
        return (int)$st->fetchColumn();
    }

    // Suma (o resta, si es negativo) unidades al stock de un producto
    public function cambiaStock(mixed $productoId, int $unidades): void {
        $st = $this->bd->prepare('UPDATE productos SET stock = stock + :unidades WHERE id = :id');
        $st->execute([':unidades' => $unidades, ':id' => $productoId]);
    }

    // El total del pedido es la suma de sus líneas (cantidad × precio, IVA incluido).
    // Después recalculo también su factura, si tiene.
    public function recalculaPedido(mixed $pedidoId): void {
        // Subconsulta: suma cantidad × precio de todas las líneas de este pedido.
        // IFNULL(..., 0) por si el pedido no tiene líneas (SUM daría NULL)
        $st = $this->bd->prepare('UPDATE pedidos SET total = (
                                      SELECT ROUND(IFNULL(SUM(cantidad * precio_unitario), 0), 2)
                                      FROM lineas_pedido WHERE pedido_id = :id)
                                  WHERE id = :id');
        $st->execute([':id' => $pedidoId]);

        // Si el pedido tiene factura, también hay que actualizar su base, IVA y total
        $st = $this->bd->prepare('SELECT id FROM facturas WHERE pedido_id = :id');
        $st->execute([':id' => $pedidoId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $facturaId) {
            $this->recalculaFactura($facturaId);
        }
    }

    // La factura copia el total del pedido y lo separa en base imponible + IVA.
    // Ejemplo: total 121 € -> base 100 € + IVA 21 €
    public function recalculaFactura(mixed $facturaId): void {
        $st = $this->bd->prepare('SELECT p.total FROM facturas f JOIN pedidos p ON p.id = f.pedido_id WHERE f.id = :id');
        $st->execute([':id' => $facturaId]);
        $total = $st->fetchColumn();
        if ($total === false) return;               // factura sin pedido: la dejo como está

        $total = round((float)$total, 2);
        $base = round($total / (1 + self::IVA), 2);
        $iva = round($total - $base, 2);            // así base + IVA da exactamente el total
        $st = $this->bd->prepare('UPDATE facturas SET base_imponible = :base, iva = :iva, total = :total WHERE id = :id');
        $st->execute([':base' => $base, ':iva' => $iva, ':total' => $total, ':id' => $facturaId]);
        $this->recalculaEstadoFactura($facturaId);
    }

    // Si lo pagado llega al total, la factura está "Pagada"; si no, "Pendiente"
    public function recalculaEstadoFactura(mixed $facturaId): void {
        // CASE es como un if dentro del SQL. El "- 0.005" evita fallos por los decimales
        // (por ejemplo, que 99.999999 no cuente como 100)
        $st = $this->bd->prepare("UPDATE facturas SET estado = CASE
                                      WHEN (SELECT IFNULL(SUM(importe), 0) FROM pagos WHERE factura_id = :id) >= total - 0.005
                                      THEN 'Pagada' ELSE 'Pendiente' END
                                  WHERE id = :id");
        $st->execute([':id' => $facturaId]);
    }

    // ================================================================
    //  Mejora: ficha de un pedido (para la ficha y la factura imprimible)
    // ================================================================
    public function dameFichaPedido(mixed $pedidoId): ?array {
        // Datos del pedido con los del cliente y del empleado (LEFT JOIN: aunque no tenga cliente asignado, sale)
        $st = $this->bd->prepare("SELECT p.*, c.nombre || ' ' || IFNULL(c.apellidos, '') AS cliente,
                                         c.email, c.telefono, c.direccion, c.ciudad, c.provincia, c.codigo_postal,
                                         e.nombre || ' ' || IFNULL(e.apellidos, '') AS empleado
                                  FROM pedidos p
                                  LEFT JOIN clientes c ON c.Identificador = p.cliente_id
                                  LEFT JOIN empleados e ON e.Identificador = p.empleado_id
                                  WHERE p.id = :id");
        $st->execute([':id' => $pedidoId]);
        $pedido = $st->fetch();
        if (!$pedido) return null;

        // Líneas con el nombre del producto (JOIN) y el importe de cada una
        // Líneas del pedido con el nombre de cada producto y su importe (cantidad × precio)
        $st = $this->bd->prepare('SELECT l.*, pr.nombre AS producto, ROUND(l.cantidad * l.precio_unitario, 2) AS importe
                                  FROM lineas_pedido l LEFT JOIN productos pr ON pr.id = l.producto_id
                                  WHERE l.pedido_id = :id ORDER BY l.id');
        $st->execute([':id' => $pedidoId]);
        $pedido['lineas'] = $st->fetchAll();

        // Su factura (si la tiene) y los pagos de esa factura
        $st = $this->bd->prepare('SELECT * FROM facturas WHERE pedido_id = :id LIMIT 1');
        $st->execute([':id' => $pedidoId]);
        $pedido['factura'] = $st->fetch() ?: null;

        $pedido['pagos'] = [];
        if ($pedido['factura']) {
            $st = $this->bd->prepare('SELECT * FROM pagos WHERE factura_id = :id ORDER BY fecha');
            $st->execute([':id' => $pedido['factura']['id']]);
            $pedido['pagos'] = $st->fetchAll();
        }
        return $pedido;
    }

    // Pedido al que pertenece una factura (para el botón "Imprimir" del listado de facturas)
    public function pedidoDeFactura(mixed $facturaId): mixed {
        $st = $this->bd->prepare('SELECT pedido_id FROM facturas WHERE id = :id');
        $st->execute([':id' => $facturaId]);
        return $st->fetchColumn();
    }

    // ================================================================
    //  Mejora: datos para la pantalla de Inicio
    // ================================================================

    // Total facturado y lo que falta por cobrar
    public function dameCifras(): array {
        // Una sola consulta con tres resultados: total facturado, dinero pendiente y número de facturas pendientes.
        // SUM(CASE WHEN ... THEN total END) suma solo las filas que cumplen la condición
        return $this->bd->query("SELECT
                ROUND(IFNULL(SUM(total), 0), 2) AS facturado,
                ROUND(IFNULL(SUM(CASE WHEN estado = 'Pendiente' THEN total END), 0), 2) AS pendiente,
                COUNT(CASE WHEN estado = 'Pendiente' THEN 1 END) AS facturas_pendientes
            FROM facturas")->fetch();
    }

    // Ventas de cada día (para la gráfica): [['dia' => '2026-08-21', 'total' => 308.8], ...]
    public function ventasPorDia(int $dias = 20): array {
        $st = $this->bd->prepare('SELECT fecha AS dia, ROUND(SUM(total), 2) AS total FROM pedidos
                                  GROUP BY fecha ORDER BY fecha DESC LIMIT :dias');
        $st->bindValue(':dias', $dias, PDO::PARAM_INT);
        $st->execute();
        return array_reverse($st->fetchAll());     // las quiero de la más antigua a la más nueva
    }

    // Productos más vendidos (unidades) con JOIN y GROUP BY
    public function masVendidos(int $cuantos = 5): array {
        $st = $this->bd->prepare('SELECT pr.nombre, SUM(l.cantidad) AS unidades, ROUND(SUM(l.cantidad * l.precio_unitario), 2) AS importe
                                  FROM lineas_pedido l JOIN productos pr ON pr.id = l.producto_id
                                  GROUP BY pr.id ORDER BY unidades DESC LIMIT :cuantos');
        // LIMIT necesita un número entero: PARAM_INT evita que PDO lo mande como texto
        $st->bindValue(':cuantos', $cuantos, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    // Productos con poco stock
    public function stockBajo(): array {
        $st = $this->bd->prepare('SELECT id, nombre, stock FROM productos WHERE stock < :minimo ORDER BY stock');
        $st->execute([':minimo' => self::STOCK_MINIMO]);
        return $st->fetchAll();
    }

    // Facturas sin cobrar con el nombre del cliente
    public function facturasPendientes(int $cuantas = 5): array {
        $st = $this->bd->prepare("SELECT f.id, f.numero, f.fecha, f.total, f.pedido_id, c.nombre || ' ' || IFNULL(c.apellidos, '') AS cliente
                                  FROM facturas f
                                  LEFT JOIN pedidos p ON p.id = f.pedido_id
                                  LEFT JOIN clientes c ON c.Identificador = p.cliente_id
                                  WHERE f.estado = 'Pendiente' ORDER BY f.fecha LIMIT :cuantas");
        $st->bindValue(':cuantas', $cuantas, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    // ================================================================
    //  Usuarios, permisos y actividad
    // ================================================================

    // Login con password_verify (busco el usuario y compruebo la contraseña en PHP)
    public function autentica(string $usuario, string $contrasena): ?array {
        // Busco el usuario y compruebo la contraseña con password_verify (compara con el hash guardado).
        // Si no coincide devuelvo null: así no se sabe si falló el usuario o la contraseña.
        $st = $this->bd->prepare('SELECT * FROM usuarios WHERE usuario = :usuario LIMIT 1');
        $st->execute([':usuario' => $usuario]);
        $fila = $st->fetch();
        if ($fila && password_verify($contrasena, $fila['contrasena'])) return $fila;
        return null;
    }

    // Mejora: cambiar la contraseña propia, comprobando antes la actual
    public function cambiaContrasena(string $usuario, string $actual, string $nueva): bool {
        if (!$this->autentica($usuario, $actual)) return false;
        $st = $this->bd->prepare('UPDATE usuarios SET contrasena = :hash WHERE usuario = :usuario');
        $st->execute([':hash' => password_hash($nueva, PASSWORD_DEFAULT), ':usuario' => $usuario]);
        return true;
    }

    // Tablas que puede ver un rol (tabla roles: idrol + nombre de la tabla)
    public function dameTablasRol(mixed $rol): array {
        $st = $this->bd->prepare('SELECT tabla FROM roles WHERE idrol = :rol ORDER BY Identificador');
        $st->execute([':rol' => $rol]);
        return array_column($st->fetchAll(), 'tabla');
    }

    // Mejora: todas las tablas de datos (para la pantalla de permisos)
    public function dameTablasDatos(): array {
        return $this->bd->query("SELECT name FROM sqlite_master WHERE type = 'table'
                                 AND name NOT IN ('sqlite_sequence', 'roles', 'actividad') ORDER BY name")
                        ->fetchAll(PDO::FETCH_COLUMN);
    }

    // Mejora: roles que existen (los de la tabla roles y los que tienen los usuarios), con sus usuarios
    public function dameRoles(): array {
        $roles = [];
        // UNION junta los roles que tienen permisos y los que tienen usuarios (sin repetir).
        // Para cada rol guardo sus tablas permitidas y qué usuarios lo tienen.
        foreach ($this->bd->query('SELECT DISTINCT idrol FROM roles UNION SELECT DISTINCT rol FROM usuarios ORDER BY 1') as $fila) {
            $idrol = (int)$fila['idrol'];
            $st = $this->bd->prepare('SELECT usuario FROM usuarios WHERE rol = :rol');
            $st->execute([':rol' => $idrol]);
            $roles[$idrol] = [
                'tablas' => $this->dameTablasRol($idrol),
                'usuarios' => $st->fetchAll(PDO::FETCH_COLUMN),
            ];
        }
        return $roles;
    }

    // Mejora: guardo las tablas que puede ver un rol (borro las que tenía y meto las nuevas)
    public function guardaPermisos(int $idrol, array $tablas): void {
        $validas = $this->dameTablasDatos();
        // Guardar permisos = borrar los que tenía el rol y meter los marcados.
        // Solo meto tablas que existen de verdad (las de dameTablasDatos)
        $st = $this->bd->prepare('DELETE FROM roles WHERE idrol = :rol');
        $st->execute([':rol' => $idrol]);
        $st = $this->bd->prepare('INSERT INTO roles (idrol, tabla) VALUES (:rol, :tabla)');
        foreach ($tablas as $tabla) {
            if (in_array($tabla, $validas, true)) $st->execute([':rol' => $idrol, ':tabla' => $tabla]);
        }
    }

    // Guardo una acción en la tabla actividad. $detalle: qué ha cambiado (opcional)
    public function registraActividad(string $usuario, string $accion, string $tabla, string $registro, string $detalle = ''): void {
        // Una fila nueva en el historial con la fecha y hora de ahora
        $st = $this->bd->prepare('INSERT INTO actividad (fecha, usuario, accion, tabla, registro, detalle)
                                  VALUES (:fecha, :usuario, :accion, :tabla, :registro, :detalle)');
        $st->execute([
            ':fecha' => date('Y-m-d H:i:s'),
            ':usuario' => $usuario,
            ':accion' => $accion,
            ':tabla' => $tabla,
            ':registro' => $registro,
            ':detalle' => $detalle,
        ]);
    }

    // Últimas acciones, de la más nueva a la más antigua
    public function dameActividad(): array {
        return $this->bd->query('SELECT * FROM actividad ORDER BY id DESC LIMIT 100')->fetchAll();
    }
}
