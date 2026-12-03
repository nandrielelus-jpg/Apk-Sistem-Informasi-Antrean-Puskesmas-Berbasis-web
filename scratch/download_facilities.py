import urllib.request
import os
import ssl
from PIL import Image

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

targets = {
    "assets/img/fasilitas_ruang_tunggu.jpg": "https://upload.wikimedia.org/wikipedia/commons/5/59/Pelayanan_Kesehatan_Di_Puskesmas_Kebumen_1.jpg",
    "assets/img/fasilitas_laboratorium.jpg": "https://upload.wikimedia.org/wikipedia/commons/1/1a/Laboratorium_-_RSU_MMC.jpg",
    "assets/img/fasilitas_bersalin.jpg": "https://upload.wikimedia.org/wikipedia/commons/a/a6/A_village_birthing_post_in_Aceh_Besar_%288312138819%29.jpg",
    "assets/img/fasilitas_ambulans.jpg": "https://upload.wikimedia.org/wikipedia/commons/3/31/Jakarta_Health_Service_Ambulance.jpg"
}

for path, url in targets.items():
    print(f"Downloading {url} to {path}...")
    try:
        req = urllib.request.Request(url, headers=headers)
        with urllib.request.urlopen(req, context=ctx, timeout=30) as resp:
            content = resp.read()
            with open(path, 'wb') as f:
                f.write(content)
            print(f"-> Saved {path} ({len(content)} bytes)")
            with Image.open(path) as img:
                print(f"   Image size: {img.size}")
    except Exception as e:
        print(f"-> Failed {path}: {e}")
