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
        Schema::create('salary_adjustments', function (Blueprint $table) {
            $table->foreignId('entry_id')->primary()->constrained('cash_entries');
            $table->unsignedInteger('gross_amount');
            $table->unsignedInteger('discount_amount');
            $table->unsignedInteger('scheduled_minutes');
            $table->date('period_start');
            $table->date('period_end');
            $table->json('leaves');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('salary_adjustments');
    }
};
