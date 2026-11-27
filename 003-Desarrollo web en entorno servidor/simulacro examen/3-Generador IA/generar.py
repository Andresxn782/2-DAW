# Generador de imágenes con IA (Stable Diffusion).
# Parto del ejercicio del profesor (002-difusores.py) y lo he cambiado para que:
#  - Mejora: funcione sin tarjeta NVIDIA. Mi portátil tiene una gráfica AMD integrada,
#    que no tiene CUDA, así que lo ejecuto en el procesador (CPU).
#  - Mejora: use el modelo SD-Turbo en vez de Stable Diffusion 1.5. Es de la misma familia
#    pero hace la imagen en 1-4 pasos en vez de 30. En CPU pasa de varios minutos a unos segundos.
#  - Mejora: lo pueda llamar PHP. No lleva el texto escrito en el código: lo lee de un archivo.
#
# Segunda versión:
#  - Mejora: tamaño de la imagen (cuadrada, vertical u horizontal).
#  - Mejora: semilla. Es el número del que sale el "ruido" inicial: con la misma semilla
#    y el mismo texto sale exactamente la misma imagen; con otra semilla, una variación.
#  - Mejora: "lo que no quiero que salga" (prompt negativo).
#
# Tercera versión:
#  - Mejora: logos e iconos de app. Si existe peticiones/NOMBRE_opciones.json, después de generar:
#      * logo: pinto el nombre de la marca debajo (la IA no sabe escribir letras) y,
#        si se pide, quito el fondo (PNG transparente).
#      * icono: recorto las esquinas redondeadas, como los iconos del móvil.
#    Para esto uso Pillow (PIL), la librería de imágenes que ya se instala con diffusers.
#  - Mejora: aspecto de logo de verdad. SD-Turbo es un modelo pequeño y dibuja con textura y manchas,
#    así que "limpio" el dibujo: lo suavizo, dejo solo los colores de la marca (como un logo vectorial),
#    quito los puntitos sueltos y lo centro con margen.
#
# Uso:  python generar.py NOMBRE PASOS ANCHO ALTO SEMILLA
#   NOMBRE  = nombre del archivo, sin extensión (lo inventa PHP)
#   PASOS   = 1, 2 o 4 (más pasos = más calidad pero más tiempo)
#   ANCHO, ALTO = tamaño en píxeles (múltiplos de 64, por ejemplo 512 x 512)
#   SEMILLA = número entero
# Lee el texto de peticiones/NOMBRE.txt (y, si existe, lo que no quiere de peticiones/NOMBRE_no.txt)
# y guarda la imagen en imagenes/NOMBRE.png
#
# Instalación (una sola vez):
#   pip install torch diffusers transformers accelerate safetensors

# Librerías: sys (leer los argumentos), time (medir lo que tarda), os (rutas de archivos),
# json (leer las opciones del logo), PIL/Pillow (retocar la imagen),
# torch y diffusers (el modelo de inteligencia artificial)
import sys
import time
import os
import json

from PIL import Image, ImageDraw, ImageFont, ImageChops, ImageFilter

import torch
from diffusers import AutoPipelineForText2Image

# Carpeta donde está este archivo, para que funcione aunque se ejecute desde otra carpeta
carpeta = os.path.dirname(os.path.abspath(__file__))

# ---------- Leer los datos que manda PHP ----------
if len(sys.argv) != 6:                      # sys.argv = lista con lo que se escribe después de "python"
    print("ERROR: uso python generar.py NOMBRE PASOS ANCHO ALTO SEMILLA")
    sys.exit(1)

# sys.argv es la lista de lo que PHP escribe después de "python generar.py":
# [0] = el nombre del script, [1] = nombre del archivo, [2] = pasos, [3] = ancho, [4] = alto, [5] = semilla
nombre = sys.argv[1]
pasos = int(sys.argv[2])
ancho = int(sys.argv[3])
alto = int(sys.argv[4])
semilla = int(sys.argv[5])

if pasos not in (1, 2, 4):                  # solo dejo los valores que ofrece el formulario
    pasos = 1
if (ancho, alto) not in ((512, 512), (384, 576), (576, 384)):
    ancho, alto = 512, 512

# El texto (prompt) lo leo de un archivo. Así lo que escribe el usuario nunca va dentro del comando.
with open(os.path.join(carpeta, "peticiones", nombre + ".txt"), encoding="utf-8") as f:
    prompt = f.read().strip()

