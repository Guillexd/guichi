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
        Schema::create('cash_entry_edits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_entry_id')->constrained();
            $table->foreignId('editor_id')->constrained('users');
            $table->json('previous');
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_entry_edits');
    }
};
