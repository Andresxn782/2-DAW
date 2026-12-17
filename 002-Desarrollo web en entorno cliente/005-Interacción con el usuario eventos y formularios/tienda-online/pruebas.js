// Fecha fija para que las pruebas de caducidad no dependan del día en que se abren
const HOY = new Date(2026, 11, 17); // 17 de diciembre de 2026

// Cada caso: función, textos válidos y textos inválidos
const CASOS = [
  [esNombre, ['Ana', 'José Ángel Núñez', 'ÍÑIGO'], ['', 'Ana3', 'Ana_Ruiz', ' Ana']],
  [esEmail, ['ana@example.com', 'a.b+c@mail.example.es'], ['ana', 'ana@example', 'ana@.com', 'a na@example.com', 'ana@example..com']],
  [esMovil, ['612345678', '712345678'], ['912345678', '61234567', '6123456789', '61234567a']],
  [esCP, ['28001', '01001', '52006'], ['2800', '280011', '00001', '53001', '2800a']],
  [esDNI, ['12345678Z', '12345678z', '00000000T'], ['12345678A', '1234567Z', '12345678', 'Z12345678']],
  [esTarjeta, ['4111 1111 1111 1111', '4111111111111111'], ['4111 1111 1111 111', '4111 1111 1111 11112', '4111-1111-1111-1111']],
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
