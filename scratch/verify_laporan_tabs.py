import urllib.request

tabs = ['poli', 'morbiditas', 'log', 'farmasi']
for t in tabs:
    url = f"http://localhost/apk_puskesmas/admin/laporan.php?tab={t}"
    try:
        resp = urllib.request.urlopen(url)
        content = resp.read().decode('utf-8')
        has_error = "Fatal error" in content or "Uncaught" in content
        print(f"Tab {t:10} -> Status: {resp.status}, HasError: {has_error}, Length: {len(content)}")
    except Exception as e:
        print(f"Tab {t:10} -> Exception: {e}")
