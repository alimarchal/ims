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
            $table->id(); // transaction_id

            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('student_id')->nullable()->constrained();
            $table->unsignedInteger('teacher_id')->nullable();
            $table->foreignId('fee_schedule_id')->nullable()->constrained();

            $table->date('transaction_date')->useCurrent();
            $table->string('description', 255)->nullable();
            $table->string('instrument_number', 50)->nullable()->default(null);
            $table->decimal('amount', 10, 2)->nullable()->default(null);
            $table->enum('transaction_type', ['debit', 'credit']);
            $table->decimal('balance', 10, 2)->default(0);


//            $table->foreignId('account_id')->nullable()->constrained();
            $table->foreignId('account_category_id')->nullable()->constrained(); //  (Foreign Key referencing Categories table)

            $table->string('path_attachment')->nullable(); // for any attachment it will use for both income and expanse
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
