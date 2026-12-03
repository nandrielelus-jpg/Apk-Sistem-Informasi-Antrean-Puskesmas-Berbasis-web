import urllib.request
import json
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

def search_commons(query, limit=6):
    url = f"https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch={urllib.parse.quote(query)}&gsrnamespace=6&gsrlimit={limit}&prop=imageinfo&iiprop=url|size|mime|extmetadata&format=json"
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=15) as resp:
            data = json.loads(resp.read().decode('utf-8'))
            pages = data.get('query', {}).get('pages', {})
            results = []
            for k, v in pages.items():
                title = v.get('title')
                imginfo = v.get('imageinfo', [{}])[0]
                results.append({
                    'title': title,
                    'url': imginfo.get('url'),
                    'width': imginfo.get('width'),
                    'height': imginfo.get('height'),
                    'mime': imginfo.get('mime'),
                    'desc': imginfo.get('extmetadata', {}).get('ImageDescription', {}).get('value', '')[:120]
                })
            return results
    except Exception as e:
        print(f"Error {query}: {e}")
        return []

queries = [
    "ambulans puskesmas",
    "ambulans indonesia",
    "ruang tunggu puskesmas",
    "loket puskesmas",
    "laboratorium puskesmas",
    "laboratorium kesehatan indonesia",
    "ruang tindakan puskesmas",
    "ruang rawat inap puskesmas",
    "ruang bersalin puskesmas"
]

for q in queries:
    print(f"=== {q} ===")
    res = search_commons(q, 5)
    for r in res:
        if r.get('mime', '').startswith('image/'):
            print(f"- {r['title']} ({r['width']}x{r['height']}): {r['desc']}")
            print(f"  URL: {r['url']}")
