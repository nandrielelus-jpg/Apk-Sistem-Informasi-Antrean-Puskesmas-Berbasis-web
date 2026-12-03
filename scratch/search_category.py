import urllib.request
import json
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

def get_category_members(cat_name, limit=15):
    url = f"https://commons.wikimedia.org/w/api.php?action=query&list=categorymembers&cmtitle=Category:{urllib.parse.quote(cat_name)}&cmtype=file&cmlimit={limit}&prop=imageinfo&format=json"
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=15) as resp:
            data = json.loads(resp.read().decode('utf-8'))
            members = data.get('query', {}).get('categorymembers', [])
            return [m['title'] for m in members]
    except Exception as e:
        print(f"Error {cat_name}: {e}")
        return []

cats = [
    "Ambulances in Indonesia",
    "Puskesmas in Indonesia",
    "Community health centers in Indonesia",
    "Emergency medical services in Indonesia",
    "Medical equipment in Indonesia",
    "Laboratories in Indonesia"
]

for c in cats:
    print(f"=== Category: {c} ===")
    files = get_category_members(c)
    for f in files:
        print(f"  - {f}")
