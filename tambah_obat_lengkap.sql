-- =====================================================
-- UPDATE: Tambah Data Obat Lengkap untuk Rekomendasi
-- Jalankan di phpMyAdmin atau MySQL CLI
-- =====================================================

USE puskesmas_db;

-- Tambah obat-obat yang belum ada di database
-- (INSERT IGNORE = abaikan jika nama sudah ada)

INSERT IGNORE INTO `obat` (nama_obat, kategori, satuan, stok, harga) VALUES
-- Sudah ada: Paracetamol 500mg, Amoxicillin 500mg, Vitamin C 500mg, Amlodipine 5mg,
--            Metformin 500mg, Ibuprofen 400mg, Antasida Doen, OBH Combi Sirup,
--            Cetirizine 10mg, Betahistine 6mg

-- Rehidrasi & Elektrolit
('Oralit Sachet',           'Lainnya',          'Sachet', 500,   800),
('Zinc 20mg',               'Vitamin',           'Tablet', 300,  1500),

-- Antagonis H2 / PPI
('Ranitidin 150mg',         'Lainnya',           'Tablet', 200,  2000),
('Omeprazol 20mg',          'Lainnya',           'Kapsul', 150,  3500),

-- Antibiotik Tambahan
('Amoxicillin 250mg Sirup', 'Antibiotik',        'Botol',   50, 18000),
('Kotrimoksazol 480mg',     'Antibiotik',        'Tablet', 100,  1800),
('Doksisiklin 100mg',       'Antibiotik',        'Kapsul',  80,  2500),

-- Analgesik / NSAID
('Asam Mefenamat 500mg',    'Analgesik',         'Tablet', 200,  2200),
('Natrium Diklofenak 50mg', 'Analgesik',         'Tablet', 150,  2800),
('Tramadol 50mg',           'Analgesik',         'Kapsul',  60,  5000),

-- Antihistamin
('Loratadin 10mg',          'Lainnya',           'Tablet', 200,  1800),
('Deksametason 0.5mg',      'Lainnya',           'Tablet', 150,  1500),
('CTM / Klorfeniramin 4mg', 'Lainnya',           'Tablet', 300,  1200),

-- Antihipertensi Lanjutan
('Captopril 25mg',          'Antihipertensi',    'Tablet', 200,  2000),
('Nifedipin 10mg',          'Antihipertensi',    'Tablet', 150,  2500),
('Valsartan 80mg',          'Antihipertensi',    'Tablet',  80,  8000),
('Bisoprolol 5mg',          'Antihipertensi',    'Tablet', 100,  5500),

-- Antidiabetes Lanjutan
('Glibenklamid 5mg',        'Antidiabetes',      'Tablet', 200,  1500),
('Glimepirid 2mg',          'Antidiabetes',      'Tablet', 100,  4500),

-- Antivertigo
('Dimenhidrinat 50mg',      'Lainnya',           'Tablet', 150,  2000),

-- Ekspektoran / Batuk
('Bromhexin 8mg',           'Lainnya',           'Tablet', 200,  1800),
('Dextromethorphan 15mg',   'Lainnya',           'Tablet', 200,  1500),
('Gliseril Guaiakolat 100mg','Lainnya',           'Tablet', 250,  1200),

-- Antiemetik
('Metoklopramid 10mg',      'Lainnya',           'Tablet', 150,  1800),
('Domperidon 10mg',         'Lainnya',           'Tablet', 120,  2500),
('Ondansetron 4mg',         'Lainnya',           'Tablet',  60,  8500),

-- Antispasmodik
('Hiosin-N-Butilbromida 10mg','Lainnya',         'Tablet', 150,  3000),
('Mebeverin 135mg',         'Lainnya',           'Tablet',  80,  5000),

-- Antijamur
('Ketokonazol 200mg',       'Lainnya',           'Tablet', 100,  5000),
('Griseofulvin 125mg',      'Lainnya',           'Tablet',  80,  3500),
('Mikonazol Krim 2%',       'Lainnya',           'Tube',    50, 12000),

-- Vitamin & Suplemen
('Vitamin B Kompleks',       'Vitamin',           'Tablet', 400,  1500),
('Vitamin B12 500mcg',       'Vitamin',           'Tablet', 200,  3000),
('Asam Folat 0.4mg',         'Vitamin',           'Tablet', 300,  1200),
('Vitamin D3 1000IU',        'Vitamin',           'Tablet', 200,  4500),
('Kalsium Karbonat 500mg',   'Vitamin',           'Tablet', 200,  2500),
('Zat Besi (SF) 300mg',      'Vitamin',           'Tablet', 250,  1800),

-- Mata
('Kloramfenikol Tetes Mata 0.5%','Lainnya',      'Botol',   60,  8000),
('Tetrahydrozoline Tetes Mata',  'Lainnya',       'Botol',   50,  9000),

-- Topikal / Kulit
('Hidrokortison Krim 1%',   'Lainnya',           'Tube',    80, 10000),
('Salep 2-4',               'Lainnya',           'Tube',    60,  6000),
('Betametason Krim 0.1%',   'Lainnya',           'Tube',    60, 12000),

-- Laksatif
('Bisakodil 5mg',            'Lainnya',           'Tablet', 150,  1500),
('Laktulosa Sirup 60ml',     'Lainnya',           'Botol',   40, 25000),

-- Antidiare
('Loperamid 2mg',            'Lainnya',           'Kapsul', 150,  2000),
('Attapulgit 630mg',         'Lainnya',           'Tablet', 200,  1200);

