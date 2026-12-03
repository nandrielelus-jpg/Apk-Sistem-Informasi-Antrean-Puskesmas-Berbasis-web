import urllib.request
import urllib.parse
import json

queries = [
    ('bias', 'asian child vaccination doctor school'),
    ('stunting', 'asian mother baby pediatric nutrition'),
    ('vaksin', 'vaccine vials medicine cold chain storage'),
    ('lansia', 'asian elderly doctor blood pressure senior'),
    ('dokter', 'asian doctor patient hospital consultation')
]

for tag, q in queries:
    url = f"https://unsplash.com/napi/search/photos?query={urllib.parse.quote(q)}&per_page=4"
    req = urllib.request.Request(url, headers={'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'})
    try:
        with urllib.request.urlopen(req, timeout=8) as resp:
            data = json.loads(resp.read().decode())
            results = data.get('results', [])
            print(f"=== TAG: {tag} ({q}) ===")
            for r in results:
                raw_url = r['urls']['regular']
                desc = r.get('alt_description') or r.get('description') or ''
                print(f"ID: {r['id']} | Desc: {desc[:60]} | URL: {raw_url}")
    except Exception as e:
        print(f"Error for {tag}: {e}")
