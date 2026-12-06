<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_response_backups', function (Blueprint $table) {
            $table->id();
            $table->string('cache_key')->unique();
            $table->string('feature', 64)->index();
            $table->string('locale', 10)->default('ar');
            $table->json('payload');
            $table->string('source', 32)->default('ai');
            $table->timestamp('last_succeeded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_response_backups');
    }
};
