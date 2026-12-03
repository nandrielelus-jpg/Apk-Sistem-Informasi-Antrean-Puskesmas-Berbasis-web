import urllib.request
import ssl
from PIL import Image

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

url = "https://upload.wikimedia.org/wikipedia/commons/5/59/Pelayanan_Kesehatan_Di_Puskesmas_Kebumen_1.jpg"
req = urllib.request.Request(url, headers=headers)
with urllib.request.urlopen(req, context=ctx, timeout=20) as resp:
    data = resp.read()
    with open("scratch/kebumen.jpg", "wb") as f:
        f.write(data)
with Image.open("scratch/kebumen.jpg") as img:
    print(f"kebumen size: {img.size}, len: {len(data)}")
