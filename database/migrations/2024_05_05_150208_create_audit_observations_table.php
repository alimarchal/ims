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
        Schema::create('audit_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained(); // created by
            $table->string('type'); //  (e.g., FINDING, RECOMMENDATION, COMMENT, etc. FINANCIAL, OPERATIONAL, COMPLIANCE)
            $table->string('title');
            $table->string('description');
            $table->enum('priority',['HIGH', 'MEDIUM', 'LOW']);
            $table->enum('status',['OPEN', 'CLOSED', 'PENDING']); // (e.g., OPEN, CLOSED, PENDING, etc.)
            $table->unsignedInteger('assigned_to'); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->timestamp('due_date'); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_observations');
    }
};
