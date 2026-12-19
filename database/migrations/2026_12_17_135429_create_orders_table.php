<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained()->restrictOnDelete();

            $table->string('number', 12);                          // contoh: A-001
            $table->date('business_date');
            $table->enum('type', ['dine-in', 'takeaway'])->default('dine-in');
            $table->string('customer_name', 80)->nullable();        // nama / meja (who)

            $table->unsignedInteger('subtotal')->default(0);
            $table->unsignedInteger('tax')->default(0);
            $table->unsignedInteger('total')->default(0);

            $table->enum('payment_status', ['unpaid', 'paid', 'void', 'uncollectible'])->default('unpaid');
            $table->enum('bar_status', ['new', 'proc', 'done'])->default('new');
            $table->enum('payment_method', ['tunai', 'qris', 'va'])->nullable();

            $table->unsignedInteger('cash_received')->nullable();
            $table->unsignedInteger('change_amount')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();

            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 200)->nullable();

            $table->timestamp('done_at')->nullable();               // selesai di bar

            $table->timestamps();
            $table->unique(['outlet_id', 'business_date', 'number']);
            $table->index(['outlet_id', 'payment_status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
