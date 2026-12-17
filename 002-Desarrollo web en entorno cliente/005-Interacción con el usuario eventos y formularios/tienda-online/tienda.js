// ----- ELEMENTOS DE LA PÁGINA -----
const catalogo = document.querySelector('#catalogo');
const contador = document.querySelector('#contador');

// Cada línea del carrito es un objeto: { id, nombre, precio, cantidad }
const carrito = [];

// ----- CARRITO -----

// Suma una unidad si el producto ya está; si no, crea la línea
function anadirProducto(id, nombre, precio) {
  const linea = carrito.find((producto) => producto.id === id);

  if (linea) {
    linea.cantidad++;
  } else {
    carrito.push({ id, nombre, precio, cantidad: 1 });
  }
}

// Muestra en la cabecera el total de unidades
function actualizarContador() {
  contador.textContent = carrito.reduce((suma, linea) => suma + linea.cantidad, 0);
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
  actualizarContador();
});
