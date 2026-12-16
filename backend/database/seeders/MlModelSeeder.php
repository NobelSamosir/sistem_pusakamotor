<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Model terbaik hasil Bab 4.1: XGBoost skenario B (target log harga).
 * MAE dipakai untuk range harga: L = prediksi - MAE, U = prediksi + MAE.
 */
class MlModelSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('ml_models')->update(['is_active' => false]);

        DB::table('ml_models')->updateOrInsert(
            ['model_name' => 'XGBoost skenario B', 'version' => '2.0'],
            [
                'algorithm' => 'XGBRegressor',
                'target_transform' => 'log',
                'mae' => 2467988.75,
                'rmse' => 4913013,
                'r2' => 0.8586,
                'model_file' => 'xgb_skenario_b.joblib',
                'is_active' => true,
                'notes' => 'Data pelatihan 10.611 baris (dataset_pelatihan_final_v3). Uji internal: MAE Rp2.467.989, RMSE Rp4.913.013, R2 0,8586. Uji data baru 1.042 iklan.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
