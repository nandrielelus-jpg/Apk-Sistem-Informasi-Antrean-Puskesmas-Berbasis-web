from PIL import Image

im1 = Image.open("assets/img/kegiatan_konsultasi.jpg")
print(f"konsultasi: {im1.size}")
im2 = Image.open("scratch/kebumen.jpg")
print(f"kebumen: {im2.size}")
