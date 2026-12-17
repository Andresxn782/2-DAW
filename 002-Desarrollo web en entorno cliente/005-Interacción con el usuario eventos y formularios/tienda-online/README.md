# Rincón Verde

Tarea del Tema 5: mini tienda online de plantas con catálogo, carrito y pago simulado.
Hecha con HTML, CSS y JavaScript, sin servidor.

## Cómo abrirla

Abre `index.html` en el navegador. Para probar el pago usa datos inventados, por ejemplo:

- DNI: `12345678Z`
- Tarjeta: `4111 1111 1111 1111`
- Caducidad: cualquier mes futuro, como `12/30`
- CVV: `123`

## Qué hace

- **Catálogo:** 6 plantas que se añaden al carrito.
- **Carrito:** cambia cantidades, elimina productos y calcula el total con los gastos de envío. Se conserva al recargar la página.
- **Formulario:** da formato a la tarjeta y la caducidad mientras se escribe, y muestra cada error junto a su campo.
- **Confirmación:** muestra el número de pedido y el resumen, y vacía el carrito.

Los datos del formulario y de la tarjeta no se guardan ni se envían a ningún sitio.

## Archivos

| Archivo | Contenido |
| ------- | --------- |
| `index.html` | Catálogo, carrito, formulario y confirmación |
| `estilos.css` | Estilos |
| `tienda.js` | Carrito, eventos, validación y pedido |
| `validaciones.js` | Una función por cada formato (DNI, email, tarjeta...) |
| `pruebas.html` y `pruebas.js` | Tabla de casos válidos e inválidos de cada formato |
| `diario.md` | Diario de desarrollo, con una entrada por paso |

## Limitaciones

- El DNI no admite NIE.
- De la tarjeta solo se comprueba que tenga 16 dígitos, no que el número exista.
- Al corregir un dígito en medio de la tarjeta, el cursor salta al final.

## Pasos

- [x] Paso 1: La tienda en HTML
- [x] Paso 2: Añadir al carrito
- [x] Paso 3: Pintar el carrito
- [x] Paso 4: Procesar el pedido
- [x] Paso 5: Ayudas al escribir
- [x] Paso 6: Validar antes de pagar
- [x] Paso 7: Formatos con expresiones regulares
- [x] Paso 8: Toques finales
