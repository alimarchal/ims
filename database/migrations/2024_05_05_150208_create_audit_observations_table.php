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
            $table->foreignId('student_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained(); // related to branch
            $table->string('title');
            $table->string('description');

            $table->unsignedInteger('assigned_to')->nullable(); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->timestamp('due_date'); //  (Foreign Key referencing the user or team responsible for addressing the observation)
            $table->enum('type',['FINDING', 'RECOMMENDATION', 'COMMENT', 'FINANCIAL', 'OPERATIONAL', 'COMPLIANCE']); //  (e.g., FINDING, RECOMMENDATION, COMMENT, etc. FINANCIAL, OPERATIONAL, COMPLIANCE)
            $table->enum('priority',['HIGH', 'MEDIUM', 'LOW']);
            $table->enum('status',['Pending', 'In Progress', 'Resolved', 'Closed', 'Open', 'Deferred', 'Disputed', 'Partially Resolved', 'Reopened', 'Not Applicable']); // (e.g., OPEN, CLOSED, PENDING, etc.)
            $table->string('attachment')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     * Pending - Indicates that the audit item is awaiting review or action.
     * In Progress - Work is currently being done to address the audit findings.
     * Resolved - The issues identified in the audit have been addressed and resolved.
     * Closed - The audit item is completed and no further action is necessary.
     * Open - The audit item is open and has not yet been addressed.
     * Deferred - Action on the audit item has been postponed to a later date.
     * Disputed - The findings or required actions of the audit are contested by the auditee.
     * Partially Resolved - Some, but not all, issues identified have been addressed.
     * Reopened - An item previously marked as resolved or closed has been reopened due to new findings or failures in resolution.
     * Not Applicable - The audit finding does not apply to the area or function being audited.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_observations');
    }
};
