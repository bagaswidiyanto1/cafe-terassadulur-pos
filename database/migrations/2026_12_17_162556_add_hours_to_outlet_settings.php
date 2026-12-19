<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('outlet_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('open_hour')->default(13)->after('va_prefix');
            $table->unsignedTinyInteger('close_hour')->default(4)->after('open_hour');
            // opsional: jam per hari dalam JSON
            $table->json('hours_per_day')->nullable()->after('close_hour');
        });
    }

    public function down(): void
    {
        Schema::table('outlet_settings', function (Blueprint $table) {
            $table->dropColumn(['open_hour', 'close_hour', 'hours_per_day']);
        });
    }
};
