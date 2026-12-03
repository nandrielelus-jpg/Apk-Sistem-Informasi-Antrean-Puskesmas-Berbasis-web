import urllib.request
import json
import os
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE

headers = {'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) PuskesmasApp/1.0'}

def search_commons(query, limit=5):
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
                    'size': imginfo.get('size')
                })
            return results
    except Exception as e:
        print(f"Error searching {query}: {e}")
        return []

queries = [
    "imunisasi sekolah indonesia",
    "posyandu balita",
    "posyandu lansia tensi",
    "dokter puskesmas indonesia",
    "vaksin puskesmas cold chain"
]

for q in queries:
    print(f"=== Results for: {q} ===")
    res = search_commons(q, 5)
    for r in res:
        print(f"- {r['title']} : {r['url']} ({r['width']}x{r['height']})")
