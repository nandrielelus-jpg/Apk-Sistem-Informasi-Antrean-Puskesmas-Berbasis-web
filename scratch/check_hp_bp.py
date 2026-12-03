import urllib.request
import ssl
from PIL import Image

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

url = "https://upload.wikimedia.org/wikipedia/commons/8/83/Health_professional_checking_a_patient%27s_blood_pressure.jpg"
req = urllib.request.Request(url, headers=headers)
with urllib.request.urlopen(req, context=ctx, timeout=20) as resp:
    data = resp.read()
    with open("scratch/hp_bp.jpg", "wb") as f:
        f.write(data)
with Image.open("scratch/hp_bp.jpg") as img:
    print(f"hp_bp size: {img.size}, len: {len(data)}")
