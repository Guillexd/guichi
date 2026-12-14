<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('register_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('opening_cash');
            $table->bigInteger('counted_cash')->nullable();
            $table->bigInteger('expected_cash')->nullable();
        });
        Schema::create('register_state', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->foreignId('shift_id')->nullable()->constrained('register_shifts');
        });
        DB::table('register_state')->insert(['id' => 1]);
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->constrained('register_shifts');
        });
        Schema::create('payment_parts', function (Blueprint $table) {
            $table->foreignId('entry_id')->constrained('cash_entries');
            $table->string('method', 24);
            $table->bigInteger('amount');
            $table->primary(['entry_id', 'method']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_parts');
        Schema::table('cash_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('shift_id'));
        Schema::dropIfExists('register_state');
        Schema::dropIfExists('register_shifts');
    }
};
