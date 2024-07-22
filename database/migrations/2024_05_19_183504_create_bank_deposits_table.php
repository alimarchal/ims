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
        Schema::create('bank_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained(); // deposit by
            $table->foreignId('branch_id')->nullable()->constrained(); // related to branch
            $table->date('deposit_date')->nullable();
            $table->decimal('amount', 10, 2)->nullable()->default(null);
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('instrument_number', 50)->nullable()->default(null);
            $table->enum('deposit_type', ['Cash', 'Cheque', 'Online Transfer'])->default('Cash');
            $table->string('path_attachment')->nullable(); // for any attachment it will use for both income and expanse
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_deposits');
    }
};
