import os
from PIL import Image

folder = r"C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.user_uploaded"
imgs = {
    "1_admin_antrean": "media_1794096873571_cb429220.jpg",
    "2_dokter_icd10": "media_1793880043871_e13afa49.png",
    "3_dokter_resep": "media_1793880738680_e7eb3ff2.png",
    "4_dokter_eprescription": "media_1793882393084_dd3107f1.jpg",
    "5_apoteker_resep": "media_1793881801408_40b2d639.jpg",
    "6_apotik_nav": "media_1794144649627_16ff75d7.jpg"
}

for name, fname in imgs.items():
    p = os.path.join(folder, fname)
    if os.path.exists(p):
        im = Image.open(p)
        print(f"=== {name} ({fname}) ===")
        print(f"Size: {im.size}")

