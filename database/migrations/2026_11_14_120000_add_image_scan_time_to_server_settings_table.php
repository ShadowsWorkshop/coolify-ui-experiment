<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security › Scanner of a server: the time of the daily vulnerability database update and image rescan (HH:MM,
 * server time). Null: a stable per-server time between 02:00 and 04:59 (ServerManagerJob::imageRescanTime()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->string('image_scan_time')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->dropColumn('image_scan_time');
        });
    }
};
