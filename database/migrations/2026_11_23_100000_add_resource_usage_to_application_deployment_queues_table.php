<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The CPU and memory of the server while the deployment ran (App\Support\DeploymentUsage): one sample each
     * second, read by App\Jobs\SampleDeploymentUsageJob.
     */
    public function up(): void
    {
        Schema::table('application_deployment_queues', function (Blueprint $table) {
            $table->json('resource_usage')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_deployment_queues', function (Blueprint $table) {
            $table->dropColumn('resource_usage');
        });
    }
};
