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
        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('waiter_id')->constrained('users');
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable()->index();
        });
        Schema::create('restaurant_tables', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('number')->unique();
            $t->unsignedInteger('seats');
            $t->string('zone');
            $t->foreignId('visit_id')->nullable()->constrained();
        });
        Schema::create('ingredients', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('unit');
            $t->unsignedInteger('stock');
            $t->unsignedInteger('minimum');
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('category');
            $t->unsignedInteger('price');
        });
        Schema::create('recipes', function (Blueprint $t) {
            $t->foreignId('product_id')->constrained();
            $t->foreignId('ingredient_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->primary(['product_id', 'ingredient_id']);
        });
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained();
            $t->foreignId('waiter_id')->constrained('users');
            $t->foreignId('cook_id')->nullable()->constrained('users');
            $t->string('status')->index();
            $t->unsignedInteger('version')->default(1);
            $t->string('note')->default('');
            $t->timestamps();
        });
        Schema::create('ticket_lines', function (Blueprint $t) {
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('product_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('price');
            $t->primary(['ticket_id', 'product_id']);
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ingredient_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->integer('delta');
            $t->string('reason');
            $t->timestamp('created_at');
        });
        Schema::create('salary_terms', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained();
            $t->unsignedInteger('amount');
            $t->string('frequency');
            $t->date('due_on');
        });
        Schema::create('time_off', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('author_id')->constrained('users');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('reason');
        });
        Schema::create('cash_entries', function (Blueprint $t) {
            $t->id();
            $t->string('kind');
            $t->bigInteger('amount');
            $t->string('description');
            $t->foreignId('user_id')->constrained();
            $t->foreignId('visit_id')->nullable()->unique()->constrained();
            $t->foreignId('employee_id')->nullable()->constrained('users');
            $t->date('pay_date')->nullable();
            $t->unique(['employee_id', 'pay_date']);
            $t->timestamp('created_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['cash_entries', 'time_off', 'salary_terms', 'stock_movements', 'ticket_lines', 'tickets', 'recipes', 'products', 'ingredients', 'restaurant_tables', 'visits'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
