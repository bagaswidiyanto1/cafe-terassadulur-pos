<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_devices', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('token_hash', 64)->unique();
            $t->unsignedBigInteger('created_by');
            $t->unsignedTinyInteger('pin_blocks')->default(0);
            $t->date('pin_blocks_date')->nullable();
            $t->timestamp('pin_locked_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
    }
};
