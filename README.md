# Sistem SIA dan DSS Showroom Pusaka Motor

Struktur folder:

```
pusaka-motor/
├── backend/      Laravel (dibuat di Tahap 2)
├── frontend/     React + Vite (dibuat di Tahap 4)
├── ml-service/   Layanan model FastAPI (Tahap 1, sudah tersedia)
│   ├── main.py
│   ├── test_vario.py
│   ├── requirements.txt
│   └── models/   preprocessor.joblib, xgb_booster.json, xgb_skenario_b.joblib, metadata.json
└── notebooks/    sel ekspor untuk Colab
```

## Tahap 1: persiapan dan layanan model

### 1. Pasang alat di laptop (Windows)

| Alat | Keterangan | Cek di PowerShell |
| --- | --- | --- |
| VS Code | Editor kode | |
| Git | Riwayat perubahan kode | `git --version` |
| Python | Versi minor sama dengan Colab (lihat `!python --version` di Colab). Saat instalasi centang "Add python.exe to PATH" | `python --version` |
| Node.js LTS | Untuk React (Tahap 4) | `node -v` |
| PHP + Composer + Laravel installer | Lewat Laravel Herd atau perintah php.new di dokumentasi Laravel | `php -v`, `composer -V`, `laravel --version` |

### 2. Buat project Supabase

1. Daftar di supabase.com, buat project baru, region **Southeast Asia (Singapore)**.
2. Simpan password database di tempat aman.
3. Klik **Connect**, pilih **Session pooler**, catat host, port 5432, dan username (`postgres.xxxx`). Dipakai di Tahap 2.
4. Matikan Data API di pengaturan project, atau nanti aktifkan RLS di semua tabel.

### 3. Ekspor model dari Colab

Model aktif: XGBoost skenario B versi 2.0, dilatih dengan `dataset_pelatihan_final_v3.csv` (10.611 data).

1. Buka `ujiml2.ipynb` di Colab dan jalankan semua sel.
2. Buat sel baru di paling bawah, salin isi `notebooks/sel_ekspor_model_colab_v3.py`, lalu jalankan.
3. Pastikan output: MAE 2467989, R2 0.8586, prediksi Vario 19905586, dan "Cek format terpisah" sama dengan prediksi Vario.
4. Empat file terunduh: `preprocessor.joblib`, `xgb_booster.json`, `xgb_skenario_b.joblib`, `metadata.json`. Pindahkan ke `ml-service/models/` (timpa file lama).
5. Perbarui tabel `ml_models` di database: `php artisan db:seed --class=MlModelSeeder`, lalu `php artisan cache:clear`.

### 4. Jalankan layanan model

```powershell
cd pusaka-motor\ml-service
python -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
pip install scikit-learn==VERSI_COLAB xgboost==VERSI_COLAB
uvicorn main:app --port 8001
```

Kalau `activate` ditolak PowerShell, jalankan sekali:
`Set-ExecutionPolicy -Scope CurrentUser RemoteSigned`

Versi scikit-learn dan xgboost ambil dari bagian `versions` di `models/metadata.json`.

### 5. Uji penerimaan

Biarkan layanan menyala, buka terminal kedua:

```powershell
cd pusaka-motor\ml-service
.venv\Scripts\activate
python test_vario.py
```

Hasil yang benar: `LULUS`, prediksi Rp19.905.586 (selisih pembulatan sampai Rp10 masih wajar), range Rp17.437.597 sampai Rp22.373.575.
Buka juga http://127.0.0.1:8001/docs untuk mencoba endpoint lewat browser.
Screenshot hasil ini bisa langsung dipakai di Bab 4.2.3.
