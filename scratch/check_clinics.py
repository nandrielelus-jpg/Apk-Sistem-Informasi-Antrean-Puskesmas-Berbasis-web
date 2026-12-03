import urllib.request
import json
import ssl

ctx = ssl.create_default_context()
ctx.check_hostname = False
ctx.verify_mode = ssl.CERT_NONE
headers = {'User-Agent': 'SimpusMakassarBot/1.0 (https://github.com/simpus-makassar; dev@puskesmas-makassar.go.id)'}

def get_files_in_cat(cat_name):
    url = f"https://commons.wikimedia.org/w/api.php?action=query&list=categorymembers&cmtitle=Category:{urllib.parse.quote(cat_name)}&cmlimit=30&format=json"
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=15) as resp:
            data = json.loads(resp.read().decode('utf-8'))
            return [m['title'] for m in data.get('query', {}).get('categorymembers', [])]
    except Exception as e:
        print(f"Error {cat_name}: {e}")
        return []

for c in ["Clinics in Indonesia", "Medical buildings in Indonesia", "Ambulances in Indonesia"]:
    print(f"=== {c} ===")
    for f in get_files_in_cat(c):
        print(f"  {f}")
