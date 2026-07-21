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
            $table->string('inspected_condition', 64)->nullable()->after('resolution');
            $table->text('admin_resolution_note')->nullable()->after('inspected_condition');
            $table->foreignId('replacement_product_id')->nullable()->after('admin_resolution_note')->constrained('products')->nullOnDelete();
            $table->foreignId('replacement_order_id')->nullable()->after('replacement_product_id')->constrained('orders')->nullOnDelete();
            $table->foreignId('replacement_shipment_id')->nullable()->after('replacement_order_id')->constrained('shipments')->nullOnDelete();
            $table->decimal('vendor_reimbursement_amount', 10, 2)->nullable()->after('replacement_shipment_id');
            $table->string('vendor_reimbursement_currency', 3)->nullable()->after('vendor_reimbursement_amount');
            $table->string('vendor_reimbursement_status', 32)->nullable()->after('vendor_reimbursement_currency');
            $table->string('vendor_reimbursement_reference')->nullable()->after('vendor_reimbursement_status');
            $table->timestamp('vendor_reimbursed_at')->nullable()->after('vendor_reimbursement_reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_returns', function (Blueprint $table): void {
            $table->dropForeign(['replacement_product_id']);
            $table->dropForeign(['replacement_order_id']);
            $table->dropForeign(['replacement_shipment_id']);
            $table->dropColumn([
                'inspected_condition', 'admin_resolution_note', 'replacement_product_id',
                'replacement_order_id', 'replacement_shipment_id', 'vendor_reimbursement_amount',
                'vendor_reimbursement_currency', 'vendor_reimbursement_status',
                'vendor_reimbursement_reference', 'vendor_reimbursed_at',
            ]);
        });
    }
};
