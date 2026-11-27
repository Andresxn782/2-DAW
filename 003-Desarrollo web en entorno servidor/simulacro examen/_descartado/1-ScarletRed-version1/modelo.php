<?php
/*
 * MODELO: es la única clase que se conecta a la base de datos (SQLite con PDO).
 *
 * Mejoras que he añadido al proyecto original:
 *  - Contraseñas con password_hash / password_verify en vez de md5.
 *  - Buscador y paginación (LIKE, LIMIT y OFFSET).
 *  - Comprobar los campos obligatorios antes de guardar.
 *  - Tabla "actividad" para guardar quién hace cada cosa.
 */
class VelnoraModelo {
    private PDO $bd;                                // aquí guardo la conexión; private = solo se usa dentro de la clase

    // El constructor se ejecuta solo al hacer new VelnoraModelo('empresa.db')
    public function __construct(string $basededatos) {
        // Pongo la hora de España para las fechas de la actividad
        date_default_timezone_set('Europe/Madrid');

        $this->bd = new PDO('sqlite:' . $basededatos);                          // abro la conexión con el archivo .db
        $this->bd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);     // si una consulta falla, lanza una excepción
        $this->bd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC); // las filas llegan como $fila['columna']

        // Mejora: creo la tabla de actividad si no existe todavía
        // (IF NOT EXISTS hace que no pase nada si ya está creada)
        $this->bd->exec('CREATE TABLE IF NOT EXISTS actividad (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fecha TEXT,
            usuario TEXT,
            accion TEXT,
            tabla TEXT,
            registro TEXT
        )');
    }

    // Compruebo que el nombre de una tabla o columna solo tiene letras, números y _
    // (los nombres de tabla no se pueden pasar como parámetro en PDO)
    private function identificador(string $nombre): string {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $nombre)) {               // si tiene algo raro (espacios, comillas, ;)...
            throw new InvalidArgumentException('Identificador SQL no válido');  // ...paro con un error
        }
        return '"' . $nombre . '"';                                             // en SQLite los nombres van entre comillas dobles
    }

    // Mejora: monta el WHERE del buscador. Busca el texto en todas las columnas.
    // Devuelve el trozo de SQL y los valores de los parámetros.
    private function filtroBusqueda(string $tabla, string $buscar): array {
        $sql = '';                                  // si no se busca nada, no hay WHERE
        $parametros = [];
        if ($buscar !== '') {
            $condiciones = [];
            $numero = 0;
            foreach ($this->dameCampos($tabla) as $campo) {
                // Cada columna lleva su propio parámetro: :b0, :b1, :b2...
                $condiciones[] = $this->identificador($campo['name']) . ' LIKE :b' . $numero;
                $parametros[':b' . $numero] = '%' . $buscar . '%';   // %texto% = que contenga el texto en cualquier parte
                $numero++;
            }
            $sql = ' WHERE ' . implode(' OR ', $condiciones);       // basta con que coincida una columna
        }
        return ['sql' => $sql, 'parametros' => $parametros];
    }

    // Mejora: cuenta los registros (para saber cuántas páginas hay)
    public function cuentaDatos(string $tabla, string $buscar = ''): int {
        $filtro = $this->filtroBusqueda($tabla, $buscar);
        $st = $this->bd->prepare('SELECT COUNT(*) FROM ' . $this->identificador($tabla) . $filtro['sql']);
        $st->execute($filtro['parametros']);        // relleno los :b0, :b1... con el texto buscado
        return (int)$st->fetchColumn();             // fetchColumn lee el único valor que devuelve COUNT(*)
    }

    // Devuelve los registros de una página (10 por página)
    public function dameDatos(string $tabla, string $buscar = '', int $pagina = 1, int $porPagina = 10): array {
        $filtro = $this->filtroBusqueda($tabla, $buscar);
        $desde = ($pagina - 1) * $porPagina;   // página 1 -> desde 0, página 2 -> desde 10...
        // LIMIT = cuántas filas traigo, OFFSET = cuántas me salto. Los paso con (int) para que sean números seguro
        $sql = 'SELECT * FROM ' . $this->identificador($tabla) . $filtro['sql']
             . ' LIMIT ' . (int)$porPagina . ' OFFSET ' . (int)$desde;
        $st = $this->bd->prepare($sql);
        $st->execute($filtro['parametros']);
        return $st->fetchAll();                     // todas las filas de esa página
    }

    // Devuelve un solo registro buscándolo por su clave (para el formulario de editar)
    public function dameRegistro(string $tabla, string $pk, mixed $id): array {
        $tabla = $this->identificador($tabla);
        $pk = $this->identificador($pk);
        $st = $this->bd->prepare("SELECT * FROM $tabla WHERE $pk = :id LIMIT 1");   // el id va como parámetro, no pegado al SQL
        $st->execute([':id' => $id]);
        return $st->fetch() ?: [];                  // si no lo encuentra, fetch da false y devuelvo un array vacío
    }

    // Columnas de la tabla (nombre, tipo, si es obligatoria, si es clave...)
    public function dameCampos(string $tabla): array {
        $tablaSQL = $this->identificador($tabla);
        return $this->bd->query("PRAGMA table_info($tablaSQL)")->fetchAll();   // PRAGMA table_info describe la tabla
    }

    // Busca cuál es la columna clave primaria (id, Identificador...)
    public function dameClavePrimaria(string $tabla): ?string {
        foreach ($this->dameCampos($tabla) as $campo) {
            if ((int)$campo['pk'] === 1) return $campo['name'];   // la que tiene pk = 1 es la clave
        }
        return null;                                // ?string significa que puede devolver texto o null
    }

    // Mejora: si falta un campo obligatorio (NOT NULL) devuelvo su nombre.
    // Si está todo bien devuelvo '' (texto vacío).
    public function campoObligatorioVacio(string $tabla, array $datos): string {
        $pk = $this->dameClavePrimaria($tabla);
        foreach ($this->dameCampos($tabla) as $campo) {
            $nombre = $campo['name'];
            if ($nombre === $pk) continue;                       // la clave es automática
            if ((int)$campo['notnull'] !== 1) continue;          // no es obligatorio
            if (isset($datos[$nombre]) && trim($datos[$nombre]) === '') {   // ha llegado vacío (o solo espacios)
                return $nombre;
            }
        }
        return '';
    }

    // Mejora: en la tabla usuarios guardo la contraseña cifrada con password_hash
    private function cifraContrasena(string $tabla, array $datos): array {
        if ($tabla === 'usuarios' && isset($datos['contrasena'])) {
            if ($datos['contrasena'] === '') {
                unset($datos['contrasena']);   // al editar, si se deja vacía no se cambia
            } else {
                // password_hash cifra con bcrypt y le añade un valor aleatorio (salt)
                $datos['contrasena'] = password_hash($datos['contrasena'], PASSWORD_DEFAULT);
            }
        }
        return $datos;
    }

    // Inserta un registro nuevo y devuelve su id
    public function insertaDatos(string $tabla, array $datos): string {
        $datos = $this->cifraContrasena($tabla, $datos);
        $permitidos = array_column($this->dameCampos($tabla), 'name');   // nombres de las columnas reales
        $pk = $this->dameClavePrimaria($tabla);
        $filtrados = [];
        foreach ($datos as $campo => $valor) {
            if (!in_array($campo, $permitidos, true)) continue;   // si no es una columna de la tabla, lo ignoro
            if ($campo === $pk && $valor === '') continue;        // la clave vacía la pone SQLite (AUTOINCREMENT)
            $filtrados[$campo] = $valor;
        }
        if (!$filtrados) throw new RuntimeException('No hay datos para insertar');

        // Preparo las dos listas del INSERT: los nombres de columna y los parámetros (:nombre, :ciudad...)
        $cols = array_map(fn($c) => $this->identificador($c), array_keys($filtrados));
        $marks = array_map(fn($c) => ':' . $c, array_keys($filtrados));
        $tablaSQL = $this->identificador($tabla);
        // Queda algo así: INSERT INTO "clientes" ("nombre","ciudad") VALUES (:nombre,:ciudad)
        $st = $this->bd->prepare("INSERT INTO $tablaSQL (".implode(',', $cols).") VALUES (".implode(',', $marks).")");
        foreach ($filtrados as $campo => $valor) $st->bindValue(':'.$campo, $valor);   // relleno cada parámetro
        $st->execute();
        return $this->bd->lastInsertId();   // devuelvo el id nuevo para guardarlo en la actividad
    }

    // Actualiza el registro que tiene ese id
    public function actualizaDatos(string $tabla, string $pk, mixed $id, array $datos): void {
        $datos = $this->cifraContrasena($tabla, $datos);
        $permitidos = array_column($this->dameCampos($tabla), 'name');
        $filtrados = [];
        foreach ($datos as $campo => $valor) {
            // todas las columnas menos la clave (la clave no se cambia)
            if ($campo !== $pk && in_array($campo, $permitidos, true)) $filtrados[$campo] = $valor;
        }
        if (!$filtrados) return;                    // si no hay nada que cambiar, no hago nada
        $sets = array_map(fn($c) => $this->identificador($c).' = :'.$c, array_keys($filtrados));   // "nombre" = :nombre, ...
        $tablaSQL = $this->identificador($tabla);
        $pkSQL = $this->identificador($pk);
        // :__pk con guiones bajos para que no se llame igual que ninguna columna
        $st = $this->bd->prepare("UPDATE $tablaSQL SET ".implode(',', $sets)." WHERE $pkSQL = :__pk");
        foreach ($filtrados as $campo => $valor) $st->bindValue(':'.$campo, $valor);
        $st->bindValue(':__pk', $id);
        $st->execute();
    }

    // Borra el registro que tiene ese id
    public function eliminaDatos(string $tabla, string $pk, mixed $id): void {
        $tablaSQL = $this->identificador($tabla);
        $pkSQL = $this->identificador($pk);
        $st = $this->bd->prepare("DELETE FROM $tablaSQL WHERE $pkSQL = :id");
        $st->execute([':id' => $id]);
    }

    // Mejora: login con password_verify.
    // Antes se comparaba con md5 en el SQL. Ahora busco el usuario y compruebo la contraseña en PHP.
    public function autentica(string $usuario, string $contrasena): ?array {
        $st = $this->bd->prepare('SELECT * FROM usuarios WHERE usuario = :usuario LIMIT 1');   // busco solo por el nombre
        $st->execute([':usuario' => $usuario]);
        $fila = $st->fetch();
        // password_verify cifra lo que ha escrito y lo compara con el hash guardado
        if ($fila && password_verify($contrasena, $fila['contrasena'])) {
            return $fila;                           // correcto: devuelvo los datos del usuario
        }
        return null;                                // usuario o contraseña incorrectos
    }

    // Tablas que puede ver un rol (tabla roles: idrol + nombre de la tabla)
    public function dameTablasRol(mixed $rol): array {
        $st = $this->bd->prepare('SELECT tabla FROM roles WHERE idrol = :rol');
        $st->execute([':rol' => $rol]);
        return array_column($st->fetchAll(), 'tabla');   // me quedo solo con la columna "tabla": ['clientes', 'pedidos'...]
    }

    // Mejora: guardo una acción en la tabla actividad
    public function registraActividad(string $usuario, string $accion, string $tabla, string $registro): void {
        $st = $this->bd->prepare('INSERT INTO actividad (fecha, usuario, accion, tabla, registro)
                                  VALUES (:fecha, :usuario, :accion, :tabla, :registro)');
        $st->execute([
            ':fecha' => date('Y-m-d H:i:s'),        // fecha y hora de ahora, por ejemplo 2026-11-24 11:13:06
            ':usuario' => $usuario,                 // quién lo ha hecho
            ':accion' => $accion,                   // login, logout, insertar, actualizar o eliminar
            ':tabla' => $tabla,                     // en qué tabla
            ':registro' => $registro,               // el id del registro
        ]);
    }

    // Mejora: últimas acciones, de la más nueva a la más antigua
    public function dameActividad(): array {
        return $this->bd->query('SELECT * FROM actividad ORDER BY id DESC LIMIT 100')->fetchAll();   // DESC = de mayor a menor id
    }
}
