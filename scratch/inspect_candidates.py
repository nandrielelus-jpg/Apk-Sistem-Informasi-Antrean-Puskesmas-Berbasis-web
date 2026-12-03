import urllib.request
import json
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

titles = [
    "File:Jakarta Health Service Ambulance.jpg",
    "File:Indonesian ambulance.jpg",
    "File:Indonesische ambulance 01.jpg",
    "File:Mobil Ambulan.jpg",
    "File:Pelayanan Kesehatan Di Puskesmas Kebumen 1.jpg",
    "File:Patient at a local health center (4495700053).jpg",
    "File:Patients receive improved services from Health Centers with support from USAID (4320658449).jpg",
    "File:A village birthing post in Aceh Besar (8312138819).jpg",
    "File:Ugd puskesmas blega - panoramio.jpg",
    "File:Laboratorium - RSU MMC.jpg",
    "File:Pelayanan kesehatan pada masyarakat.jpg"
]

for t in titles:
    url = f"https://commons.wikimedia.org/w/api.php?action=query&titles={urllib.parse.quote(t)}&prop=imageinfo&iiprop=url|size|extmetadata&format=json"
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=10) as resp:
            data = json.loads(resp.read().decode('utf-8'))
            pages = data.get('query', {}).get('pages', {})
            for k, v in pages.items():
                info = v.get('imageinfo', [{}])[0]
                desc = info.get('extmetadata', {}).get('ImageDescription', {}).get('value', 'No desc')[:100]
                print(f"{t}: {info.get('width')}x{info.get('height')}, URL={info.get('url')}")
                print(f"  Desc: {desc}")
    except Exception as e:
        print(f"Error {t}: {e}")
