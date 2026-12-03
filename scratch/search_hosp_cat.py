import urllib.request
import json
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

def get_members(cat_name, limit=20):
    url = f"https://commons.wikimedia.org/w/api.php?action=query&list=categorymembers&cmtitle=Category:{urllib.parse.quote(cat_name)}&cmlimit={limit}&format=json"
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=15) as resp:
            data = json.loads(resp.read().decode('utf-8'))
            members = data.get('query', {}).get('categorymembers', [])
            return [m['title'] for m in members]
    except Exception as e:
        print(f"Error {cat_name}: {e}")
        return []

for c in ["Hospitals in Indonesia", "Healthcare in Indonesia", "Interior of hospitals in Indonesia"]:
    print(f"=== {c} ===")
    for m in get_members(c, 25):
        print(f"  - {m}")
