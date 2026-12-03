import urllib.request
import os
import ssl
import time

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE

# Wikimedia policy strictly requires a contact email / URL in User-Agent
headers = {
    'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'
}

targets = {
    "assets/img/kegiatan_bias.jpg": "https://upload.wikimedia.org/wikipedia/commons/4/49/Imunisasi_Polio_pada_Anak_SD.jpg",
    "assets/img/kegiatan_stunting.jpg": "https://upload.wikimedia.org/wikipedia/commons/7/7d/Timbang_Balita_di_Posyandu_Porendeang.jpg",
    "assets/img/kegiatan_vaksin.jpg": "https://upload.wikimedia.org/wikipedia/commons/7/74/120107-F-ZF730-0059.jpg",
    "assets/img/kegiatan_lansia.jpg": "https://upload.wikimedia.org/wikipedia/commons/c/c4/KegiatanPengobatanGratis.jpg",
    "assets/img/kegiatan_konsultasi.jpg": "https://upload.wikimedia.org/wikipedia/commons/a/a6/Dokter_Puskesmas.jpg"
}

os.makedirs("assets/img", exist_ok=True)

for path, url in targets.items():
    print(f"Downloading {url} to {path}...")
    try:
        req = urllib.request.Request(url, headers=headers)
        with urllib.request.urlopen(req, context=ctx, timeout=30) as resp:
            content = resp.read()
            with open(path, 'wb') as f:
                f.write(content)
            print(f"-> Saved {path} ({len(content)} bytes)")
    except Exception as e:
        print(f"-> Failed {path}: {e}")
    time.sleep(1)
