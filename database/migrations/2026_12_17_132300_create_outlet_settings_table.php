<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('outlet_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('outlet_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('tax_percent')->default(0);
            $table->boolean('qris_enabled')->default(true);
            $table->boolean('va_enabled')->default(true);
            $table->string('va_prefix', 10)->default('8077');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_settings');
    }
};
