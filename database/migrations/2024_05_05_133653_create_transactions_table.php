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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('student_id')->nullable()->constrained();
            $table->foreignId('fee_schedule_id')->nullable()->constrained();

            $table->foreignId('account_id')->nullable()->constrained();
            $table->foreignId('account_category_id')->nullable()->constrained(); //  (Foreign Key referencing Categories table)
            $table->timestamp('transaction_date')->useCurrent();
            $table->enum('transaction_type',['Income','Expense'])->default('Income');
            $table->decimal('amount',14,2)->nullable();
            $table->string('description')->nullable();
            $table->string('path_attachment')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
