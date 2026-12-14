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
        Schema::create('sale_receipts', function (Blueprint $table) {
            $table->foreignId('visit_id')->primary()->constrained();
            $table->json('snapshot');
        });
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->timestamp('last_paid_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->dropColumn('last_paid_at');
        });
        Schema::dropIfExists('sale_receipts');
    }
};
