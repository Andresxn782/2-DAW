# Reporte de proyecto

## Información de generación

- **Fecha:** 17/12/2026, 22:24:48
- **Proyecto documentado:** `tienda-online`
- **Generador:** jocarsa | documentacion
- **Procesamiento:** local en navegador

## Estructura del proyecto

```text
└── tienda-online
    ├── README.md
    ├── diario.md
    ├── estilos.css
    ├── index.html
    ├── pruebas.html
    ├── pruebas.js
    ├── tienda.js
    └── validaciones.js
```

## Bases de datos SQLite

Esta sección documenta únicamente el esquema. No se vuelcan registros ni datos de usuario.

No se han encontrado bases SQLite.

## Código (intercalado)

# tienda-online

**diario.md**

```markdown
# Diario de desarrollo

Tienda hecha con ayuda de Claude Code. Cada paso se probó en el navegador antes de su commit.

| Paso | Qué se pidió (resumen)                                                                                                      | Qué generó                                                                                                                       | Qué estaba mal o era dudoso                                                                                                                                                                       | Qué se cambió y por qué                                                                                                                                                                                                                                                   |
| ---- | --------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1    | Tienda de plantas con 6 productos, carrito vacío y formulario de envío y pago. Sin JavaScript.                              | `index.html` y `estilos.css`. Cada botón «Añadir» lleva `data-id`, `data-nombre` y `data-precio`.                                | Sin `method`, el formulario se envía por GET y los datos de la tarjeta saldrían en la URL.                                                                                                        | Se puso `method="post"`. Comprobado: los 15 controles tienen `name` y `label`, los radios comparten `name="envio"` y la primera provincia tiene `value=""`.                                                                                                               |
| 2    | Un solo manejador de `click` en el catálogo que guarde los productos en un array y actualice el contador.                   | `tienda.js` con `carrito`, `anadirProducto()` y `actualizarContador()`. Cada línea guarda `id`, `nombre`, `precio` y `cantidad`. | El precio de `data-` llega como texto, y un click fuera del botón también llega al manejador.                                                                                                     | Se usa `Number()` para el precio y `closest('.anadir')` para ignorar otros clicks. Comprobado: tres clicks en Cactus dejan una línea con 3 unidades y el contador en 3.                                                                                                   |
| 3    | Repintar el carrito entero desde el array, con botones +, − y eliminar, y un solo manejador en la lista.                    | `pintarCarrito()`, `cambiarCantidad()`, `eliminarProducto()` y `formatearPrecio()`.                                              | Al repintar se borra el botón pulsado, así que quien usa teclado pierde el foco en cada click.                                                                                                    | Tras repintar se devuelve el foco al mismo botón (o al carrito si la línea ya no existe). Comprobado: añadir, subir, bajar hasta 0 y eliminar dejan bien las líneas, el total y el contador.                                                                              |
| 4    | Escuchar `submit`, recoger los datos con `FormData`, sumar los gastos de envío y mostrar un resumen.                        | `pintarResumen()`, `calcularGastos()` y `pintarTotal()`.                                                                         | Con el carrito vacío, elegir un envío ya cobraba gastos. Además, lo que escribe el usuario no debe interpretarse como HTML en el resumen.                                                         | Sin productos los gastos son 0, y el resumen usa `textContent`. Comprobado: con Intro y con el botón sale el resumen sin recargar, y `<b>` en la dirección se ve como texto. Todavía se puede enviar incompleto (paso 6).                                                 |
| 5    | Formatear tarjeta, caducidad, CVV y móvil con `input`, contador de notas y botón Pagar activado con `change` en la casilla. | `formatearTarjeta()`, `formatearCaducidad()`, `formatearMovil()` y `soloDigitos()`.                                              | Si la barra sale con 2 dígitos, al borrar vuelve a aparecer y el campo se atasca. Al pegar `+34 612 345 678`, el 34 se colaba en el número.                                                       | La barra sale con el tercer dígito y se quita el prefijo `+34` o `0034`. Comprobado: pegar `4111111111111111` deja `4111 1111 1111 1111`, y pegar letras deja el campo vacío.                                                                                             |
| 6    | Una función `validar` que devuelva la lista de errores, con cada mensaje junto a su campo y el foco en el primero.          | `validar()`, `mostrarError()`, `quitarError()` y `enfocarCampo()`.                                                               | Se podía pagar con el carrito vacío y con campos llenos de espacios. Los avisos del navegador tapaban los propios. Pagar está desactivado sin las condiciones, así que su error casi nunca se ve. | Se valida también el carrito, se usa `trim()` y el formulario lleva `novalidate`. El error de las condiciones se deja por si el envío no viene del botón. Comprobado: con todo vacío salen todos los errores, el foco va al nombre y cada mensaje desaparece al corregir. |
| 7    | Patrones para nombre, email, móvil, CP, DNI, tarjeta y caducidad, con una tabla de casos válidos e inválidos.               | `validaciones.js` con una función por formato, y la tabla de casos en `pruebas.html`.                                            | Un patrón solo mira la forma: no sabe si la letra del DNI es la correcta ni si la tarjeta ha vencido. La tarjeta se ve con espacios.                                                              | La letra se calcula con el resto entre 23, la caducidad se compara con la fecha de hoy y la tarjeta se limpia de espacios. Comprobado: 52 casos sin fallos; `12345678Z` vale, `12345678A` y `13/27` no.                                                                   |
| 8    | Guardar el carrito en `localStorage`, pantalla de confirmación con número de pedido y README.                               | `guardarCarrito()`, `cargarCarrito()` y `mostrarConfirmacion()`.                                                                 | La primera vez `localStorage` devuelve `null`, y un texto dañado haría fallar `JSON.parse` y con él toda la página. El resumen usa el carrito, así que no se puede vaciar antes.                  | `cargarCarrito()` devuelve un carrito vacío en esos casos, y primero se pinta el resumen y luego se vacía todo. Comprobado: al recargar siguen los productos, tras pagar queda vacío y en `localStorage` solo está el carrito.                                            |
```

