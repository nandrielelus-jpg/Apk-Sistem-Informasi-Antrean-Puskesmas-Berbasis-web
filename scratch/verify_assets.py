import shutil
import os

print("Files in assets/img:")
for f in os.listdir("assets/img"):
    p = os.path.join("assets/img", f)
    print(f"- {f}: {os.path.getsize(p)} bytes")
