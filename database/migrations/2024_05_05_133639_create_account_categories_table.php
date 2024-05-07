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
        Schema::create('account_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // (e.g., Salary, Rent, Utilities, Groceries)
            $table->enum('category_type',['Income','Expense']); //  (Income or Expense)
            $table->string('description')->nullable(); // (e.g., Salary, Rent, Utilities, Groceries)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_categories');
    }
};
