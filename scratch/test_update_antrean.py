import re

with open('admin/antrean.php', 'r', encoding='utf-8', errors='ignore') as f:
    content = f.read()

# Let's inspect CSS insertion point
print("Length of content:", len(content))

