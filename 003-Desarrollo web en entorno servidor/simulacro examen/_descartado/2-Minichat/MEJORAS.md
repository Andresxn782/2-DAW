# Mejoras · Minichat «Turquesa»

*Chat con salas: HTML + JavaScript (fetch) + PHP + SQLite*

index.html es el cliente: pide los mensajes al servidor cada segundo. servidor.php responde en JSON y guarda en chat.db.

Para hacer las mejoras me ayudé de una IA (Claude). Yo elegí qué mejorar, revisé el código y lo probé en XAMPP. En el código, las mejoras están marcadas con comentarios que empiezan por «Mejora».

## Índice

1. Arreglado el fallo del «&»: envío por POST con FormData
2. Validación en el servidor
3. Solo se piden los mensajes nuevos
4. Salas
5. Mis mensajes a la derecha y en verde
6. Recordar el nombre con localStorage
7. Pantalla de entrada nueva *(visual)*
8. Avisos de error y seguridad al pintar

## 1. Arreglado el fallo del «&»: envío por POST con FormData

**Qué mejora:** Los mensajes se envían por POST en vez de en la URL.

**Por qué:** Con encodeURI, un mensaje como «pan & vino» llegaba como «pan »: el & separa los parámetros de la URL. Además, los mensajes quedaban en el historial y en los registros de Apache.

**Cómo lo he hecho:** Uso FormData, que codifica bien &, #, tildes y emojis. En el servidor leo $_POST.

```javascript
let datos = new FormData()
datos.append("usuario", nombre)
datos.append("mensaje", mensaje)
datos.append("sala", selectorSala.value)
fetch("servidor.php?accion=post", { method: "POST", body: datos })
```

## 2. Validación en el servidor

**Qué mejora:** El servidor rechaza nombres o mensajes vacíos y de más de 30 o 500 caracteres.

**Por qué:** Nunca hay que fiarse solo del navegador: cualquiera puede llamar a servidor.php directamente.

**Cómo lo he hecho:** Uso trim() y mb_strlen() (cuenta bien las tildes). Si algo está mal, respondo con el código 400 y un mensaje de error en JSON, que el cliente muestra.

```php
if ($usuario == '' || $mensaje == '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El nombre y el mensaje no pueden estar vacíos']);
    exit();
}
```

## 3. Solo se piden los mensajes nuevos

**Qué mejora:** Cada segundo se piden solo los mensajes posteriores al último que ya tengo, y se añaden al final.

**Por qué:** Antes se descargaban todos los mensajes cada segundo y se borraba y repintaba todo, aunque no hubiera nada nuevo.

**Cómo lo he hecho:** Guardo ultimoId en JavaScript y lo envío como ?desde=. El servidor hace WHERE id > :desde. Cada nueva petición se programa cuando termina la anterior, y si llega un id repetido lo salto.

```sql
SELECT id, usuario, fecha, mensaje FROM mensajes
WHERE sala = :sala AND id > :desde
ORDER BY id ASC
```

## 4. Salas

**Qué mejora:** Los mensajes pertenecen a una sala: general, clase o examen.

**Por qué:** Separa las conversaciones por tema.

**Cómo lo he hecho:** He añadido la columna sala a la tabla mensajes. El servidor solo acepta las salas permitidas (in_array). Al cambiar de sala se vacía la pantalla y se pide desde ultimoId = 0.

```php
$salasPermitidas = ['general', 'clase', 'examen'];
if (!in_array($sala, $salasPermitidas)) { http_response_code(400); ... }
```

## 5. Mis mensajes a la derecha y en verde

**Qué mejora:** Los mensajes propios salen alineados a la derecha y con otro color.

**Por qué:** Así se sigue la conversación de un vistazo, como en cualquier aplicación de chat.

**Cómo lo he hecho:** Si mensaje.usuario coincide con mi nombre, añado la clase mio. En el CSS, .mio lleva align-self: flex-end.

```php
if(mensaje.usuario == nombre){
  articulo.classList.add("mio")
}
```

## 6. Recordar el nombre con localStorage

**Qué mejora:** Al volver a abrir el chat, se entra directamente.

**Por qué:** En el original el nombre se guardaba en localStorage pero nunca se leía.

**Cómo lo he hecho:** Al cargar la página leo localStorage.getItem("usuario"). Si existe, llamo a entrar(). El botón Salir lo borra.

```javascript
let nombreGuardado = localStorage.getItem("usuario")
if(nombreGuardado){
  entrar(nombreGuardado)
}
```

## 7. Pantalla de entrada nueva · Visual

**Qué mejora:** La entrada es ahora una tarjeta con logo, título, campo de nombre, elección de sala y botón. Entra con una animación y tiene el fondo con degradado.

**Por qué:** La entrada original era una caja gris muy sosa. Además, solo se podía entrar con el botón.

**Cómo lo he hecho:** Todo con CSS: linear-gradient, border-radius, box-shadow y una animación con @keyframes. Añadí un select de sala que pasa su valor al chat, y que se pueda entrar pulsando Enter. No deja entrar sin nombre.

```css
@keyframes aparecer{
  from{ opacity:0; transform:translateY(20px); }
  to{ opacity:1; transform:translateY(0); }
}
```

## 8. Avisos de error y seguridad al pintar

**Qué mejora:** Si el servidor no responde o rechaza el mensaje, sale un aviso rojo. Los mensajes se pintan con textContent.

**Por qué:** El usuario sabe qué ha pasado. Y si alguien escribe código HTML, se ve como texto y no se ejecuta (XSS).

**Cómo lo he hecho:** La función mostrarError() enseña u oculta la caja. Los mensajes se crean con createElement y textContent, nunca con innerHTML.
