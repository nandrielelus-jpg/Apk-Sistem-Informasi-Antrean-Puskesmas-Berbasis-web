with open('admin/antrean.php', 'r', encoding='utf-8', errors='ignore') as f:
    lines = f.readlines()

for j in range(1450, len(lines)):
    print(f"{j+1}: {lines[j]}", end='')

