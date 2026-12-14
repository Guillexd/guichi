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
        Schema::table('visits', function (Blueprint $table) {
            $table->timestamp('sent_to_register_at')->nullable();
        });
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->string('payment_method', 24)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cash_entries', fn (Blueprint $table) => $table->dropColumn('payment_method'));
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('sent_to_register_at'));
    }
};