**estilos.css**

```css
/* ----- VARIABLES DE COLOR ----- */
:root {
  --color-fondo: #f3f6f1;
  --color-panel: #ffffff;
  --color-texto: #1f2a22;
  --color-texto-suave: #56635a;
  --color-principal: #2f6b3f;
  --color-principal-suave: #dfeee1;
  --color-error: #b3261e;
  --color-borde: #8a978d;
  --color-linea: #d9e0da;
}

/* ----- ESTILOS GENERALES ----- */
* {
  box-sizing: border-box;
}

body {
  margin: 0;
  font-family: system-ui, 'Segoe UI', Roboto, sans-serif;
  line-height: 1.5;
  background: var(--color-fondo);
  color: var(--color-texto);
}

main {
  max-width: 960px;
  margin: 0 auto;
  padding: 16px;
}

.panel {
  margin-top: 24px;
  padding: 24px;
  background: var(--color-panel);
  border-radius: 12px;
}

.panel h2 {
  margin-top: 0;
}

.boton {
  padding: 10px 18px;
  border: 0;
  border-radius: 8px;
  background: var(--color-principal);
  color: #ffffff;
  font: inherit;
  font-weight: bold;
  cursor: pointer;
}

.boton:disabled {
  background: var(--color-linea);
  color: var(--color-texto-suave);
  cursor: not-allowed;
}

:focus-visible {
  outline: 3px solid var(--color-principal);
  outline-offset: 2px;
}

/* ----- CABECERA ----- */
.cabecera {
  position: sticky;
  top: 0;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 24px;
  background: var(--color-panel);
  border-bottom: 1px solid var(--color-linea);
}

.cabecera h1 {
  margin: 0;
  font-size: 24px;
  color: var(--color-principal);
}

.enlace-carrito {
  color: inherit;
  text-decoration: none;
}

.contador {
  display: inline-block;
  min-width: 26px;
  padding: 0 8px;
  border-radius: 999px;
  background: var(--color-principal);
  color: #ffffff;
  font-weight: bold;
  text-align: center;
}

/* Deja hueco para la cabecera fija al saltar a una sección o a un campo */
section,
input,
select,
textarea {
  scroll-margin-top: 90px;
}

/* ----- CATÁLOGO ----- */
.catalogo {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 16px;
}

.producto {
  padding: 16px;
  background: var(--color-panel);
  border-radius: 12px;
}

.producto h3,
.producto p {
  margin: 8px 0;
}

.producto p {
  color: var(--color-texto-suave);
}

.producto .precio {
  color: var(--color-texto);
  font-weight: bold;
}

.producto .boton {
  width: 100%;
}

.dibujo {
  display: block;
  padding: 16px;
  border-radius: 8px;
  background: var(--color-principal-suave);
  font-size: 56px;
  line-height: 1.2;
  text-align: center;
}

/* ----- CARRITO ----- */
.lista-carrito {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Nombre, −, cantidad, +, subtotal y eliminar */
.lista-carrito li {
  display: grid;
  grid-template-columns: 1fr 40px 32px 40px 90px 40px;
  align-items: center;
  gap: 8px;
  padding: 8px 0;
  border-bottom: 1px solid var(--color-linea);
  text-align: center;
}

.lista-carrito li > :first-child {
  text-align: left;
}

.boton-linea {
  height: 40px;
  border: 1px solid var(--color-borde);
  border-radius: 8px;
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
}

/* En móvil el nombre ocupa su propia fila */
@media (max-width: 480px) {
  .lista-carrito li {
    grid-template-columns: 40px 32px 40px 1fr 40px;
  }

  .lista-carrito li > :first-child {
    grid-column: 1 / -1;
  }
}

.gastos {
  margin-bottom: 0;
  color: var(--color-texto-suave);
  text-align: right;
}

.total {
  margin: 0;
  font-size: 20px;
  text-align: right;
}

/* ----- FORMULARIO ----- */
fieldset {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 16px;
  margin: 0 0 24px;
  padding: 16px;
  border: 1px solid var(--color-linea);
  border-radius: 8px;
}

legend {
  padding: 0 8px;
  font-weight: bold;
}

.campo label {
  display: block;
  margin-bottom: 4px;
}

.campo input,
.campo select,
.campo textarea {
  width: 100%;
  padding: 10px;
  border: 1px solid var(--color-borde);
  border-radius: 8px;
  background: #ffffff;
  color: inherit;
  font: inherit;
}

/* Los pone y los quita JavaScript al validar */
.campo .error {
  border-color: var(--color-error);
}

.opcion .error {
  outline: 2px solid var(--color-error);
}

.mensaje-error {
  display: block;
  color: var(--color-error);
  font-size: 14px;
}

.mensaje-error:empty {
  display: none;
}

.opcion {
  margin-bottom: 8px;
}

.aviso {
  grid-column: 1 / -1;
  margin: 0;
  color: var(--color-texto-suave);
}

.contador-notas {
  margin: 4px 0 0;
  color: var(--color-texto-suave);
  font-size: 14px;
  text-align: right;
}

form > .opcion {
  margin: 16px 0;
}

/* ----- PRUEBAS (pruebas.html) ----- */
.tabla-pruebas {
  width: 100%;
  border-collapse: collapse;
  background: var(--color-panel);
}

.tabla-pruebas th,
.tabla-pruebas td {
  padding: 8px;
  border-bottom: 1px solid var(--color-linea);
  text-align: left;
}

.fallo {
  color: var(--color-error);
  font-weight: bold;
}
```

