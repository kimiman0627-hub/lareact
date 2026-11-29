<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 회원가입 시 이용약관 / 개인정보 수집·이용 동의 시각 기록.
     * 기존 회원·크롤링 더미 계정은 null.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_agreed_at')->nullable()->comment('이용약관 동의 시각');
            $table->timestamp('privacy_agreed_at')->nullable()->comment('개인정보 수집·이용 동의 시각');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['terms_agreed_at', 'privacy_agreed_at']);
        });
    }
};
