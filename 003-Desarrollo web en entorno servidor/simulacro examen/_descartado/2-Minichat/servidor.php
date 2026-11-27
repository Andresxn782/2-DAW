<?php
/*
 * servidor.php del Minichat: el navegador le pide los mensajes o le envía uno nuevo,
 * y el servidor contesta siempre en JSON.
 *
 * Mejoras que he añadido:
 *  - Los mensajes nuevos se envían por POST (antes iban en la URL por GET).
 *  - Compruebo en el servidor que el nombre y el mensaje no están vacíos ni son muy largos.
 *  - Solo devuelvo los mensajes nuevos (los que tienen un id mayor que "desde").
 *  - Salas: cada mensaje pertenece a una sala (general, clase o examen).
 */

date_default_timezone_set('Europe/Madrid');           // para que la hora sea la de España
header('Content-Type: application/json; charset=utf-8');   // le digo al navegador que la respuesta es JSON

// Salas que existen; si llega otra, la rechazo
$salasPermitidas = ['general', 'clase', 'examen'];

try {                                                       // si falla la base de datos, salto al catch del final
    $db = new PDO('sqlite:chat.db');                        // me conecto a la base de datos del chat
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);   // que los errores lancen excepciones

    $accion = $_GET['accion'] ?? '';                        // 'get' para leer mensajes o 'post' para enviar uno

    // La sala puede llegar por GET (al leer) o por POST (al enviar)
    $sala = $_GET['sala'] ?? $_POST['sala'] ?? 'general';  // si no llega ninguna, 'general'
    if (!in_array($sala, $salasPermitidas)) {
        http_response_code(400);                            // 400 = la petición está mal hecha
        echo json_encode(['ok' => false, 'error' => 'Sala no válida']);
        exit();
    }

    if ($accion == 'get') {
        // Mejora: solo los mensajes con un id mayor que el último que tiene el navegador
        $desde = (int)($_GET['desde'] ?? 0);    // (int) por si llega algo raro
        $consulta = $db->prepare('SELECT id, usuario, fecha, mensaje FROM mensajes
                                  WHERE sala = :sala AND id > :desde
                                  ORDER BY id ASC');
        $consulta->execute([':sala' => $sala, ':desde' => $desde]);   // relleno los parámetros de la consulta
        echo json_encode($consulta->fetchAll(PDO::FETCH_ASSOC));        // devuelvo la lista de mensajes en JSON

    } elseif ($accion == 'post') {
        // Mejora: el mensaje llega por POST y lo valido
        $usuario = trim($_POST['usuario'] ?? '');           // trim quita los espacios del principio y del final
        $mensaje = trim($_POST['mensaje'] ?? '');

        if ($usuario == '' || $mensaje == '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El nombre y el mensaje no pueden estar vacíos']);
            exit();
        }
        if (mb_strlen($usuario) > 30 || mb_strlen($mensaje) > 500) {   // mb_strlen cuenta bien las tildes
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El nombre o el mensaje son demasiado largos']);
            exit();
        }

        $fecha = date('Y-m-d H:i:s');                       // la fecha la pongo yo en el servidor, no el navegador
        // Consulta preparada: los datos van como parámetros, así no hay inyección SQL
        $consulta = $db->prepare('INSERT INTO mensajes (usuario, fecha, mensaje, sala)
                                  VALUES (:usuario, :fecha, :mensaje, :sala)');
        $consulta->execute([
            ':usuario' => $usuario,
            ':fecha'   => $fecha,
            ':mensaje' => $mensaje,
            ':sala'    => $sala,
        ]);
        echo json_encode(['ok' => true, 'id' => $db->lastInsertId()]);   // todo bien: devuelvo el id del mensaje nuevo

    } else {
        // cualquier otra acción no existe
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Acción no válida']);
    }

} catch (PDOException $e) {
    // ha fallado la base de datos: no enseño el error técnico
    http_response_code(500);                                // 500 = error del servidor
    echo json_encode(['ok' => false, 'error' => 'Error en la base de datos']);
}
