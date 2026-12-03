import os
from PIL import Image

folder = r"C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.user_uploaded"
files = [f for f in os.listdir(folder) if f.endswith(('.png', '.jpg', '.jpeg'))]

print(f"Total images: {len(files)}")
for f in files:
    p = os.path.join(folder, f)
    im = Image.open(p)
    # Check aspect ratio & size
    print(f"{f}: size={im.size}, mode={im.mode}")

