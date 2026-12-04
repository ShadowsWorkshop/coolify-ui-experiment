<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The "Action required" items of the application Overview that the team ignored: key => {at, by}. */
    public function up(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->json('ignored_attention')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->dropColumn('ignored_attention');
        });
    }
};
