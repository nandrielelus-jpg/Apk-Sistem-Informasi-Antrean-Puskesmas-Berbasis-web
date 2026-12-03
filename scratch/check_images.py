import os
from PIL import Image

for f in ["kegiatan_bias.jpg", "kegiatan_stunting.jpg", "kegiatan_vaksin.jpg", "kegiatan_lansia.jpg", "kegiatan_konsultasi.jpg"]:
    p = os.path.join("assets/img", f)
    if os.path.exists(p):
        with Image.open(p) as img:
            print(f"{f}: {img.size}, mode={img.mode}, size={os.path.getsize(p)} bytes")
    else:
        print(f"{f}: NOT FOUND")
