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
#        si se pide, quito el fondo (PNG transparente). El color del fondo lo saco de las esquinas.
#      * icono: recorto las esquinas redondeadas, como los iconos del móvil.
#    Para esto uso Pillow (PIL), la librería de imágenes que ya se instala con diffusers.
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


def color_de_fondo(imagen):
    # Aunque le pido fondo blanco, a veces la IA lo pone beige o gris.
    # Miro el color de las 4 esquinas (casi siempre son fondo) y hago la media.
    ancho, alto = imagen.size
    esquinas = [imagen.getpixel((5, 5)), imagen.getpixel((ancho - 6, 5)),
                imagen.getpixel((5, alto - 6)), imagen.getpixel((ancho - 6, alto - 6))]
    r = sum(c[0] for c in esquinas) // 4     # // = división entera
    g = sum(c[1] for c in esquinas) // 4
    b = sum(c[2] for c in esquinas) // 4
    return (r, g, b)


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
    while tamano > 16 and dibujo.textlength(marca, font=fuente) > ancho_img - 40:
        tamano -= 4
        fuente = cargar_fuente(tamano)
    ancho_texto = dibujo.textlength(marca, font=fuente)
    x = (ancho_img - ancho_texto) / 2       # centrado
    y = alto_img + (110 - tamano) / 2 - 8
    dibujo.text((x, y), marca, font=fuente, fill=color)
    return lienzo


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
if opciones["tipo"] == "logo":
    fondo = color_de_fondo(imagen)
    if opciones.get("transparente"):
        imagen = quitar_fondo(imagen, fondo)
        color_franja = (0, 0, 0, 0)                     # franja transparente
    else:
        color_franja = fondo + (255,)                   # (r, g, b) + (255,) = (r, g, b, 255): opaco
    if opciones.get("marca"):
        imagen = poner_nombre(imagen, opciones["marca"], opciones.get("color", "#222222"), color_franja)
elif opciones["tipo"] == "icono":
    imagen = esquinas_redondeadas(imagen)

imagen.save(os.path.join(carpeta, "imagenes", nombre + ".png"))

# PHP lee esta línea para saber cuántos segundos ha tardado
segundos = round(time.time() - inicio, 1)
print("OK", segundos)
