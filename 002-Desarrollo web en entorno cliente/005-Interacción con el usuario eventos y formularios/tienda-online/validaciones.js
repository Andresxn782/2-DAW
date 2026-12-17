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
