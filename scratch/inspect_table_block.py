with open('admin/antrean.php', 'r', encoding='utf-8', errors='ignore') as f:
    text = f.read()

# Let's inspect lines 997 to 1175
lines = text.splitlines()
print(f"Total lines: {len(lines)}")

# Find where table card starts
for i, l in enumerate(lines):
    if '<!-- ===== TABLE CARD ===== -->' in l:
        print(f"Table card starts at line {i+1}")
        for j in range(i, min(len(lines), i + 40)):
            print(f"{j+1}: {lines[j]}")
        break

