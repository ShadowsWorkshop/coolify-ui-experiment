<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security › Automation of a server. System updates: the time of the update check, and installing all package
 * updates by itself (right after a check, every Sunday or every day). Security responses: reboot after a kernel fix,
 * and allow security fixes that restart Docker (App\Actions\Server\ConfigureAutomaticSecurityUpdates).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->string('patch_check_time')->nullable();
            $table->boolean('is_auto_system_updates_enabled')->default(false);
            $table->string('auto_system_updates_schedule')->default('after-check');
            $table->boolean('is_auto_reboot_enabled')->default(false);
            $table->boolean('is_auto_docker_updates_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('server_settings', function (Blueprint $table) {
            $table->dropColumn(['patch_check_time', 'is_auto_system_updates_enabled', 'auto_system_updates_schedule', 'is_auto_reboot_enabled', 'is_auto_docker_updates_enabled']);
        });
    }
};