# Lo que no quiere que salga (opcional)
negativo = None
archivo_negativo = os.path.join(carpeta, "peticiones", nombre + "_no.txt")
if os.path.exists(archivo_negativo):
    with open(archivo_negativo, encoding="utf-8") as f:
        negativo = f.read().strip() or None

# Mejora (logos): opciones para después de generar (opcional)
opciones = {"tipo": "imagen"}
archivo_opciones = os.path.join(carpeta, "peticiones", nombre + "_opciones.json")
if os.path.exists(archivo_opciones):
    with open(archivo_opciones, encoding="utf-8") as f:
        opciones = json.load(f)             # json.load convierte el JSON en un diccionario


# ---------- Funciones para los logos ----------

def cargar_fuente(tamano):
    # Busco una letra en negrita que exista en el ordenador (Windows primero, luego Linux)
    for ruta in ("C:/Windows/Fonts/segoeuib.ttf", "C:/Windows/Fonts/arialbd.ttf",
                 "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"):
        if os.path.exists(ruta):
            return ImageFont.truetype(ruta, tamano)
    return ImageFont.load_default()         # si no hay ninguna, la letra básica de Pillow


def quitar_fondo(imagen, fondo):
    # 1) Resto a la imagen una imagen lisa del color del fondo (ImageChops.difference):
    #    donde se parecen, queda casi negro; donde está el dibujo, queda claro.
    liso = Image.new("RGB", imagen.size, fondo)
    diferencia = ImageChops.difference(imagen.convert("RGB"), liso).convert("L")   # L = escala de grises
    # 2) Lo que se parece al fondo (menos de 30) será transparente (0) y el resto visible (255)
    mascara = diferencia.point(lambda valor: 255 if valor > 30 else 0)
    # 3) El filtro de mediana quita los puntitos sueltos que deja un fondo con textura
    mascara = mascara.filter(ImageFilter.MedianFilter(5))
    imagen = imagen.convert("RGBA")         # RGBA: la A es la transparencia
    imagen.putalpha(mascara)                # uso la máscara como transparencia
    return imagen


def poner_nombre(imagen, marca, color, fondo):
    # Hago un lienzo más alto que la imagen y escribo el nombre en la franja de abajo.
    # La franja es del mismo color que el fondo de la imagen (o transparente), para que no se note el corte.
    ancho_img, alto_img = imagen.size
    lienzo = Image.new("RGBA", (ancho_img, alto_img + 110), fondo)
    lienzo.paste(imagen, (0, 0), imagen if imagen.mode == "RGBA" else None)

    dibujo = ImageDraw.Draw(lienzo)
    # Empiezo con letra de 64 y la hago más pequeña hasta que el nombre quepa
    tamano = 64
    fuente = cargar_fuente(tamano)
    # textlength mide en píxeles lo que ocupa el texto con esa letra
    while tamano > 16 and dibujo.textlength(marca, font=fuente) > ancho_img - 40:
        tamano -= 4
        fuente = cargar_fuente(tamano)
    ancho_texto = dibujo.textlength(marca, font=fuente)
    x = (ancho_img - ancho_texto) / 2       # centrado
    y = alto_img + (110 - tamano) / 2 - 8
    dibujo.text((x, y), marca, font=fuente, fill=color)
    return lienzo


def color_hex_a_rgb(texto):
    # "#1d6fb8" -> (29, 111, 184). int(..., 16) lee un número en hexadecimal
    return (int(texto[1:3], 16), int(texto[3:5], 16), int(texto[5:7], 16))


def simplificar(imagen, colores):
    # Deja la imagen con muy pocos colores, planos, como un logo hecho con un programa de diseño.
    # 1) Filtro de mediana: quita la textura y el ruido
    imagen = imagen.convert("RGB").filter(ImageFilter.MedianFilter(7))
    # 2) Cambio cada píxel por el color más parecido de la lista "colores".
    #    Para eso Pillow necesita una "paleta" de 256 colores: pongo los míos y relleno repitiendo el primero.
    lista = []
    for color in colores:
        lista += list(color)                # (255, 255, 255) -> [255, 255, 255]
    lista += list(colores[0]) * (256 - len(colores))
    paleta = Image.new("P", (1, 1))
    paleta.putpalette(lista)
    imagen = imagen.quantize(palette=paleta, dither=0).convert("RGB")   # dither=0: sin puntitos mezclados
    # 3) Filtro de moda: cada píxel toma el color que más se repite a su alrededor (quita puntitos sueltos)
    return imagen.filter(ImageFilter.ModeFilter(7))


