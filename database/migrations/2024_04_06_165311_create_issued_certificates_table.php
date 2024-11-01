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
        Schema::create('issued_certificates', function (Blueprint $table) {
            $table->id()->startingValue(15000);
            // issued by
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('student_id')->nullable()->constrained();
            $table->string('registration_no')->nullable();
            $table->date('date_of_issue')->nullable();
            $table->string('cell_no')->nullable();
            $table->json('course_id')->nullable();
            $table->string('certificate_name')->nullable();
            $table->string('certificate_status')->nullable();
            $table->string('certificate_path')->nullable();


            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('gender')->nullable();
            $table->string('guardian_is')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('profile_picture')->nullable();
            $table->string('comments')->nullable();
            $table->string('status')->nullable();
            $table->enum('is_emailed',['Yes','No'])->default('No');


            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issued_certificates');
    }
};
