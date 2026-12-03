import urllib.request
import json
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

for title in ["File:KegiatanPengobatanGratis.jpg", "File:Health professional checking a patient's blood pressure.jpg", "File:Imunisasi Polio pada Anak SD.jpg", "File:Timbang Balita di Posyandu Porendeang.jpg", "File:Dokter Puskesmas.jpg"]:
    url = f"https://commons.wikimedia.org/w/api.php?action=query&titles={urllib.parse.quote(title)}&prop=imageinfo&iiprop=extmetadata|comment&format=json"
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=10) as resp:
            data = json.loads(resp.read().decode('utf-8'))
            pages = data.get('query', {}).get('pages', {})
            for k, v in pages.items():
                meta = v.get('imageinfo', [{}])[0].get('extmetadata', {})
                desc = meta.get('ImageDescription', {}).get('value', 'No desc')
                print(f"=== {title} ===")
                print(desc[:300])
    except Exception as e:
        print(f"Error {title}: {e}")
