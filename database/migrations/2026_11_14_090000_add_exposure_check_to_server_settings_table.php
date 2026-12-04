<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The last exposure check of a server (open ports, SSH login, firewall): App\Actions\Server\CheckExposure. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->json('exposure_check_result')->nullable();
            $table->text('exposure_check_error')->nullable();
            $table->timestamp('exposure_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->dropColumn(['exposure_check_result', 'exposure_check_error', 'exposure_checked_at']);
        });
    }
};
