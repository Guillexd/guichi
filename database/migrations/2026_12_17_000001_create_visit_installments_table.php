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
        Schema::create('visit_installments', function (Blueprint $table) {
            $table->foreignId('entry_id')->primary()->constrained('cash_entries');
            $table->foreignId('visit_id')->constrained();
            $table->uuid('operation')->unique();
            $table->foreignId('table_id')->constrained('restaurant_tables');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visit_installments');
    }
};
