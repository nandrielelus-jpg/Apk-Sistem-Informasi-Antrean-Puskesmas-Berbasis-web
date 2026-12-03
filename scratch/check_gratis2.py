import urllib.request
import ssl
from PIL import Image
import os

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

url = "https://upload.wikimedia.org/wikipedia/commons/0/07/KegiatanPengobatanGratis2.jpg"
req = urllib.request.Request(url, headers=headers)
with urllib.request.urlopen(req, context=ctx, timeout=20) as resp:
    data = resp.read()
    with open("scratch/gratis2.jpg", "wb") as f:
        f.write(data)
with Image.open("scratch/gratis2.jpg") as img:
    print(f"gratis2 size: {img.size}, len: {len(data)}")
