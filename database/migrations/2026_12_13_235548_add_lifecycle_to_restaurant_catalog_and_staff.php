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
        Schema::table('restaurant_catalog_and_staff', function (Blueprint $table) {
            foreach (['products', 'ingredients', 'users'] as $table) {
                Schema::table($table, function (Blueprint $table) {
                    $table->string('status', 12)->default('active');
                });
            }
            Schema::table('users', function (Blueprint $table) {
                $table->date('archived_on')->nullable();
                $table->unsignedInteger('access_version')->default(1);
            });
            Schema::table('ticket_lines', function (Blueprint $table) {
                $table->string('product_name')->nullable();
                $table->string('product_category')->nullable();
            });
            DB::table('ticket_lines')->update([
                'product_name' => DB::raw('(SELECT name FROM products WHERE products.id = ticket_lines.product_id)'),
                'product_category' => DB::raw('(SELECT category FROM products WHERE products.id = ticket_lines.product_id)'),
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_catalog_and_staff', function (Blueprint $table) {
            Schema::table('ticket_lines', fn (Blueprint $table) => $table->dropColumn(['product_name', 'product_category']));
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['status', 'archived_on', 'access_version']));
            foreach (['products', 'ingredients'] as $table) {
                Schema::table($table, fn (Blueprint $table) => $table->dropColumn('status'));
            }
        });
    }
};