**index.html**

```html
<!doctype html>
<!-- Tienda online de plantas: catálogo, carrito y pago simulado -->
<html lang="es">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Rincón Verde</title>
    <link rel="stylesheet" href="estilos.css" />
    <!-- defer: se ejecuta cuando el HTML ya está cargado -->
    <script src="validaciones.js" defer></script>
    <script src="tienda.js" defer></script>
  </head>
  <body>
    <header class="cabecera">
      <h1>Rincón Verde</h1>
      <a id="enlace-carrito" class="enlace-carrito" href="#carrito">
        <span aria-hidden="true">🛒</span> Carrito
        <span id="contador" class="contador">0</span>
      </a>
    </header>

    <main id="tienda">
      <!-- ----- CATÁLOGO ----- -->
      <section>
        <h2>Catálogo</h2>
        <div id="catalogo" class="catalogo">
          <article class="producto">
            <span class="dibujo" aria-hidden="true">🌵</span>
            <h3>Cactus</h3>
            <p>Aguanta semanas sin riego.</p>
            <p class="precio">9,90 €</p>
            <button
              type="button"
              class="boton anadir"
              data-id="cactus"
              data-nombre="Cactus"
              data-precio="9.90"
              aria-label="Añadir Cactus"
            >
              Añadir
            </button>
          </article>
          <article class="producto">
            <span class="dibujo" aria-hidden="true">🪴</span>
            <h3>Monstera</h3>
            <p>Hojas grandes para interior.</p>
            <p class="precio">24,50 €</p>
            <button
              type="button"
              class="boton anadir"
              data-id="monstera"
              data-nombre="Monstera"
              data-precio="24.50"
              aria-label="Añadir Monstera"
            >
              Añadir
            </button>
          </article>
          <article class="producto">
            <span class="dibujo" aria-hidden="true">🌿</span>
            <h3>Helecho</h3>
            <p>Ideal para zonas con sombra.</p>
            <p class="precio">14,95 €</p>
            <button
              type="button"
              class="boton anadir"
              data-id="helecho"
              data-nombre="Helecho"
              data-precio="14.95"
              aria-label="Añadir Helecho"
            >
              Añadir
            </button>
          </article>
          <article class="producto">
            <span class="dibujo" aria-hidden="true">🌹</span>
            <h3>Rosal</h3>
            <p>Florece de mayo a octubre.</p>
            <p class="precio">18,00 €</p>
            <button
              type="button"
              class="boton anadir"
              data-id="rosal"
              data-nombre="Rosal"
              data-precio="18.00"
              aria-label="Añadir Rosal"
            >
              Añadir
            </button>
          </article>
          <article class="producto">
            <span class="dibujo" aria-hidden="true">🌻</span>
            <h3>Girasol</h3>
            <p>Necesita mucho sol directo.</p>
            <p class="precio">7,25 €</p>
            <button
              type="button"
              class="boton anadir"
              data-id="girasol"
              data-nombre="Girasol"
              data-precio="7.25"
              aria-label="Añadir Girasol"
            >
              Añadir
            </button>
          </article>
          <article class="producto">
            <span class="dibujo" aria-hidden="true">🌷</span>
            <h3>Tulipán</h3>
            <p>Bulbo listo para plantar.</p>
            <p class="precio">5,60 €</p>
            <button
              type="button"
              class="boton anadir"
              data-id="tulipan"
              data-nombre="Tulipán"
              data-precio="5.60"
              aria-label="Añadir Tulipán"
            >
              Añadir
            </button>
          </article>
        </div>
      </section>

      <!-- ----- CARRITO ----- -->
      <section id="carrito" class="panel" tabindex="-1">
        <h2>Tu carrito</h2>
        <p id="carrito-vacio">El carrito está vacío.</p>
        <ul id="lista-carrito" class="lista-carrito"></ul>
        <span id="error-carrito" class="mensaje-error"></span>
        <p class="gastos">Gastos de envío <span id="gastos">0,00 €</span></p>
        <p class="total">Total <strong id="total">0,00 €</strong></p>
      </section>

      <!-- ----- FORMULARIO DE PEDIDO ----- -->
      <section class="panel">
        <h2>Datos del pedido</h2>
        <!-- novalidate: los errores los muestra tienda.js, no el navegador -->
        <form id="formulario" method="post" novalidate>
          <fieldset>
            <legend>Envío</legend>
            <div class="campo">
              <label for="nombre">Nombre</label>
              <input
                id="nombre"
                name="nombre"
                type="text"
                autocomplete="name"
                aria-describedby="error-nombre"
              />
              <span id="error-nombre" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="email">Email</label>
              <input
                id="email"
                name="email"
                type="email"
                autocomplete="email"
                aria-describedby="error-email"
              />
              <span id="error-email" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="movil">Móvil</label>
              <input
                id="movil"
                name="movil"
                type="tel"
                inputmode="numeric"
                autocomplete="tel"
                aria-describedby="error-movil"
              />
              <span id="error-movil" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="dni">DNI</label>
              <input
                id="dni"
                name="dni"
                type="text"
                placeholder="12345678Z"
                aria-describedby="error-dni"
              />
              <span id="error-dni" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="direccion">Dirección</label>
              <input
                id="direccion"
                name="direccion"
                type="text"
                autocomplete="street-address"
                aria-describedby="error-direccion"
              />
              <span id="error-direccion" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="cp">Código postal</label>
              <input
                id="cp"
                name="cp"
                type="text"
                inputmode="numeric"
                maxlength="5"
                autocomplete="postal-code"
                aria-describedby="error-cp"
              />
              <span id="error-cp" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="provincia">Provincia</label>
              <select id="provincia" name="provincia" aria-describedby="error-provincia">
                <option value="">Elige una provincia</option>
                <option value="15">A Coruña</option>
                <option value="01">Álava</option>
                <option value="02">Albacete</option>
                <option value="03">Alicante</option>
                <option value="04">Almería</option>
                <option value="33">Asturias</option>
                <option value="05">Ávila</option>
                <option value="06">Badajoz</option>
                <option value="08">Barcelona</option>
                <option value="48">Bizkaia</option>
                <option value="09">Burgos</option>
                <option value="10">Cáceres</option>
                <option value="11">Cádiz</option>
                <option value="39">Cantabria</option>
                <option value="12">Castellón</option>
                <option value="51">Ceuta</option>
                <option value="13">Ciudad Real</option>
                <option value="14">Córdoba</option>
                <option value="16">Cuenca</option>
                <option value="20">Gipuzkoa</option>
                <option value="17">Girona</option>
                <option value="18">Granada</option>
                <option value="19">Guadalajara</option>
                <option value="21">Huelva</option>
                <option value="22">Huesca</option>
                <option value="07">Illes Balears</option>
                <option value="23">Jaén</option>
                <option value="26">La Rioja</option>
                <option value="35">Las Palmas</option>
                <option value="24">León</option>
                <option value="25">Lleida</option>
                <option value="27">Lugo</option>
                <option value="28">Madrid</option>
                <option value="29">Málaga</option>
                <option value="52">Melilla</option>
                <option value="30">Murcia</option>
                <option value="31">Navarra</option>
                <option value="32">Ourense</option>
                <option value="34">Palencia</option>
                <option value="36">Pontevedra</option>
                <option value="37">Salamanca</option>
                <option value="38">Santa Cruz de Tenerife</option>
                <option value="40">Segovia</option>
                <option value="41">Sevilla</option>
                <option value="42">Soria</option>
                <option value="43">Tarragona</option>
                <option value="44">Teruel</option>
                <option value="45">Toledo</option>
                <option value="46">Valencia</option>
                <option value="47">Valladolid</option>
                <option value="49">Zamora</option>
                <option value="50">Zaragoza</option>
              </select>
              <span id="error-provincia" class="mensaje-error"></span>
            </div>
          </fieldset>

          <fieldset>
            <legend>Tipo de envío</legend>
            <div class="opcion">
              <input
                id="envio-normal"
                name="envio"
                type="radio"
                value="normal"
                data-precio="3.95"
                aria-describedby="error-envio"
              />
              <label for="envio-normal">Normal, 3-5 días (3,95 €)</label>
            </div>
            <div class="opcion">
              <input
                id="envio-urgente"
                name="envio"
                type="radio"
                value="urgente"
                data-precio="6.95"
                aria-describedby="error-envio"
              />
              <label for="envio-urgente">Urgente, 24 horas (6,95 €)</label>
            </div>
            <div class="opcion">
              <input
                id="envio-tienda"
                name="envio"
                type="radio"
                value="tienda"
                data-precio="0"
                aria-describedby="error-envio"
              />
              <label for="envio-tienda">Recogida en tienda (gratis)</label>
            </div>
            <span id="error-envio" class="mensaje-error"></span>
          </fieldset>

          <fieldset>
            <legend>Pago simulado</legend>
            <p class="aviso">No uses una tarjeta real: prueba con 4111 1111 1111 1111.</p>
            <div class="campo">
              <label for="tarjeta">Tarjeta</label>
              <input
                id="tarjeta"
                name="tarjeta"
                type="text"
                inputmode="numeric"
                autocomplete="cc-number"
                aria-describedby="error-tarjeta"
              />
              <span id="error-tarjeta" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="caducidad">Caducidad (MM/AA)</label>
              <input
                id="caducidad"
                name="caducidad"
                type="text"
                inputmode="numeric"
                autocomplete="cc-exp"
                placeholder="MM/AA"
                aria-describedby="error-caducidad"
              />
              <span id="error-caducidad" class="mensaje-error"></span>
            </div>
            <div class="campo">
              <label for="cvv">CVV</label>
              <input
                id="cvv"
                name="cvv"
                type="text"
                inputmode="numeric"
                autocomplete="cc-csc"
                aria-describedby="error-cvv"
              />
              <span id="error-cvv" class="mensaje-error"></span>
            </div>
          </fieldset>

          <div class="campo">
            <label for="notas">Notas (opcional)</label>
            <textarea id="notas" name="notas" rows="3" maxlength="200"></textarea>
            <p class="contador-notas"><span id="contador-notas">0</span> / 200 caracteres</p>
          </div>

          <div class="opcion">
            <input
              id="condiciones"
              name="condiciones"
              type="checkbox"
              value="si"
              aria-describedby="error-condiciones"
            />
            <label for="condiciones">Acepto las condiciones de compra</label>
            <span id="error-condiciones" class="mensaje-error"></span>
          </div>

          <button id="pagar" type="submit" class="boton">Pagar</button>
        </form>
      </section>
    </main>

    <!-- ----- CONFIRMACIÓN: sustituye a la tienda después de pagar ----- -->
    <main id="resumen" class="panel" tabindex="-1" hidden>
      <h2>¡Pedido confirmado!</h2>
      <p>Número de pedido: <strong id="numero-pedido"></strong></p>
      <ul id="resumen-lista"></ul>
      <button id="seguir-comprando" type="button" class="boton">Seguir comprando</button>
    </main>
  </body>
</html>
```

