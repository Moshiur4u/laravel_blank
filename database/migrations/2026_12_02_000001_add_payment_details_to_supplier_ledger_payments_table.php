<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Supplier payment-এর মাধ্যম ও bank check number/অতিরিক্ত note সংরক্ষণের column যোগ করে।
    public function up(): void
    {
        Schema::table('supplier_ledger_payments', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable()->after('amount');
            $table->text('notes')->nullable()->after('payment_method');
        });
    }

    // পুরোনো payment history না মুছে শুধু নতুন column দুটি সরায়।
    public function down(): void
    {
        Schema::table('supplier_ledger_payments', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'notes']);
        });
    }
};
