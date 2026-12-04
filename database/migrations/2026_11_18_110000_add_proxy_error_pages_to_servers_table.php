<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Custom pages of the proxy other than the 503 page (proxy_error_page): file name => HTML, as JSON.
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->text('proxy_error_pages')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn('proxy_error_pages');
        });
    }
};