def quitar_manchas(imagen, fondo):
    # La IA a veces pone manchas o adornos sueltos alrededor del dibujo. Aquí me quedo solo
    # con las partes grandes: busco los "grupos" de píxeles que se tocan y quito los pequeños.
    # Para que vaya rápido lo hago sobre una copia pequeña de 128 x 128 (cada píxel = 4 x 4 del original).
    lado = 128
    liso = Image.new("RGB", imagen.size, fondo)
    diferencia = ImageChops.difference(imagen.convert("RGB"), liso).convert("L")
    pequena = diferencia.resize((lado, lado), Image.BOX)              # BOX: hace la media de cada 4 x 4
    pequena = pequena.point(lambda valor: 255 if valor > 20 else 0)   # 255 = dibujo, 0 = fondo
    pequena = pequena.filter(ImageFilter.MaxFilter(3))                # une trozos muy cercanos del mismo dibujo
    dibujo = pequena.tobytes()              # los 128 x 128 valores seguidos (0 o 255)

    grupo = [0] * (lado * lado)             # a qué grupo pertenece cada píxel (0 = ninguno)
    tamanos = [0]                           # cuántos píxeles tiene cada grupo
    for inicio in range(lado * lado):
        if dibujo[inicio] == 0 or grupo[inicio] != 0:
            continue                        # es fondo o ya tiene grupo
        numero = len(tamanos)               # grupo nuevo
        tamanos.append(0)
        grupo[inicio] = numero
        pila = [inicio]                     # recorro el grupo con una pila (como el "bote de pintura")
        while pila:
            pos = pila.pop()
            tamanos[numero] += 1
            x = pos % lado
            vecinos = [pos - lado, pos + lado]          # arriba y abajo
            if x > 0:
                vecinos.append(pos - 1)                 # izquierda
            if x < lado - 1:
                vecinos.append(pos + 1)                 # derecha
            for v in vecinos:
                if 0 <= v < lado * lado and dibujo[v] != 0 and grupo[v] == 0:
                    grupo[v] = numero
                    pila.append(v)

    if len(tamanos) <= 2:                   # no hay dibujo o solo hay un grupo: nada que quitar
        return imagen
    mayor = max(tamanos)
    # Me quedo con los grupos que tienen al menos un 25 % de los píxeles del grupo más grande
    buenos = [numero for numero in range(1, len(tamanos)) if tamanos[numero] >= mayor * 0.25]
    valores = bytes(255 if grupo[i] in buenos else 0 for i in range(lado * lado))
    mascara = Image.frombytes("L", (lado, lado), valores)
    mascara = mascara.resize(imagen.size, Image.NEAREST).filter(ImageFilter.MaxFilter(9))   # vuelvo a 512 con un poco de margen
    limpia = Image.new("RGB", imagen.size, fondo)
    limpia.paste(imagen.convert("RGB"), (0, 0), mascara)   # solo pego lo que está dentro de la máscara
    return limpia


