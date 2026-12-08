<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FR-7: plan attributes exist from day one but every limit is null
        // (= unlimited) on the default free_unlimited plan.
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedInteger('monthly_order_quota')->nullable();
            $table->unsignedInteger('page_limit')->nullable();
            $table->unsignedInteger('seat_limit')->nullable();
            $table->unsignedInteger('sms_credits')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('logo_path')->nullable();
            $table->decimal('inside_city_fee', 10, 2)->default(70);
            $table->decimal('outside_city_fee', 10, 2)->default(130);
            $table->string('city_name')->default('Dhaka');
            $table->text('payment_instructions')->nullable();
            $table->unsignedInteger('order_sequence')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('owner')->after('email');
            $table->string('phone')->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['role', 'phone']);
        });
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('plans');
    }
};
