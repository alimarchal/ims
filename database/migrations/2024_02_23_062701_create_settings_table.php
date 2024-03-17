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
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('branch_id')->nullable(); // Assuming branch IDs are alphanumeric, 'string' is appropriate.
            $table->string('favicon')->nullable(); // URLs or path to files, 'string' is appropriate.
            $table->string('logo')->nullable(); // URLs or path to files, 'string' is appropriate.
            $table->string('certificate_logo')->nullable(); // URLs or path to files, 'string' is appropriate.
            $table->string('certificate_template_one')->nullable();
            $table->string('certificate_template_two')->nullable();
            $table->string('certificate_template_three')->nullable();
            $table->string('certificate_template_four')->nullable();
            $table->string('certificate_template_five')->nullable();
            $table->enum('status', ['active', 'inactive'])->nullable(); // Enumerated values for status.
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
