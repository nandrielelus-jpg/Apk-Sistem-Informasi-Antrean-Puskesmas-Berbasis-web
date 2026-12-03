import os
from PIL import Image

folder = r"C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.user_uploaded"

# Let's inspect the top-left and middle header of each image
# by saving a small summary or checking pixel patterns
# Even better, let's write a script that crops the headers and saves to scratch/preview_headers.png
im_antrean = Image.open(os.path.join(folder, "media_1794096873571_cb429220.jpg"))
im_icd10 = Image.open(os.path.join(folder, "media_1793880043871_e13afa49.png"))
im_resep_dok = Image.open(os.path.join(folder, "media_1793882393084_dd3107f1.jpg"))
im_apoteker = Image.open(os.path.join(folder, "media_1793881801408_40b2d639.jpg"))
im_apotik_nav = Image.open(os.path.join(folder, "media_1794144649627_16ff75d7.jpg"))

print("1. Antrean Admin:", im_antrean.size)
print("2. Dokter ICD10:", im_icd10.size)
print("3. Dokter Resep:", im_resep_dok.size)
print("4. Apoteker:", im_apoteker.size)
print("5. Apotik Nav:", im_apotik_nav.size)

