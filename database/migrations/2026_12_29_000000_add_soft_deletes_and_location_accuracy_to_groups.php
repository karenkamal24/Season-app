<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A deleted group stays visible (as "deleted") to its members until each one removes it from their list.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('group_locations', function (Blueprint $table) {
            $table->decimal('accuracy', 8, 2)->nullable()->after('longitude')->comment('GPS accuracy in meters');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('group_locations', function (Blueprint $table) {
            $table->dropColumn('accuracy');
        });
    }
};
