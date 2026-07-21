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
        Schema::table('order_returns', function (Blueprint $table): void {
            $table->string('site_key', 32)->nullable()->after('order_id');
            $table->string('customer_email')->nullable()->after('customer_note');
            $table->string('customer_phone', 40)->nullable()->after('customer_email');
            $table->string('preferred_contact', 32)->nullable()->after('customer_phone');
            $table->timestamp('policy_agreed_at')->nullable()->after('preferred_contact');
            $table->string('policy_version', 32)->nullable()->after('policy_agreed_at');
            $table->timestamp('customer_cancelled_at')->nullable()->after('cancelled_at');

            $table->index(['site_key', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_returns', function (Blueprint $table): void {
            $table->dropIndex(['site_key', 'status']);
            $table->dropColumn([
                'site_key', 'customer_email', 'customer_phone', 'preferred_contact',
                'policy_agreed_at', 'policy_version', 'customer_cancelled_at',
            ]);
        });
    }
};
