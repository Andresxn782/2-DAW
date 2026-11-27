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

imagen.save(os.path.join(carpeta, "imagenes", nombre + ".png"))

# PHP lee esta línea para saber cuántos segundos ha tardado
segundos = round(time.time() - inicio, 1)
print("OK", segundos)
