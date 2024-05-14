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
        // notes is commonly used for comments for note register, student remarks, and audit remarks...
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('note_register_id')->nullable()->constrained();
            $table->foreignId('audit_observation_id')->nullable()->constrained();
            $table->foreignId('student_id')->nullable()->constrained();

            // for audit
            $table->enum('type',['FINDING', 'RECOMMENDATION', 'COMMENT', 'FINANCIAL', 'OPERATIONAL', 'COMPLIANCE'])->nullable(); //  (e.g., FINDING, RECOMMENDATION, COMMENT, etc. FINANCIAL, OPERATIONAL, COMPLIANCE)
            $table->enum('priority',['HIGH', 'MEDIUM', 'LOW'])->nullable();
            $table->enum('status',['Pending', 'In Progress', 'Resolved', 'Closed', 'Open', 'Deferred', 'Disputed', 'Partially Resolved', 'Reopened', 'Not Applicable'])->nullable();
            $table->unsignedInteger('assigned_to')->nullable();; //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->timestamp('due_date')->nullable(); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            // end audit
            $table->text('remarks')->nullable();
            $table->string('attachment')->nullable();


            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
