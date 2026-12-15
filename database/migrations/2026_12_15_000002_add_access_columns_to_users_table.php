<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('password');
            $table->dateTime('invited_at')->nullable()->after('is_active');
            $table->dateTime('activated_at')->nullable()->after('invited_at');
            $table->dateTime('last_login_at')->nullable()->after('activated_at');

            $table->index(['is_active', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'name']);
            $table->dropColumn(['is_active', 'invited_at', 'activated_at', 'last_login_at']);
        });
    }
};
