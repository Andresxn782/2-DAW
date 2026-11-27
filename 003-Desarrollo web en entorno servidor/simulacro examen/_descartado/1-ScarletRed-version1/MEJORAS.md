# Mejoras · ScarletRed

*Panel de administración con login, roles y CRUD (MVC)*

Panel en PHP con patrón MVC (modelo.php, controlador.php y vista.php) sobre la base de datos SQLite empresa.db. Usuarios de prueba: admin / admin (todo) y ventas / ventas123 (solo clientes, productos, pedidos y facturas).

Para hacer las mejoras me ayudé de una IA (Claude). Yo elegí qué mejorar, revisé el código y lo probé en XAMPP. En el código, las mejoras están marcadas con comentarios que empiezan por «Mejora».

## Índice

1. Contraseñas con password_hash y password_verify
2. Eliminar por POST y con confirmación
3. Buscador y paginación
4. Comprobar los campos obligatorios
5. Avisos de éxito y error, y try/catch
6. Registro de actividad
7. Límite de intentos de login
8. Inputs según el tipo de columna y contraseña oculta
9. Nuevo usuario con otro rol
10. Tema escarlata y login nuevo *(visual)*
11. Pantalla de Inicio con tarjetas *(visual)*

## 1. Contraseñas con password_hash y password_verify

**Qué mejora:** Las contraseñas se guardan cifradas con bcrypt en lugar de md5.

**Por qué:** md5 ya no es seguro: hay tablas con millones de contraseñas ya calculadas y se descifran al momento. password_hash añade un valor aleatorio (salt) a cada contraseña y es lento a propósito.

**Cómo lo he hecho:** En el login busco al usuario solo por su nombre y compruebo la contraseña en PHP con password_verify. Al crear o editar un usuario, la contraseña se cifra antes de guardarla. Si al editar se deja vacía, no se cambia.

```php
// modelo.php
$st = $this->bd->prepare('SELECT * FROM usuarios WHERE usuario = :usuario LIMIT 1');
$st->execute([':usuario' => $usuario]);
$fila = $st->fetch();
if ($fila && password_verify($contrasena, $fila['contrasena'])) {
    return $fila;
}
```

## 2. Eliminar por POST y con confirmación

**Qué mejora:** El botón Eliminar es ahora un pequeño formulario POST que pregunta antes de borrar.

**Por qué:** Antes se borraba con un enlace GET (?eliminar=5): bastaba con abrir esa URL, o que el navegador la cargara sola, para perder un registro. Las acciones que cambian datos deben ir por POST.

**Cómo lo he hecho:** En la vista, cada fila tiene un formulario con un campo oculto con el id. El onsubmit lanza confirm(), y si se cancela no se envía. El controlador borra solo si llega $_POST['eliminar'].

```html
<form method="POST" onsubmit="return confirm('¿Seguro que quieres eliminar este registro?')">
  <input type="hidden" name="eliminar" value="<?= $this->h($fila[$pk]) ?>">
  <button type="submit" class="eliminar">Eliminar</button>
</form>
```

## 3. Buscador y paginación

**Qué mejora:** Encima de cada tabla hay un buscador, y los registros se muestran de 10 en 10 con enlaces de página.

**Por qué:** Con muchos registros (lineas_pedido tiene 40) era incómodo encontrar uno concreto, y cargar una tabla enorme de golpe es lento.

**Cómo lo he hecho:** El buscador va por GET. En el modelo monto un WHERE con LIKE en todas las columnas, cada una con su parámetro (:b0, :b1...), y uso LIMIT y OFFSET. El controlador calcula el número de páginas con ceil(total / 10).

```php
// modelo.php
$desde = ($pagina - 1) * $porPagina;   // página 2 -> salta 10
$sql = 'SELECT * FROM ' . $this->identificador($tabla) . $filtro['sql']
     . ' LIMIT ' . (int)$porPagina . ' OFFSET ' . (int)$desde;
```

## 4. Comprobar los campos obligatorios

**Qué mejora:** Si falta un campo obligatorio (NOT NULL), sale un aviso y se vuelve al formulario.

**Por qué:** Antes SQLite lanzaba un error técnico y la página se rompía.

**Cómo lo he hecho:** Con PRAGMA table_info sé qué columnas tienen notnull = 1. Si alguna llega vacía, el controlador guarda el aviso y redirige al formulario. Además, en el HTML esos campos llevan required.

```php
if ((int)$campo['notnull'] !== 1) continue;
if (isset($datos[$nombre]) && trim($datos[$nombre]) === '') {
    return $nombre;   // devuelve el campo que falta
}
```

## 5. Avisos de éxito y error, y try/catch

**Qué mejora:** Después de añadir, editar o borrar sale un aviso verde, o uno rojo si algo falla.

