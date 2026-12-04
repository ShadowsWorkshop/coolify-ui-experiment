<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Proxy › Config: the files of the proxy (docker-compose.yml and dynamic/*) after each change, for diff and rollback. */
    public function up(): void
    {
        Schema::create('proxy_config_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('summary');
            $table->longText('files');
            $table->json('changed')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('by')->nullable();
            // applied, or rolled_back: a later rollback went back to a version before this one.
            $table->string('result')->default('applied');
            $table->timestamps();
            $table->unique(['server_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proxy_config_versions');
    }
};
