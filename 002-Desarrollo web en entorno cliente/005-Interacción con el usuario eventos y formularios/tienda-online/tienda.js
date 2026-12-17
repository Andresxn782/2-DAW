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
    (linea) => `${linea.cantidad} × ${linea.nombre}: ${formatearPrecio(linea.precio * linea.cantidad)}`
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
  return soloDigitos(texto).slice(0, 16).replace(/(\d{4})(?=\d)/g, '$1 ');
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
  comprobarTexto(errores, 'movil', 'Escribe tu móvil', esMovil, 'Son 9 dígitos y empieza por 6 o 7');
  comprobarTexto(errores, 'dni', 'Escribe tu DNI', esDNI, 'DNI no válido: revisa los 8 números y la letra');
  comprobarTexto(errores, 'direccion', 'Escribe tu dirección');
  comprobarTexto(errores, 'cp', 'Escribe tu código postal', esCP, 'Código postal no válido');
  comprobarTexto(errores, 'provincia', 'Elige una provincia');

  if (!document.querySelector('[name=envio]:checked')) {
    errores.push({ campo: 'envio', mensaje: 'Elige un tipo de envío' });
  }

  comprobarTexto(errores, 'tarjeta', 'Escribe el número de tarjeta', esTarjeta, 'Son 16 dígitos');
  comprobarTexto(errores, 'caducidad', 'Escribe la caducidad', esCaducidad, 'Fecha no válida o vencida');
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
