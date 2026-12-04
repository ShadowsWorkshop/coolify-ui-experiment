<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The Docker networks that the application container joins besides its destination network (names). */
    public function up(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->json('docker_networks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->dropColumn('docker_networks');
        });
    }
};
