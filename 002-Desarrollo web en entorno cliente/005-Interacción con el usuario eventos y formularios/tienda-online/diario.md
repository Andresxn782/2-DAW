# Diario de desarrollo

Tienda hecha con ayuda de Claude Code. Cada paso se probó en el navegador antes de su commit.

| Paso | Qué se pidió (resumen) | Qué generó | Qué estaba mal o era dudoso | Qué se cambió y por qué |
| ---- | ---------------------- | ---------- | --------------------------- | ----------------------- |
| 1 | Tienda de plantas con 6 productos, carrito vacío y formulario de envío y pago. Sin JavaScript. | `index.html` y `estilos.css`. Cada botón «Añadir» lleva `data-id`, `data-nombre` y `data-precio`. | Sin `method`, el formulario se envía por GET y los datos de la tarjeta saldrían en la URL. | Se puso `method="post"`. Comprobado: los 15 controles tienen `name` y `label`, los radios comparten `name="envio"` y la primera provincia tiene `value=""`. |
