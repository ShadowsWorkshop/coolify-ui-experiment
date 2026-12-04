<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The number of containers of the application on its server (replicas, Scaling page; 1: one container), and how
     * the proxy shares the requests between them (App\Support\ReplicaBalancer; null: the defaults).
     */
    public function up(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('replicas')->default(1);
            $table->json('replica_balancer')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->dropColumn(['replicas', 'replica_balancer']);
        });
    }
};
