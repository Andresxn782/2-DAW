<?php
/*
 * CONTROLADOR: recibe lo que llega por GET y POST, decide qué hacer y llama al modelo.
 *
 * Mejoras que he añadido:
 *  - Eliminar por POST (antes era un enlace con GET: ?eliminar=5).
 *  - Mensajes de aviso ("Registro añadido...") guardados en la sesión.
 *  - try/catch para que un error de la base de datos no rompa la página.
 *  - Guardar en la tabla actividad cada login, logout, alta, cambio y borrado.
 */
class VelnoraControlador {
    private VelnoraModelo $modelo;                  // el modelo que me pasan al crear el controlador

    public function __construct(VelnoraModelo $modelo) {
        $this->modelo = $modelo;                    // lo guardo para usarlo en el resto de métodos
    }

    // Comprueba usuario y contraseña. Si son correctos, guarda sus datos en la sesión.
    public function login(string $usuario, string $contrasena): bool {
        $fila = $this->modelo->autentica($usuario, $contrasena);
        if (!$fila) return false;                   // datos incorrectos
        session_regenerate_id(true);                // cambio el id de la sesión al entrar, por seguridad
        $_SESSION['llave'] = 'velnora';             // marca de "ha iniciado sesión" (index.php la comprueba)
        $_SESSION['rol'] = $fila['rol'];            // para saber qué tablas puede ver
        $_SESSION['nombre'] = $fila['nombre'];      // para enseñarlo en la cabecera
        $_SESSION['usuario'] = $fila['usuario'];   // lo guardo para la actividad
        $this->modelo->registraActividad($fila['usuario'], 'login', '-', '-');
        return true;
    }

