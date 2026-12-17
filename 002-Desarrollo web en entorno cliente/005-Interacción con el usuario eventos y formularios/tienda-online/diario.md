# Diario de desarrollo

Tienda hecha con ayuda de Claude Code. Cada paso se probó en el navegador antes de su commit.

| Paso | Qué se pidió (resumen) | Qué generó | Qué estaba mal o era dudoso | Qué se cambió y por qué |
| ---- | ---------------------- | ---------- | --------------------------- | ----------------------- |
| 1 | Tienda de plantas con 6 productos, carrito vacío y formulario de envío y pago. Sin JavaScript. | `index.html` y `estilos.css`. Cada botón «Añadir» lleva `data-id`, `data-nombre` y `data-precio`. | Sin `method`, el formulario se envía por GET y los datos de la tarjeta saldrían en la URL. | Se puso `method="post"`. Comprobado: los 15 controles tienen `name` y `label`, los radios comparten `name="envio"` y la primera provincia tiene `value=""`. |
| 2 | Un solo manejador de `click` en el catálogo que guarde los productos en un array y actualice el contador. | `tienda.js` con `carrito`, `anadirProducto()` y `actualizarContador()`. Cada línea guarda `id`, `nombre`, `precio` y `cantidad`. | El precio de `data-` llega como texto, y un click fuera del botón también llega al manejador. | Se usa `Number()` para el precio y `closest('.anadir')` para ignorar otros clicks. Comprobado: tres clicks en Cactus dejan una línea con 3 unidades y el contador en 3. |
| 3 | Repintar el carrito entero desde el array, con botones +, − y eliminar, y un solo manejador en la lista. | `pintarCarrito()`, `cambiarCantidad()`, `eliminarProducto()` y `formatearPrecio()`. | Al repintar se borra el botón pulsado, así que quien usa teclado pierde el foco en cada click. | Tras repintar se devuelve el foco al mismo botón (o al carrito si la línea ya no existe). Comprobado: añadir, subir, bajar hasta 0 y eliminar dejan bien las líneas, el total y el contador. |
