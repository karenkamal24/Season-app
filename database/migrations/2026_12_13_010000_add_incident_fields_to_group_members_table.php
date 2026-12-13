<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('group_members', function (Blueprint $table) {
            $table->timestamp('out_of_range_since')->nullable()->after('last_notification_sent_at');
            $table->timestamp('alert_acknowledged_at')->nullable()->after('out_of_range_since');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('group_members', function (Blueprint $table) {
            $table->dropColumn(['out_of_range_since', 'alert_acknowledged_at']);
        });
    }
};