**pruebas.html**

```html
<!doctype html>
<!-- Tabla de casos válidos e inválidos para cada función de validaciones.js -->
<html lang="es">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Pruebas de los formatos</title>
    <link rel="stylesheet" href="estilos.css" />
    <script src="validaciones.js" defer></script>
    <script src="pruebas.js" defer></script>
  </head>
  <body>
    <main>
      <h1>Pruebas de los formatos</h1>
      <p id="resultado"></p>
      <table class="tabla-pruebas">
        <thead>
          <tr>
            <th>Función</th>
            <th>Texto</th>
            <th>Esperado</th>
            <th>Resultado</th>
          </tr>
        </thead>
        <tbody id="casos"></tbody>
      </table>
    </main>
  </body>
</html>
```

**pruebas.js**

```js
// Fecha fija para que las pruebas de caducidad no dependan del día en que se abren
const HOY = new Date(2026, 11, 17); // 17 de diciembre de 2026

// Cada caso: función, textos válidos y textos inválidos
const CASOS = [
  [esNombre, ['Ana', 'José Ángel Núñez', 'ÍÑIGO'], ['', 'Ana3', 'Ana_Ruiz', ' Ana']],
  [
    esEmail,
    ['ana@example.com', 'a.b+c@mail.example.es'],
    ['ana', 'ana@example', 'ana@.com', 'a na@example.com', 'ana@example..com'],
  ],
  [esMovil, ['612345678', '712345678'], ['912345678', '61234567', '6123456789', '61234567a']],
  [esCP, ['28001', '01001', '52006'], ['2800', '280011', '00001', '53001', '2800a']],
  [
    esDNI,
    ['12345678Z', '12345678z', '00000000T'],
    ['12345678A', '1234567Z', '12345678', 'Z12345678'],
  ],
  [
    esTarjeta,
    ['4111 1111 1111 1111', '4111111111111111'],
    ['4111 1111 1111 111', '4111 1111 1111 11112', '4111-1111-1111-1111'],
  ],
  [esCaducidad, ['12/26', '01/27'], ['13/27', '00/27', '11/26', '1/27', '1227']],
  [esCVV, ['123', '000'], ['12', '1234', '12a']],
];

const tabla = document.querySelector('#casos');
let fallos = 0;

function probar(funcion, texto, esperado) {
  const resultado = funcion(texto, HOY); // Solo esCaducidad usa el segundo parámetro
  const fila = document.createElement('tr');

  [funcion.name, `«${texto}»`, esperado, resultado].forEach((valor) => {
    const celda = document.createElement('td');
    celda.textContent = valor;
    fila.append(celda);
  });

  if (resultado !== esperado) {
    fallos++;
    fila.className = 'fallo';
  }
  tabla.append(fila);
}

CASOS.forEach(([funcion, validos, invalidos]) => {
  validos.forEach((texto) => probar(funcion, texto, true));
  invalidos.forEach((texto) => probar(funcion, texto, false));
});

document.querySelector('#resultado').textContent =
  `${tabla.children.length} casos, ${fallos} fallos`;
```

