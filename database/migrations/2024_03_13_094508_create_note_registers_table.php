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
        Schema::create('note_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained(); // created by
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->enum('priority',['HIGH', 'MEDIUM', 'LOW']);
            $table->enum('status',['OPEN', 'PENDING', 'CLOSED']); // (e.g., OPEN, CLOSED, PENDING, etc.)
            $table->unsignedInteger('user_id_assigned_to'); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->date('due_date'); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->string('attachment_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('note-registers');
    }
};
