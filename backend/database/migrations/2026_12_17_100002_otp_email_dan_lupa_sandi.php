<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keamanan akun: kode OTP lewat email untuk login, lupa kata sandi, dan verifikasi email.
 * Kode tidak disimpan apa adanya, hanya nilai hash-nya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('login_otp')->default(false)->after('is_active');       // wajib kode OTP saat login
            $table->timestamp('otp_email_verified_at')->nullable()->after('login_otp'); // email sudah terbukti bisa menerima kode
        });

        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('purpose', 10);            // login | reset | email
            $table->string('email', 150);             // alamat tujuan kode
            $table->string('code_hash', 64);
            $table->string('challenge_hash', 64)->nullable()->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_codes');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['login_otp', 'otp_email_verified_at']);
        });
    }
};
