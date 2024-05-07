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
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_name')->nullable(); // (e.g., Cash, Bank, Credit Card)
            $table->string('account_type')->nullable(); // (Income, Expense, or Asset)
            $table->string('description')->nullable();
            $table->decimal('opening_balance',14,2)->nullable();
            $table->decimal('current_balance',14,2)->nullable();
//            $table->foreignId('branch_id')->nullable()->constrained();
//            $table->foreignId('student_id')->nullable()->constrained();
//            $table->foreignId('fee_schedule_id')->nullable()->constrained();
//            $table->decimal('amount',14,2)->nullable();
//            $table->enum('type',['CREDIT','DEBIT']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
