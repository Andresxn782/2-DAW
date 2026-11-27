# Generador de imágenes con IA (Stable Diffusion).
# Parto del ejercicio del profesor (002-difusores.py) y lo he cambiado para que:
#  - Mejora: funcione sin tarjeta NVIDIA. Mi portátil tiene una gráfica AMD integrada,
#    que no tiene CUDA, así que lo ejecuto en el procesador (CPU).
#  - Mejora: use el modelo SD-Turbo en vez de Stable Diffusion 1.5. Es de la misma familia
#    pero hace la imagen en 1-4 pasos en vez de 30. En CPU pasa de varios minutos a unos segundos.
#  - Mejora: lo pueda llamar PHP. No lleva el texto escrito en el código: lo lee de un archivo.
#
# Uso:  python generar.py NOMBRE PASOS
#   NOMBRE = nombre del archivo, sin extensión (lo inventa PHP, por ejemplo 20261126_171500_1234)
#   PASOS  = 1, 2 o 4 (más pasos = más calidad pero más tiempo)
# Lee el texto de peticiones/NOMBRE.txt y guarda la imagen en imagenes/NOMBRE.png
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
if len(sys.argv) != 3:                      # sys.argv = lista con lo que se escribe después de "python"
    print("ERROR: uso python generar.py NOMBRE PASOS")
    sys.exit(1)                             # termino con error

nombre = sys.argv[1]
pasos = int(sys.argv[2])
if pasos not in (1, 2, 4):                  # solo dejo los valores que ofrece el formulario
    pasos = 1

# El texto (prompt) lo leo de un archivo. Así lo que escribe el usuario nunca va dentro del comando.
archivo_texto = os.path.join(carpeta, "peticiones", nombre + ".txt")
with open(archivo_texto, encoding="utf-8") as f:
    prompt = f.read().strip()

inicio = time.time()                        # apunto la hora para saber cuánto tarda

# ---------- Cargar el modelo ----------
# La primera vez se descarga (unos 2,5 GB) en la carpeta "modelo" del proyecto.
# Uso cache_dir para que el modelo esté siempre en el mismo sitio, lo ejecute yo o lo ejecute PHP.
pipe = AutoPipelineForText2Image.from_pretrained(
    "stabilityai/sd-turbo",
    variant="fp16",                         # descargo la versión ligera del archivo...
    torch_dtype=torch.float32,              # ...pero trabajo en float32, que es lo que va bien en CPU
    cache_dir=os.path.join(carpeta, "modelo"),
)
pipe = pipe.to("cpu")                       # el profesor usaba "cuda" (solo tarjetas NVIDIA)

# ---------- Generar la imagen ----------
imagen = pipe(
    prompt,
    width=512,
    height=512,
    num_inference_steps=pasos,
    guidance_scale=0.0,                     # SD-Turbo está hecho para usarse con 0.0
).images[0]

imagen.save(os.path.join(carpeta, "imagenes", nombre + ".png"))

# PHP lee esta línea para saber cuántos segundos ha tardado
segundos = round(time.time() - inicio, 1)
print("OK", segundos)
