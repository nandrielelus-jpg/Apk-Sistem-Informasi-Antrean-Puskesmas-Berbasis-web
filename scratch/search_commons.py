import urllib.request
import urllib.parse
import json

queries = ['posyandu', 'puskesmas', 'imunisasi', 'pengobatan', 'vaksin']

for q in queries:
    url = f"https://commons.wikimedia.org/w/api.php?action=query&format=json&generator=search&gsrnamespace=6&gsrsearch={urllib.parse.quote(q)}&gsrlimit=10&prop=imageinfo&iiprop=url|size|mime"
    req = urllib.request.Request(url, headers={'User-Agent': 'PuskesmasMakassarApp/1.0 (contact@puskesmas.test)'})
    try:
        with urllib.request.urlopen(req, timeout=10) as resp:
            data = json.loads(resp.read().decode())
            pages = data.get('query', {}).get('pages', {})
            print(f"=== Query: {q} ===")
            for pid, pdata in pages.items():
                title = pdata.get('title', '')
                ii = pdata.get('imageinfo', [{}])[0]
                mime = ii.get('mime', '')
                if 'image' in mime and ('jpg' in mime or 'png' in mime or 'jpeg' in mime):
                    url_img = ii.get('url', '')
                    print(f"Title: {title} | URL: {url_img}")
    except Exception as e:
        print(f"Error for {q}: {e}")
