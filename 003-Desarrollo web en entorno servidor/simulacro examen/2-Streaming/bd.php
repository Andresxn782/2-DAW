<?php
/*
 * Mejora (segunda versión): base de datos SQLite del catálogo (streaming.db).
 * El catálogo sigue en repositorio/titulos.json (solo se lee), pero lo que cambia
 * lo guardo aquí:
 *  - usuarios:  cuentas para entrar (contraseña con password_hash).
 *  - favoritos: "Mi lista" de cada usuario. Ya no se pierde al cerrar el navegador.
 *  - progreso:  en qué segundo se quedó cada usuario en cada película ("Seguir viendo").
 *  - vistas:    reproducciones de cada película cada mes (para el top 10).
 *               Antes estaban en vistas.json, que se podía estropear si dos personas escribían a la vez.
 */

// Abro (o creo, si no existe) el archivo streaming.db. Errores como excepciones,
// filas como arrays con el nombre de la columna y claves ajenas activadas
$bd = new PDO('sqlite:' . __DIR__ . '/streaming.db');
$bd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$bd->exec('PRAGMA foreign_keys = ON');

// Creo las tablas si no existen (la primera vez que se abre la web)
$bd->exec('CREATE TABLE IF NOT EXISTS usuarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario TEXT NOT NULL UNIQUE,
    nombre TEXT NOT NULL,
    contrasena TEXT NOT NULL,
    creado TEXT NOT NULL
)');
// PRIMARY KEY de dos columnas: un usuario no puede tener la misma película dos veces
$bd->exec('CREATE TABLE IF NOT EXISTS favoritos (
    usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    pelicula_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    PRIMARY KEY (usuario_id, pelicula_id)
)');
// progreso: en qué segundo va cada usuario en cada película y cuánto dura el vídeo
$bd->exec('CREATE TABLE IF NOT EXISTS progreso (
    usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    pelicula_id INTEGER NOT NULL,
    segundos REAL NOT NULL,
    duracion REAL NOT NULL,
    fecha TEXT NOT NULL,
    PRIMARY KEY (usuario_id, pelicula_id)
)');
// vistas: cuántas veces se ha visto cada película cada mes (mes = "2026-11")
$bd->exec('CREATE TABLE IF NOT EXISTS vistas (
    mes TEXT NOT NULL,
    pelicula_id INTEGER NOT NULL,
    total INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (mes, pelicula_id)
)');

// La primera vez paso los datos de vistas.json a la tabla vistas, para no perder el top 10 de ejemplo.
// Uso una transacción: así las cientos de filas se guardan de golpe (y mucho más rápido).
if ((int)$bd->query('SELECT COUNT(*) FROM vistas')->fetchColumn() === 0 && file_exists(__DIR__ . '/vistas.json')) {
    $antiguas = json_decode(file_get_contents(__DIR__ . '/vistas.json'), true);
    if (is_array($antiguas)) {
        $bd->beginTransaction();
        $st = $bd->prepare('INSERT INTO vistas (mes, pelicula_id, total) VALUES (:mes, :id, :total)');
        foreach ($antiguas as $mes => $peliculas) {
            foreach ($peliculas as $id => $total) {
                $st->execute([':mes' => $mes, ':id' => (int)$id, ':total' => (int)$total]);
            }
        }
        $bd->commit();
    }
}