    // Cierra la sesión
    public function logout(): void {
        if (isset($_SESSION['usuario'])) {
            $this->modelo->registraActividad($_SESSION['usuario'], 'logout', '-', '-');   // apunto que ha salido
        }
        $_SESSION = [];                             // vacío los datos de la sesión
        if (ini_get('session.use_cookies')) {
            // borro la cookie de la sesión poniéndole una fecha que ya ha pasado
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();                          // destruyo la sesión en el servidor
    }

    // El rol 1 es el administrador
    public function esAdmin(): bool {
        return isset($_SESSION['rol']) && $_SESSION['rol'] == 1;
    }

    // Tablas que puede ver el usuario que ha entrado
    public function tablasPermitidas(): array {
        return $this->modelo->dameTablasRol($_SESSION['rol'] ?? '');
    }

    // Lee ?tabla= de la URL. Si pide una tabla que su rol no puede ver, le doy la primera de su lista.
    public function tablaSolicitada(): string {
        $permitidas = $this->tablasPermitidas();
        $tabla = $_GET['tabla'] ?? ($permitidas[0] ?? 'clientes');
        if (!in_array($tabla, $permitidas, true)) $tabla = $permitidas[0] ?? 'clientes';
        return $tabla;
    }

    // Mejora: guardo un aviso en la sesión para enseñarlo después de redirigir
    private function ponMensaje(string $tipo, string $texto): void {
        $_SESSION['mensaje'] = ['tipo' => $tipo, 'texto' => $texto];   // tipo: 'ok' (verde) o 'error' (rojo)
    }

    // Leo el aviso y lo borro, para que solo se vea una vez
    public function tomaMensaje(): ?array {
        $mensaje = $_SESSION['mensaje'] ?? null;
        unset($_SESSION['mensaje']);
        return $mensaje;
    }

    // Hace la acción que toque (insertar, actualizar, eliminar o listar) y devuelve los datos para la vista
    public function procesaCrud(string $tabla): array {
        $accion = $_GET['accion'] ?? 'listar';     // por defecto, listar
        $campos = $this->modelo->dameCampos($tabla);
        $pk = $this->modelo->dameClavePrimaria($tabla);
        $usuario = $_SESSION['usuario'] ?? 'desconocido';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {    // ha llegado un formulario
            // Quito del POST los botones, que no son columnas de la tabla
            $datos = $_POST;
            unset($datos['insertar'], $datos['actualizar'], $datos['eliminar']);

            // Mejora: si falta un campo obligatorio, aviso y vuelvo al formulario
            if (isset($_POST['insertar']) || isset($_POST['actualizar'])) {
                $vacio = $this->modelo->campoObligatorioVacio($tabla, $datos);
                if ($vacio !== '') {
                    $this->ponMensaje('error', 'El campo "' . $vacio . '" es obligatorio.');
                    if (isset($_POST['actualizar'])) {
                        // estaba editando: vuelvo a editar el mismo registro
                        header('Location:index.php?tabla=' . urlencode($tabla) . '&accion=editar&id=' . urlencode((string)($datos[$pk] ?? '')));
                    } else {
                        // estaba creando: vuelvo al formulario de nuevo
                        header('Location:index.php?tabla=' . urlencode($tabla) . '&accion=nuevo');
                    }
                    exit();
                }
            }

            try {                                   // si algo falla en la base de datos, salto al catch
                // Mejora: eliminar por POST
                if (isset($_POST['eliminar']) && $pk) {
                    $this->modelo->eliminaDatos($tabla, $pk, $_POST['eliminar']);
                    $this->modelo->registraActividad($usuario, 'eliminar', $tabla, (string)$_POST['eliminar']);
                    $this->ponMensaje('ok', 'Registro eliminado correctamente.');
                }
                if (isset($_POST['insertar'])) {
                    $id = $this->modelo->insertaDatos($tabla, $datos);   // me devuelve el id nuevo
                    $this->modelo->registraActividad($usuario, 'insertar', $tabla, $id);
                    $this->ponMensaje('ok', 'Registro añadido correctamente.');
                }
                if (isset($_POST['actualizar']) && $pk) {
                    $id = $datos[$pk] ?? null;      // el id viene en el campo de la clave (que es de solo lectura)
                    $this->modelo->actualizaDatos($tabla, $pk, $id, $datos);
                    $this->modelo->registraActividad($usuario, 'actualizar', $tabla, (string)$id);
                    $this->ponMensaje('ok', 'Registro actualizado correctamente.');
                }
            } catch (PDOException $e) {
                // Si falla la base de datos no enseño el error técnico, solo un aviso
                $this->ponMensaje('error', 'No se ha podido guardar. Revisa los datos.');
            }
            // Después de un POST redirijo, así al recargar no se envía otra vez el formulario
            $this->redirigeTabla($tabla);
        }

        $registro = [];
        if ($accion === 'editar' && isset($_GET['id']) && $pk) {
            $registro = $this->modelo->dameRegistro($tabla, $pk, $_GET['id']);   // datos para rellenar el formulario
        }

        // Mejora: buscador y paginación
        $buscar = trim($_GET['buscar'] ?? '');
        $porPagina = 10;
        $total = $this->modelo->cuentaDatos($tabla, $buscar);
        $paginas = (int)ceil($total / $porPagina);       // ceil redondea hacia arriba: 21 registros -> 3 páginas
        if ($paginas < 1) $paginas = 1;                  // como mínimo hay una página
        $pagina = (int)($_GET['pagina'] ?? 1);           // (int) por si llega algo que no es un número
        if ($pagina < 1) $pagina = 1;                    // ni menos de la primera...
        if ($pagina > $paginas) $pagina = $paginas;      // ...ni más de la última

        // Devuelvo todo lo que necesita la vista para pintar
        return [
            'tabla' => $tabla,
            'accion' => $accion,
            'campos' => $campos,
            'pk' => $pk,
            'registro' => $registro,
            'buscar' => $buscar,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'total' => $total,
            // las filas solo hacen falta en el listado
            'datos' => $accion === 'listar' ? $this->modelo->dameDatos($tabla, $buscar, $pagina, $porPagina) : []
        ];
    }

    // Mejora visual: cuántos registros tiene cada tabla que puede ver el usuario (para la pantalla de Inicio)
    public function resumen(): array {
        $resumen = [];
        foreach ($this->tablasPermitidas() as $tabla) {
            $resumen[$tabla] = $this->modelo->cuentaDatos($tabla);   // por ejemplo 'clientes' => 10
        }
        return $resumen;
    }

    // Mejora visual: las 5 últimas acciones para la pantalla de Inicio (solo el administrador)
    public function ultimasAcciones(): array {
        return array_slice($this->actividad(), 0, 5);   // array_slice corta las 5 primeras
    }

    // Mejora: solo el administrador puede ver la actividad
    public function actividad(): array {
        if ($this->esAdmin()) {
            return $this->modelo->dameActividad();
        }
        return [];                                  // a los demás les devuelvo una lista vacía
    }

    // Vuelve al listado de la tabla y termina (never = esta función nunca vuelve, siempre acaba en exit)
    private function redirigeTabla(string $tabla): never {
        header('Location:index.php?tabla='.urlencode($tabla));
        exit();
    }
}