**README.md**

```markdown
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

| Archivo                       | Contenido                                             |
| ----------------------------- | ----------------------------------------------------- |
| `index.html`                  | Catálogo, carrito, formulario y confirmación          |
| `estilos.css`                 | Estilos                                               |
| `tienda.js`                   | Carrito, eventos, validación y pedido                 |
| `validaciones.js`             | Una función por cada formato (DNI, email, tarjeta...) |
| `pruebas.html` y `pruebas.js` | Tabla de casos válidos e inválidos de cada formato    |
| `diario.md`                   | Diario de desarrollo, con una entrada por paso        |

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
```

**tienda.js**

```js
// ----- ELEMENTOS DE LA PÁGINA -----
const catalogo = document.querySelector('#catalogo');
const contador = document.querySelector('#contador');
const seccionCarrito = document.querySelector('#carrito');
const listaCarrito = document.querySelector('#lista-carrito');
const carritoVacio = document.querySelector('#carrito-vacio');
const gastos = document.querySelector('#gastos');
const total = document.querySelector('#total');
const formulario = document.querySelector('#formulario');
const tarjeta = document.querySelector('#tarjeta');
const caducidad = document.querySelector('#caducidad');
const cvv = document.querySelector('#cvv');
const movil = document.querySelector('#movil');
const notas = document.querySelector('#notas');
const contadorNotas = document.querySelector('#contador-notas');
const condiciones = document.querySelector('#condiciones');
const botonPagar = document.querySelector('#pagar');
const tienda = document.querySelector('#tienda');
const enlaceCarrito = document.querySelector('#enlace-carrito');
const numeroPedido = document.querySelector('#numero-pedido');
const seguirComprando = document.querySelector('#seguir-comprando');
const resumen = document.querySelector('#resumen');
const resumenLista = document.querySelector('#resumen-lista');

// Nombre con el que se guarda el carrito en localStorage
const CLAVE_CARRITO = 'rincon-verde-carrito';

// Cada línea del carrito es un objeto: { id, nombre, precio, cantidad }
let carrito = cargarCarrito();

// ----- FUNCIONES DE AYUDA -----

// 9.9 -> "9,90 €"
function formatearPrecio(numero) {
  return numero.toFixed(2).replace('.', ',') + ' €';
}

// Crea un elemento con su texto
function crearElemento(etiqueta, texto) {
  const elemento = document.createElement(etiqueta);
  elemento.textContent = texto;
  return elemento;
}

// ----- CARRITO -----

// localStorage solo guarda texto: se convierte con JSON.
// Aquí solo va el carrito, nunca los datos del formulario ni de la tarjeta
function guardarCarrito() {
  localStorage.setItem(CLAVE_CARRITO, JSON.stringify(carrito));
}

function cargarCarrito() {
  try {
    const guardado = JSON.parse(localStorage.getItem(CLAVE_CARRITO));
    // La primera vez no hay nada guardado y se obtiene null
    return Array.isArray(guardado) ? guardado : [];
  } catch (error) {
    return []; // El texto guardado no era JSON válido
  }
}

// Suma una unidad si el producto ya está; si no, crea la línea
function anadirProducto(id, nombre, precio) {
  const linea = carrito.find((producto) => producto.id === id);

  if (linea) {
    linea.cantidad++;
  } else {
    carrito.push({ id, nombre, precio, cantidad: 1 });
  }
}

// Suma o resta unidades; si se queda en 0, la línea se elimina
function cambiarCantidad(id, cambio) {
  const linea = carrito.find((producto) => producto.id === id);
  linea.cantidad += cambio;

  if (linea.cantidad === 0) {
    eliminarProducto(id);
  }
}

function eliminarProducto(id) {
  carrito = carrito.filter((producto) => producto.id !== id);
}

function calcularSubtotal() {
  return carrito.reduce((suma, linea) => suma + linea.precio * linea.cantidad, 0);
}

// Depende del radio elegido; sin productos o sin elegir envío no se cobra nada
function calcularGastos() {
  const envio = document.querySelector('[name=envio]:checked');
  if (!envio || carrito.length === 0) {
    return 0;
  }
  return Number(envio.dataset.precio);
}

function pintarTotal() {
  gastos.textContent = formatearPrecio(calcularGastos());
  total.textContent = formatearPrecio(calcularSubtotal() + calcularGastos());
}

// Muestra en la cabecera el total de unidades
function actualizarContador() {
  contador.textContent = carrito.reduce((suma, linea) => suma + linea.cantidad, 0);
}

// Crea uno de los botones de una línea: sumar, restar o eliminar
function crearBotonLinea(accion, texto, descripcion) {
  const boton = crearElemento('button', texto);
  boton.type = 'button';
  boton.className = 'boton-linea';
  boton.dataset.accion = accion;
  boton.setAttribute('aria-label', descripcion);
  return boton;
}

// Repinta el carrito entero a partir del array
function pintarCarrito() {
  listaCarrito.textContent = '';

  carrito.forEach((linea) => {
    const elemento = document.createElement('li');
    elemento.dataset.id = linea.id;
    elemento.append(
      crearElemento('span', linea.nombre),
      crearBotonLinea('restar', '−', 'Quitar una unidad de ' + linea.nombre),
      crearElemento('span', linea.cantidad),
      crearBotonLinea('sumar', '+', 'Añadir una unidad de ' + linea.nombre),
      crearElemento('strong', formatearPrecio(linea.precio * linea.cantidad)),
      crearBotonLinea('eliminar', '✕', 'Eliminar ' + linea.nombre)
    );
    listaCarrito.append(elemento);
  });

  carritoVacio.hidden = carrito.length > 0;
  pintarTotal();
  actualizarContador();
  guardarCarrito();

  if (carrito.length > 0) {
    quitarError('carrito');
  }
}

// ----- PEDIDO -----

// Muestra los productos y los datos de envío. Los datos de la tarjeta no se enseñan
function pintarResumen() {
  const datos = new FormData(formulario); // Recoge todos los controles por su name
  const provincia = formulario.elements.provincia;
  // Con FormData saldría el value ("28"); interesa el texto ("Madrid")
  const nombreProvincia = provincia.options[provincia.selectedIndex].text;

  const textos = carrito.map(
    (linea) =>
      `${linea.cantidad} × ${linea.nombre}: ${formatearPrecio(linea.precio * linea.cantidad)}`
  );
  textos.push(
    `Envío (${datos.get('envio')}): ${formatearPrecio(calcularGastos())}`,
    `Total: ${formatearPrecio(calcularSubtotal() + calcularGastos())}`,
    `Cliente: ${datos.get('nombre')}, ${datos.get('dni')}`,
    `Contacto: ${datos.get('email')}, ${datos.get('movil')}`,
    `Dirección: ${datos.get('direccion')}, ${datos.get('cp')} ${nombreProvincia}`
  );
  if (datos.get('notas')) {
    textos.push(`Notas: ${datos.get('notas')}`);
  }

  resumenLista.textContent = '';
  textos.forEach((texto) => resumenLista.append(crearElemento('li', texto)));
}

// Cambia entre la tienda y la pantalla de confirmación
function mostrarConfirmacion(visible) {
  tienda.hidden = visible;
  enlaceCarrito.hidden = visible;
  resumen.hidden = !visible;
}

// ----- AYUDAS AL ESCRIBIR -----

// Quita todo lo que no sea un dígito
function soloDigitos(texto) {
  return texto.replace(/\D/g, '');
}

// "4111111111111111" -> "4111 1111 1111 1111"
function formatearTarjeta(texto) {
  // Pone un espacio tras cada grupo de 4 dígitos si después hay otro dígito
  return soloDigitos(texto)
    .slice(0, 16)
    .replace(/(\d{4})(?=\d)/g, '$1 ');
}

// "1227" -> "12/27". La barra sale con el tercer dígito para poder borrar sin atascarse
function formatearCaducidad(texto) {
  const digitos = soloDigitos(texto).slice(0, 4);
  if (digitos.length <= 2) {
    return digitos;
  }
  return digitos.slice(0, 2) + '/' + digitos.slice(2);
}

// Quita el prefijo de España (+34 o 0034) si se pega el número con él
function formatearMovil(texto) {
  return soloDigitos(texto.replace(/^\s*(\+|00)34/, '')).slice(0, 9);
}

function actualizarContadorNotas() {
  contadorNotas.textContent = notas.value.length;
}

function actualizarBotonPagar() {
  botonPagar.disabled = !condiciones.checked;
}

// ----- VALIDACIÓN -----

// Añade un error a la lista si el campo está vacío o si no cumple su formato.
// esValido es una función de validaciones.js; sin ella solo se mira que no esté vacío
function comprobarTexto(errores, campo, mensajeVacio, esValido, mensajeFormato) {
  // trim() evita que solo espacios cuente como relleno
  const valor = formulario.elements[campo].value.trim();

  if (valor === '') {
    errores.push({ campo, mensaje: mensajeVacio });
  } else if (esValido && !esValido(valor)) {
    errores.push({ campo, mensaje: mensajeFormato });
  }
}

// Devuelve todos los errores, en el mismo orden que los campos de la página
function validar() {
  const errores = [];

  comprobarTexto(errores, 'nombre', 'Escribe tu nombre', esNombre, 'Solo letras y espacios');
  comprobarTexto(errores, 'email', 'Escribe tu email', esEmail, 'Email no válido');
  comprobarTexto(
    errores,
    'movil',
    'Escribe tu móvil',
    esMovil,
    'Son 9 dígitos y empieza por 6 o 7'
  );
  comprobarTexto(
    errores,
    'dni',
    'Escribe tu DNI',
    esDNI,
    'DNI no válido: revisa los 8 números y la letra'
  );
  comprobarTexto(errores, 'direccion', 'Escribe tu dirección');
  comprobarTexto(errores, 'cp', 'Escribe tu código postal', esCP, 'Código postal no válido');
  comprobarTexto(errores, 'provincia', 'Elige una provincia');

  if (!document.querySelector('[name=envio]:checked')) {
    errores.push({ campo: 'envio', mensaje: 'Elige un tipo de envío' });
  }

  comprobarTexto(errores, 'tarjeta', 'Escribe el número de tarjeta', esTarjeta, 'Son 16 dígitos');
  comprobarTexto(
    errores,
    'caducidad',
    'Escribe la caducidad',
    esCaducidad,
    'Fecha no válida o vencida'
  );
  comprobarTexto(errores, 'cvv', 'Escribe el CVV', esCVV, 'Son 3 dígitos');

  if (!condiciones.checked) {
    errores.push({ campo: 'condiciones', mensaje: 'Acepta las condiciones' });
  }

  // Va el último para que el foco vaya antes a los campos del formulario
  if (carrito.length === 0) {
    errores.push({ campo: 'carrito', mensaje: 'Añade algún producto antes de pagar' });
  }

  return errores;
}

// Controles de un campo: uno, o los tres radios del envío. El carrito no tiene ninguno
function buscarControles(campo) {
  return formulario.querySelectorAll(`[name=${campo}]`);
}

function mostrarError(campo, mensaje) {
  document.querySelector('#error-' + campo).textContent = mensaje;
  buscarControles(campo).forEach((control) => {
    control.classList.add('error');
    control.setAttribute('aria-invalid', 'true');
  });
}

function quitarError(campo) {
  document.querySelector('#error-' + campo).textContent = '';
  buscarControles(campo).forEach((control) => {
    control.classList.remove('error');
    control.removeAttribute('aria-invalid');
  });
}

function enfocarCampo(campo) {
  if (campo === 'carrito') {
    seccionCarrito.focus();
  } else {
    buscarControles(campo)[0].focus();
  }
}

// ----- EVENTOS -----

// Delegación: un solo manejador en el catálogo para todos los botones
catalogo.addEventListener('click', (event) => {
  const boton = event.target.closest('.anadir');
  if (!boton) {
    return; // Se ha pulsado fuera de un botón
  }

  // Los atributos data- son texto: el precio se convierte a número
  anadirProducto(boton.dataset.id, boton.dataset.nombre, Number(boton.dataset.precio));
  pintarCarrito();
});

// El listener está en la lista, que no se borra al repintar: basta con uno
listaCarrito.addEventListener('click', (event) => {
  const boton = event.target.closest('button');
  if (!boton) {
    return;
  }

  const id = boton.closest('li').dataset.id;
  const accion = boton.dataset.accion;

  if (accion === 'sumar') {
    cambiarCantidad(id, 1);
  } else if (accion === 'restar') {
    cambiarCantidad(id, -1);
  } else {
    eliminarProducto(id);
  }
  pintarCarrito();

  // Al repintar se borra el botón pulsado: se devuelve el foco para quien usa teclado
  const botonNuevo = listaCarrito.querySelector(`[data-id="${id}"] [data-accion="${accion}"]`);
  if (botonNuevo) {
    botonNuevo.focus();
  } else {
    seccionCarrito.focus();
  }
});

// change burbujea: sirve para los tres radios del envío
formulario.addEventListener('change', (event) => {
  if (event.target.name === 'envio') {
    pintarTotal();
  }
});

// input salta al teclear, al pegar y al autocompletar
// shortcut: al corregir en medio del número el cursor salta al final, guardar su posición si molesta
tarjeta.addEventListener('input', () => {
  tarjeta.value = formatearTarjeta(tarjeta.value);
});

caducidad.addEventListener('input', () => {
  caducidad.value = formatearCaducidad(caducidad.value);
});

cvv.addEventListener('input', () => {
  cvv.value = soloDigitos(cvv.value).slice(0, 3);
});

movil.addEventListener('input', () => {
  movil.value = formatearMovil(movil.value);
});

notas.addEventListener('input', actualizarContadorNotas);
condiciones.addEventListener('change', actualizarBotonPagar);

// Al corregir un campo marcado, su mensaje cambia o desaparece
formulario.addEventListener('input', (event) => {
  const campo = event.target.name;
  if (!event.target.classList.contains('error')) {
    return;
  }

  const error = validar().find((elemento) => elemento.campo === campo);
  if (error) {
    mostrarError(campo, error.mensaje);
  } else {
    quitarError(campo);
  }
});

// submit salta tanto con el botón Pagar como con Intro
formulario.addEventListener('submit', (event) => {
  event.preventDefault(); // Evita que se recargue la página

  const errores = validar();
  if (errores.length > 0) {
    errores.forEach((error) => mostrarError(error.campo, error.mensaje));
    enfocarCampo(errores[0].campo);
    return;
  }

  // El resumen se pinta antes de vaciar el carrito y el formulario
  pintarResumen();
  numeroPedido.textContent = 'RV-' + Date.now(); // Pago simulado: la hora sirve de número

  carrito = [];
  formulario.reset(); // Borra también los datos de la tarjeta
  pintarCarrito();
  actualizarContadorNotas();
  actualizarBotonPagar();

  mostrarConfirmacion(true);
  resumen.focus();
});

seguirComprando.addEventListener('click', () => {
  mostrarConfirmacion(false);
  window.scrollTo(0, 0);
});

// ----- AL ABRIR LA PÁGINA -----
pintarCarrito();
// El navegador puede conservar lo escrito al recargar
actualizarContadorNotas();
actualizarBotonPagar();
```

