<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // used in the per-account webhook URL
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('label')->nullable();
            $table->text('credentials'); // encrypted JSON (AES-256)
            $table->text('webhook_secret'); // encrypted
            $table->boolean('is_default')->default(false);
            $table->boolean('sandbox')->default(false);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number');
            $table->string('public_token', 32)->unique(); // buyer tracking link
            $table->string('status')->default('new');
            $table->string('source')->default('manual'); // manual | paste | checkout
            $table->string('customer_name');
            $table->string('customer_phone', 11)->index();
            $table->string('customer_address', 500);
            $table->string('delivery_zone')->default('inside_city');
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('advance_paid', 10, 2)->default(0);
            $table->decimal('cod_amount', 10, 2)->default(0);
            $table->string('payment_method')->default('cod'); // cod | bkash | nagad
            $table->string('payment_reference')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('stock_deducted')->default(false);

            $table->foreignId('courier_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('courier_provider')->nullable();
            $table->string('consignment_id')->nullable();
            $table->string('tracking_code')->nullable();
            $table->string('courier_status')->nullable();
            $table->string('booking_state')->nullable(); // queued | booked | failed
            $table->string('booking_error')->nullable();
            $table->timestamp('courier_updated_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['courier_provider', 'consignment_id']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('unit_cost', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from')->nullable();
            $table->string('to');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_logs');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('courier_accounts');
    }
};
