with open('admin/antrean.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for i, l in enumerate(lines):
    if 'antrean-table-card' in l and '<div' in l:
        print(f"HTML starts at line {i+1}")
        for j in range(max(0, i-20), min(len(lines), i+80)):
            print(f"{j+1}: {lines[j]}", end='')
        break

