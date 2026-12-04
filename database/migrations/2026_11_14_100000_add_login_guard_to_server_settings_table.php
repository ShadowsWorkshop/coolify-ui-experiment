<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security › Login Guard of a server: what stops SSH password guessing (none, fail2ban, external: a firewall in front
 * of the server) and the fail2ban settings (App\Actions\Server\ConfigureLoginGuard).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->string('login_guard')->nullable();
            $table->json('login_guard_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->dropColumn(['login_guard', 'login_guard_settings']);
        });
    }
};
