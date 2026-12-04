<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Server › Connection, "Failure history": each failed connection check or validation of a server. */
    public function up(): void
    {
        Schema::create('server_connection_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            // route_check, connection, automatic or validation.
            $table->string('source');
            $table->string('step')->nullable();
            $table->string('kind');
            $table->text('message')->nullable();
            $table->text('output')->nullable();
            $table->json('checks')->nullable();
            // The same failure again soon after: one row that counts.
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->index(['server_id', 'last_seen_at']);
        });

        // The last validation output that a server has kept is its first entry.
        DB::table('servers')->whereNotNull('validation_logs')->orderBy('id')->each(function ($server) {
            DB::table('server_connection_failures')->insert([
                'server_id' => $server->id, 'source' => 'validation', 'kind' => 'validation', 'output' => $server->validation_logs,
                'last_seen_at' => $server->updated_at ?? now(), 'created_at' => $server->updated_at ?? now(), 'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_connection_failures');
    }
};