**Por qué:** El usuario no sabía si la acción había funcionado. Y si la base de datos fallaba, se veía el error de PHP.

**Cómo lo he hecho:** Guardo el aviso en $_SESSION['mensaje'] antes de redirigir. La vista lo pinta y lo borra, así solo se ve una vez. Las operaciones van dentro de try/catch (PDOException).

```php
private function ponMensaje(string $tipo, string $texto): void {
    $_SESSION['mensaje'] = ['tipo' => $tipo, 'texto' => $texto];
}
```

## 6. Registro de actividad

**Qué mejora:** Hay una tabla actividad y una pantalla, solo para el administrador, con quién hizo qué y cuándo.

**Por qué:** Antes no se sabía quién había cambiado o borrado un dato. Ahora queda rastro (auditoría).

**Cómo lo he hecho:** El modelo crea la tabla con CREATE TABLE IF NOT EXISTS. El controlador llama a registraActividad() en el login, el logout, al insertar, al actualizar y al eliminar. Para ver la pantalla hay que ir a ?ver=actividad, y solo se muestra si el rol es 1.

```php
$this->modelo->registraActividad($usuario, 'insertar', $tabla, $id);
```

## 7. Límite de intentos de login

**Qué mejora:** Después de 5 contraseñas incorrectas seguidas hay que esperar 1 minuto.

**Por qué:** Frena a quien prueba contraseñas sin parar (fuerza bruta).

**Cómo lo he hecho:** En login.php cuento los fallos en $_SESSION['intentos']. Al llegar a 5 guardo bloqueado_hasta = time() + 60. Mientras no pase ese tiempo, redirijo con ?error=bloqueado.

```php
if ($_SESSION['intentos'] >= 5) {
    $_SESSION['bloqueado_hasta'] = time() + 60;
    $_SESSION['intentos'] = 0;
}
```

## 8. Inputs según el tipo de columna y contraseña oculta

**Qué mejora:** El formulario usa number, date, email o password según la columna. En la tabla, la contraseña sale como ••••••.

**Por qué:** El navegador ayuda a validar (no deja escribir letras en un número) y la contraseña, ni siquiera cifrada, se muestra nunca.

**Cómo lo he hecho:** La función tipoInput() mira el nombre y el tipo de la columna (INTEGER, REAL, fecha...).

```php
if ($nombre === 'contrasena') return 'password';
if (str_contains($nombre, 'fecha')) return 'date';
if ($tipo === 'INTEGER' || $tipo === 'REAL') return 'number';
```

## 9. Nuevo usuario con otro rol

**Qué mejora:** He creado el usuario ventas con el rol 2, que solo ve 4 tablas.

**Por qué:** Para comprobar que los roles funcionan de verdad: si pones en la URL una tabla que no te corresponde, te lleva a la primera de tu lista.

**Cómo lo he hecho:** He añadido 4 filas en la tabla roles (idrol 2) y el usuario con su contraseña cifrada.

## 10. Tema escarlata y login nuevo · Visual

**Qué mejora:** Todo el panel tiene un tema rojo escarlata, con tarjetas redondeadas, sombras suaves, tablas con filas alternas y botones redondeados. El login es una pantalla partida: la marca con un degradado a la izquierda y el formulario a la derecha.

**Por qué:** El diseño original se parecía al panel de WordPress (azul y gris) y no tenía nada que ver con el nombre ScarletRed. El login era una caja pequeña en medio de la pantalla.

**Cómo lo he hecho:** He reescrito estilo.css con variables de color en :root, así cada color se cambia en un solo sitio. El login usa flexbox con dos mitades y, en el móvil, una media query las pone una encima de otra.

```css
:root {
  --rojo: #c0262d;
  --rojo-oscuro: #8f1a20;
}
.boton-primario { background: var(--rojo); }
tbody tr:nth-child(even) { background: #fcfbfd; }   /* cebra */
```

## 11. Pantalla de Inicio con tarjetas · Visual

**Qué mejora:** Al entrar aparece un saludo y una tarjeta por cada tabla que puede ver el usuario, con su número de registros. El administrador ve además las 5 últimas acciones. La cabecera muestra un círculo con la inicial del usuario.

**Por qué:** Antes se entraba directamente a la primera tabla, sin una vista general del estado de los datos.

**Cómo lo he hecho:** En index.php, si no llega ?tabla ni ?ver, pinto el Inicio. El controlador tiene resumen(), que recorre las tablas permitidas y llama a cuentaDatos(), y ultimasAcciones(), que usa array_slice para quedarse con 5. Las tarjetas son una rejilla CSS Grid.

```php
public function resumen(): array {
    $resumen = [];
    foreach ($this->tablasPermitidas() as $tabla) {
        $resumen[$tabla] = $this->modelo->cuentaDatos($tabla);
    }
    return $resumen;
}
```
