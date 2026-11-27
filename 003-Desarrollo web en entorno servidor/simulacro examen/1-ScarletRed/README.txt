ScarletRed MVC - versión mejorada

- modelo.php       -> VelnoraModelo: conexión a SQLite con PDO, CRUD, login, roles, buscador, paginación y actividad.
- controlador.php  -> VelnoraControlador: sesión, acciones, permisos y avisos.
- vista.php        -> VelnoraVista: todo el HTML (login, panel, tabla, formulario y actividad).
- index.php        -> une las tres partes.
- login.php        -> recibe el formulario de inicio de sesión (token, 5 intentos y bloqueo de 1 minuto).
- matarsesion.php  -> cierra la sesión (botón Salir).
- css/estilo.css   -> todo el diseño: colores, menú, tablas, formularios, factura imprimible y móvil.
- empresa.db       -> la base de datos SQLite (clientes, pedidos, facturas, productos, usuarios, roles...).

Cómo funciona una petición:
  el navegador pide index.php?tabla=pedidos
  -> index.php crea el modelo, el controlador y la vista
  -> el controlador lee la URL, comprueba permisos y pide los datos al modelo
  -> el modelo hace las consultas SQL a empresa.db
  -> la vista pinta el HTML con esos datos

Cada archivo tiene comentarios que explican qué hace cada parte.

Usuarios:
- admin  / admin      (todas las tablas + pantalla Actividad)
- ventas / ventas123  (clientes, productos, pedidos y facturas)

La lista de mejoras está en ../MEJORAS.md
