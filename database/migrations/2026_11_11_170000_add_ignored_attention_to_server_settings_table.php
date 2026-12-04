<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attention items of the server Overview that a user ignored: item key => {at, by}.
     */
    public function up(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->json('ignored_attention')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->dropColumn('ignored_attention');
        });
    }
};