**validaciones.js**

```js
// Comprobaciones de formato. Todas reciben un texto y devuelven true o false.
// En los patrones, ^ y $ obligan a que coincida el texto entero.

// Letras (con tildes, ü y ñ) en una o varias palabras separadas por espacios
function esNombre(texto) {
  return /^[a-záéíóúüñ]+( +[a-záéíóúüñ]+)*$/i.test(texto);
}

// usuario@dominio.extensión
function esEmail(texto) {
  return /^[\w.+-]+@[\w-]+(\.[\w-]+)*\.[a-z]{2,}$/i.test(texto);
}

// Móvil español: 9 dígitos y empieza por 6 o 7
function esMovil(texto) {
  return /^[67]\d{8}$/.test(texto);
}

// 5 dígitos; los dos primeros son la provincia, de 01 a 52
function esCP(texto) {
  return /^(0[1-9]|[1-4]\d|5[0-2])\d{3}$/.test(texto);
}

// 8 dígitos y una letra, que depende del resto de dividir el número entre 23
function esDNI(texto) {
  const dni = texto.toUpperCase();
  if (!/^\d{8}[A-Z]$/.test(dni)) {
    return false;
  }

  const letras = 'TRWAGMYFPDXBNJZSQVHLCKE';
  const numero = Number(dni.slice(0, 8));
  return dni.charAt(8) === letras.charAt(numero % 23);
}

// 16 dígitos sin contar los espacios
function esTarjeta(texto) {
  return /^\d{16}$/.test(texto.replace(/\s/g, ''));
}

// MM/AA con un mes real y sin vencer. "hoy" solo se pasa en las pruebas
function esCaducidad(texto, hoy = new Date()) {
  if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(texto)) {
    return false;
  }

  const mes = Number(texto.slice(0, 2));
  const anio = 2000 + Number(texto.slice(3));
  // La tarjeta vale hasta el último día del mes. Como los meses de Date
  // empiezan en 0, "mes" ya apunta al día 1 del mes siguiente
  const vencimiento = new Date(anio, mes, 1);
  return hoy < vencimiento;
}

function esCVV(texto) {
  return /^\d{3}$/.test(texto);
}
```
