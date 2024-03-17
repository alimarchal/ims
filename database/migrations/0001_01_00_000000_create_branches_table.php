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
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('branch_custom_code')->nullable();
            $table->string('name')->nullable();
            $table->string('acronym')->nullable();
            $table->string('sub_company_name')->nullable(); // Subsidiary name, 'string' is appropriate.
            $table->string('short_name', 10)->nullable(); // Short codes or abbreviations, length defined.
            $table->string('telephone', 20)->nullable(); // Phone numbers can vary, 'string' with length is safe.
            $table->string('cell_phone', 20)->nullable(); // Mobile numbers, 'string' with length.
            $table->string('city')->nullable(); // City names, 'string' is appropriate.
            $table->text('address')->nullable(); // Addresses can be lengthy, 'text' is more suitable than 'string'.
            $table->string('country')->nullable(); // City names, 'string' is appropriate.
            $table->enum('status', ['active', 'inactive'])->nullable(); // Enumerated values for status.
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
