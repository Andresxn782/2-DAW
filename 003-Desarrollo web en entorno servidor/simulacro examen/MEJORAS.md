# Simulacro de examen · Desarrollo web en entorno servidor

Cuatro proyectos de clase mejorados. Los originales siguen sin tocar en sus carpetas.
Para hacer las mejoras me he ayudado de una IA (Claude): yo elegí qué mejorar, revisé el código y lo probé en XAMPP.

| Carpeta | Proyecto | Unidad |
|---|---|---|
| `1-ScarletRed` | Panel de administración con login, roles y CRUD (MVC) | 004 / 005 |
| `2-Streaming` | Catálogo de 500 películas con cuentas, favoritos y «Seguir viendo» | 009 |
| `3-Generador IA` | Generador de imágenes, logos e iconos con IA (PHP + Python + SQLite) | 010 |
| `4-AEMET` | Predicción del tiempo con el servicio web de AEMET | 007 |

**Cómo abrirlos:** con Apache encendido en XAMPP, ve a `http://localhost/2-DAW/003-Desarrollo web en entorno servidor/simulacro examen/` y entra en cada carpeta.

**Usuarios de ScarletRed:**
- `admin` / `admin`: ve todas las tablas y la pantalla Actividad.
- `ventas` / `ventas123`: solo ve clientes, productos, pedidos y facturas.

En el código, las mejoras están marcadas con comentarios que empiezan por "Mejora".

## 1. ScarletRed
- **Contraseñas con `password_hash` y `password_verify`** en vez de md5. El md5 ya no es seguro: hay tablas con millones de contraseñas ya calculadas.
- **Eliminar por POST** con confirmación. Antes bastaba con abrir un enlace `?eliminar=5` para borrar.
- **Buscador y paginación**, de 10 en 10 (`LIKE`, `LIMIT` y `OFFSET`).
- **Comprobar los campos obligatorios** antes de guardar. Antes salía un error de SQLite.
- **Avisos de éxito y de error** guardados en la sesión.
- **`try/catch`**: un error de la base de datos no rompe la página.
- **Tabla y pantalla de actividad** (solo la ve el admin): quién entra, sale, añade, edita o borra, y cuándo.
- **5 intentos de login fallidos = 1 minuto de espera**. Frena a quien prueba contraseñas sin parar.
- **Inputs según el tipo de columna** (number, date, email, password). La contraseña nunca se muestra.
- **Nuevo usuario `ventas`** con menos permisos, para comprobar que los roles funcionan.
- **Mejoras visuales:**
  - Tema rojo escarlata, acorde con el nombre.
  - Login partido en dos: la marca a la izquierda y el formulario a la derecha.
  - Cabecera con un círculo con la inicial del usuario.
  - Pantalla de **Inicio** con una tarjeta por tabla (número de registros) y las últimas acciones (estas solo las ve el admin).
  - Tablas con filas alternas (cebra) y botones redondeados.

- **Segunda ronda (lo que pidió el profesor: mejorarlo por dentro y por fuera):**
  - **Listas desplegables** en las claves ajenas (`PRAGMA foreign_key_list`): se elige el cliente o el producto por su nombre.
  - **Totales, IVA y stock automáticos:** al tocar una línea de pedido se recalculan el pedido, la factura (base + 21 %) y el stock. Si no hay unidades, avisa.
  - **Ficha de pedido y factura imprimible** (`@media print`). Número de factura automático (F-2026-0021).
  - **Transacciones** (`beginTransaction` / `commit` / `rollBack`): se guarda todo o nada.
  - **Validación por tipo** (email, teléfono, código postal, fechas, números no negativos) con el error **debajo de su campo**.
  - **No deja borrar** un registro del que dependen otros (por ejemplo, un cliente con pedidos).
  - **Sesión más segura:** `session_regenerate_id`, caduca a los 30 minutos y **token CSRF** en todos los formularios.
  - **Historial con antes → después** de cada cambio.
  - **Ordenar** pulsando la cabecera, **filtros** por estado y fechas, y **exportar a CSV** para Excel.
  - **Permisos por rol** desde el panel y **cambiar contraseña** en Mi perfil.
  - **Visual:** Inicio con gráfica de ventas en SVG, más vendidos y alertas de stock y facturas; menú lateral con iconos; estados de colores; avisos que se ocultan solos; versión para móvil.

## 2. Streaming
- **El parámetro `multiplicador` se valida con `(int)`.** Antes, si no llegaba, PHP daba un aviso.
- **Se envía la cabecera de JSON.**
- **Buscador por título y desplegable de géneros**, con el filtro hecho en el servidor.
- **Favoritos** y botón "Mis favoritos" (en la sesión si no has entrado; con cuenta, en SQLite).
- **El servidor dice si quedan más películas** (`hayMas`), para que el scroll infinito sepa cuándo parar.
- **La tarjeta muestra el género y el año.** La plantilla ponía `[categoria]` pero se rellenaba con la descripción.
- **Mensajes:** "Cargando...", "No hay resultados", "Has llegado al final" y "vídeo no disponible".
- **Mejoras visuales (estilo Netflix):**
  - Cabecera fija que se oscurece al bajar.
  - **Película destacada de la semana**: cambia sola cada lunes según el número de semana.
  - **Top 10 del mes** con el número grande al lado. Las reproducciones se cuentan en la tabla `vistas` de SQLite.
  - **Filas por categoría** que se cargan según bajas, con flechas para moverlas.
  - **Carruseles** que pasan solos (Animación y Aventura).
  - Al buscar o filtrar se cambia a la rejilla.
  - Hay vistas de ejemplo para que el top 10 no salga vacío. Se van sumando vistas reales cada vez que alguien abre una película.
  - **Carátulas nuevas**: las 500 se han generado con un script de Python (Pillow), hecho con ayuda de IA. Cada una muestra una escena según su título. Las antiguas están en `repositorio_original/`.

