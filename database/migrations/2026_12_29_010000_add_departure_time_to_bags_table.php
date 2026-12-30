<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bags', function (Blueprint $table) {
            $table->string('departure_time', 5)->nullable()->after('departure_date')
                ->comment('Local HH:mm chosen by the user; null when unknown');
        });
    }

    public function down(): void
    {
        Schema::table('bags', function (Blueprint $table) {
            $table->dropColumn('departure_time');
        });
    }
};
