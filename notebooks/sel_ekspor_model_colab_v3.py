
import json, sys
import joblib, sklearn, xgboost
import numpy as np
import pandas as pd
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score

# 1) Hitung ulang metrik pada data uji internal (harus sama dengan Gambar 4.19 yang baru)
pred_cek = np.exp(model_terbaik.predict(X_test))
MAE_EKSPOR = float(mean_absolute_error(y_test, pred_cek))
RMSE_EKSPOR = float(np.sqrt(mean_squared_error(y_test, pred_cek)))
R2_EKSPOR = float(r2_score(y_test, pred_cek))
print("Jumlah data latih:", len(X_train), "| data uji internal:", len(X_test))
print("MAE  :", round(MAE_EKSPOR))
print("RMSE :", round(RMSE_EKSPOR))
print("R2   :", round(R2_EKSPOR, 4))

# 2) Contoh Honda Vario 2022 (Gambar 4.23)
vario = {
    "year": 2022, "mileage_numeric": 12500,
    "n_dokumen": 3, "ada_bpkb": 1, "ada_stnk": 1, "ada_faktur": 1, "ada_buku_servis": 0,
    "dokumen_tidak_diketahui": 0,
    "brand": "Honda", "model": "Vario", "transmission": "Otomatis",
    "engine_capacity": "110-125 cc", "body_type": "Scooter",
    "ownership_status": "Ke-1", "seller_type": "Diler",
    "provinsi": "Jawa Barat", "kota": "Bandung Kota",
}
pred_vario = float(np.exp(model_terbaik.predict(pd.DataFrame([vario])[num + cat])[0]))
print("Prediksi Vario:", round(pred_vario))
print("Range Vario   :", round(pred_vario - MAE_EKSPOR), "sampai", round(pred_vario + MAE_EKSPOR))

# 3) Simpan model dalam format yang dibaca sistem
preprocessor = model_terbaik[:-1]          # semua langkah sebelum XGBoost (encoder)
xgb_model = model_terbaik[-1]              # XGBRegressor
joblib.dump(preprocessor, "preprocessor.joblib")
xgb_model.save_model("xgb_booster.json")
joblib.dump(model_terbaik, "xgb_skenario_b.joblib")   # cadangan

# cek: hasil format terpisah harus sama dengan pipeline
cek_pre = joblib.load("preprocessor.joblib")
cek_xgb = xgboost.XGBRegressor(); cek_xgb.load_model("xgb_booster.json")
pred_pisah = float(np.exp(cek_xgb.predict(cek_pre.transform(pd.DataFrame([vario])[num + cat]))[0]))
print("Cek format terpisah:", round(pred_pisah), "(harus sama dengan Prediksi Vario)")

# 4) Metadata untuk sistem
meta = {
    "model_name": "XGBoost skenario B",
    "algorithm": "XGBRegressor",
    "target": "log_price",
    "version": "2.0",
    "mae": MAE_EKSPOR,
    "rmse": round(RMSE_EKSPOR),
    "r2": round(R2_EKSPOR, 4),
    "feature_order": list(num) + list(cat),
    "numeric_features": list(num),
    "categorical_features": list(cat),
    "categories": {c: sorted(X_train[c].astype(str).unique().tolist()) for c in cat},
    "check_example": {"input": vario, "expected_price": round(pred_vario)},
    "versions": {
        "python": sys.version.split()[0],
        "scikit-learn": sklearn.__version__,
        "xgboost": xgboost.__version__,
        "pandas": pd.__version__,
        "numpy": np.__version__,
        "joblib": joblib.__version__,
    },
    "model_format": "preprocessor.joblib + xgb_booster.json",
}
with open("metadata.json", "w", encoding="utf-8") as f:
    json.dump(meta, f, indent=2, ensure_ascii=False)
print("\nVersi library di Colab (catat):")
print(json.dumps(meta["versions"], indent=2))

# 5) Unduh keempat file
from google.colab import files
for nama in ["preprocessor.joblib", "xgb_booster.json", "xgb_skenario_b.joblib", "metadata.json"]:
    files.download(nama)