- **Segunda ronda:**
  - **Cuentas de usuario** (`password_hash`, 5 intentos) y **favoritos en SQLite** (`streaming.db`). Al entrar, los favoritos de la sesión pasan a la cuenta.
  - **Ficha de cada película** con 12 títulos del mismo género.
  - **"Seguir viendo":** guarda por dónde vas y sigue ahí al volver (UPSERT con `ON CONFLICT`).
  - **Vistas en SQLite** y solo una por visitante, película y mes, para que no se pueda inflar el top 10.

## 3. Generador de imágenes con IA
Parte del ejercicio `002-difusores.py` (tema 010), que era un script de Python para la terminal. Necesita Python 3.12 con PyTorch y diffusers, y el modelo SD-Turbo (unos 2,5 GB) en la carpeta `modelo/`.
- **Página web en PHP para el script:** formulario en 3 pasos (descripción, estilo y calidad); PHP llama a Python con `shell_exec`.
- **Funciona sin tarjeta NVIDIA:** se ejecuta en la CPU con el modelo SD-Turbo (1-4 pasos en vez de 30). En mi portátil, unos 21 s con calidad Rápida y unos 34 s con Mejor.
- **Ideas en español y 7 estilos:** el estilo añade unas palabras en inglés al texto antes de pasárselo a la IA.
- **El texto del usuario nunca va dentro del comando:** se guarda en `peticiones/` y Python lo lee de ahí (evita la inyección de comandos). Además, `escapeshellarg`.
- **Validación en el servidor:** de 3 a 300 caracteres (`mb_strlen`), y calidad y estilo solo de las listas permitidas.
- **Historial en SQLite** (`generador.db`) con galería, descarga y botón "Repetir". Columnas nuevas añadidas con `ALTER TABLE` dentro de `try/catch`.
- **Buscador y favoritas:** buscador por GET con `LIKE` y estrella por POST (`favorito.php`).
- **Pantalla de espera** con contador y tiempo estimado (media real de cada calidad con `AVG` y `GROUP BY`).
- **Control de errores:** si falla Python se ve un aviso con las últimas líneas del error (`2>&1`).
- **Borrar por POST** con confirmación (borra la fila y el PNG).
- **Mejora visual:** cabecera con resumen, formulario a dos columnas, tarjetas de estilos y calidades, contador de caracteres e imagen en grande con `<dialog>`.

- **Segunda ronda:**
  - **Formato:** cuadrada, vertical u horizontal.
  - **"Lo que no quiero que salga"** (prompt negativo), guardado en un archivo aparte como el texto principal.
  - **Semilla** con botones **Igual** (misma imagen) y **Variación** (otra con el mismo texto).
  - **Cola de espera real** en SQLite: si dos personas generan a la vez, la segunda espera su turno y ve cuántas hay delante (`cola.php`). Sustituye a `ocupado.txt`.
- **Tercera ronda: logos e iconos de app.** Se elige Imagen, Logo o Icono. Para un logo: descripción del negocio, estilo (minimalista, plano, mascota, insignia o línea fina), dos colores y nombre de la marca. Como la IA no sabe escribir, el nombre lo pinta Python con Pillow debajo del dibujo. Opción de fondo transparente y, en los iconos, esquinas redondeadas.
  - **Logos limpios:** Python deja el dibujo solo con los colores de la marca (`quantize`), quita la textura y los puntitos con filtros, borra las manchas sueltas buscando los grupos de píxeles que se tocan y centra el dibujo.
  - **Historial arreglado:** los botones ya no se salen de la tarjeta (`flex-wrap`), los logos se ven enteros y, si falta el PNG, sale un aviso (`file_exists`).

## 4. AEMET
- **Se puede elegir el municipio** con autocompletado. Usa `municipios.db` del ejercicio del datalist.
- **`municipios.php` sin inyección SQL.** El ejercicio original metía `$_GET['clave']` dentro del SQL. Además ahora busca sin tildes.
- **Caché de 30 minutos** en la carpeta `cache/`.
- **Control de errores:** si AEMET no responde, se usa la última copia guardada o el XML de ejemplo de València. Así funciona aunque no haya internet.
- **Arreglada la división entre cero** cuando solo llega un día.
- **Barras de probabilidad de lluvia, leyenda y tabla** con el cielo y el viento.
- **Segunda ronda:**
  - **Últimos municipios consultados** guardados en una cookie (validada, porque el usuario la puede cambiar).
  - **Predicción por horas** de las próximas 24 horas (otro XML de AEMET, `municipios_h`). La descarga con caché ahora es una función que sirve para los dos XML.
  - **Iconos del cielo en SVG** (`iconos.php`) según el código de AEMET.
  - **Aviso de lluvia** si la probabilidad pasa del 60 %.
  - **Limpieza automática de la caché:** se borran los XML de más de 7 días.

Las versiones anteriores a la segunda ronda están guardadas en `_descartado/` (`3-Generador IA-version1`, `4-AEMET-version1`...).