def centrar(imagen, fondo, margen):
    # Busco el rectángulo donde está el dibujo (lo que no es fondo), lo recorto
    # y lo pongo centrado en un lienzo de 512 x 512 dejando "margen" alrededor.
    liso = Image.new("RGB", imagen.size, fondo)
    diferencia = ImageChops.difference(imagen.convert("RGB"), liso).convert("L")
    caja = diferencia.point(lambda valor: 255 if valor > 30 else 0).getbbox()   # (izq, arriba, der, abajo)
    if caja is None:                        # no hay dibujo: lo dejo como está
        return imagen
    recorte = imagen.crop(caja)
    espacio = 512 - 2 * margen
    escala = min(espacio / recorte.width, espacio / recorte.height)   # que quepa sin deformarse
    recorte = recorte.resize((max(1, int(recorte.width * escala)), max(1, int(recorte.height * escala))), Image.LANCZOS)
    lienzo = Image.new("RGB", (512, 512), fondo)
    lienzo.paste(recorte, ((512 - recorte.width) // 2, (512 - recorte.height) // 2))
    return lienzo


def hacer_icono(simbolo, color_fondo, radio=100):
    # Icono de app: cuadrado redondeado del color principal con el símbolo encima
    icono = Image.new("RGBA", (512, 512), color_fondo + (255,))
    icono.paste(simbolo, (0, 0), simbolo)   # el tercer parámetro usa la transparencia del símbolo
    return esquinas_redondeadas(icono, radio)


def esquinas_redondeadas(imagen, radio=100):
    # Máscara: un rectángulo redondeado blanco sobre negro. Lo negro queda transparente.
    mascara = Image.new("L", imagen.size, 0)
    ImageDraw.Draw(mascara).rounded_rectangle((0, 0, imagen.size[0], imagen.size[1]), radius=radio, fill=255)
    imagen = imagen.convert("RGBA")
    imagen.putalpha(mascara)
    return imagen


inicio = time.time()                        # apunto la hora para saber cuánto tarda

# ---------- Cargar el modelo ----------
# La primera vez se descarga (unos 2,5 GB) en la carpeta "modelo" del proyecto.
pipe = AutoPipelineForText2Image.from_pretrained(
    "stabilityai/sd-turbo",
    variant="fp16",                         # descargo la versión ligera del archivo...
    torch_dtype=torch.float32,              # ...pero trabajo en float32, que es lo que va bien en CPU
    cache_dir=os.path.join(carpeta, "modelo"),
)
pipe = pipe.to("cpu")                       # el profesor usaba "cuda" (solo tarjetas NVIDIA)

# ---------- Generar la imagen ----------
# El generador con semilla hace que el resultado se pueda repetir
generador = torch.Generator("cpu").manual_seed(semilla)

# SD-Turbo está hecho para usarse con guidance_scale 0 (no tiene en cuenta el prompt negativo).
# Si hay algo que no quiere que salga, subo la guía a 1.5: así sí lo tiene en cuenta,
# a cambio de tardar un poco más (calcula la imagen "con" y "sin" lo negativo).
guia = 1.5 if negativo else 0.0

# Aquí la IA genera la imagen. Le paso el texto, lo que no quiero, el tamaño, los pasos
# (más pasos = más calidad y más tiempo), la guía y el generador con la semilla.
# .images[0] = la primera (y única) imagen que devuelve
imagen = pipe(
    prompt,
    negative_prompt=negativo,
    width=ancho,
    height=alto,
    num_inference_steps=pasos,
    guidance_scale=guia,
    generator=generador,
).images[0]

# Mejora (logos): retoques después de generar
if opciones["tipo"] in ("logo", "icono"):
    blanco = (255, 255, 255)
    color1 = color_hex_a_rgb(opciones.get("color", "#1d6fb8"))
    color2 = color_hex_a_rgb(opciones.get("color2", "#f4b400"))
    oscuro = (color1[0] * 3 // 10, color1[1] * 3 // 10, color1[2] * 3 // 10)   # el principal, mucho más oscuro

if opciones["tipo"] == "logo":
    # Colores permitidos: blanco (fondo), los dos de la marca y el oscuro (contornos)
    # Logo: limpio el dibujo (solo colores de la marca, sin manchas, centrado),
    # quito el fondo si lo ha pedido y escribo el nombre debajo
    imagen = simplificar(imagen, [blanco, color1, color2, oscuro])
    imagen = quitar_manchas(imagen, blanco)
    imagen = centrar(imagen, blanco, margen=50)
    fondo = blanco
    if opciones.get("transparente"):
        imagen = quitar_fondo(imagen, fondo)
        color_franja = (0, 0, 0, 0)                     # franja transparente
    else:
        color_franja = fondo + (255,)                   # (r, g, b) + (255,) = (r, g, b, 255): opaco
    if opciones.get("marca"):
        imagen = poner_nombre(imagen, opciones["marca"], opciones.get("color", "#222222"), color_franja)
elif opciones["tipo"] == "icono":
    # El fondo del icono será el color principal, así que el símbolo lo dejo en el secundario y el oscuro
    # Icono: el símbolo lo dejo sin el color principal (porque será el fondo del icono),
    # lo limpio, lo centro con más margen, le quito el fondo blanco y lo pongo sobre el cuadrado redondeado
    simbolo = simplificar(imagen, [blanco, color2, oscuro])
    simbolo = quitar_manchas(simbolo, blanco)
    simbolo = centrar(simbolo, blanco, margen=90)
    simbolo = quitar_fondo(simbolo, blanco)
    imagen = hacer_icono(simbolo, color1)

# Guardo el PNG en la carpeta imagenes con el nombre que me ha dado PHP
imagen.save(os.path.join(carpeta, "imagenes", nombre + ".png"))

# PHP lee esta línea para saber cuántos segundos ha tardado
segundos = round(time.time() - inicio, 1)
print("OK", segundos)
