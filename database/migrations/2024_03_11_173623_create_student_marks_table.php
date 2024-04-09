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
        Schema::create('student_marks', function (Blueprint $table) {
            $table->id();
            // added by
            $table->foreignId('student_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('fee_schedule_id')->nullable()->constrained();
            $table->unsignedInteger('teacher_id')->nullable();
            $table->string('student_class_start_time')->nullable();
            $table->string('student_class_end_time')->nullable();
            $table->decimal('theory',10,0)->nullable();
            $table->decimal('practical',10,0)->nullable();
            $table->decimal('viva',10,0)->nullable();
            $table->decimal('assignment',10,0)->nullable();
            $table->decimal('attendance',10,0)->nullable();
            $table->decimal('others',10,0)->nullable();
            $table->decimal('obtain_marks',10,0)->nullable();
            $table->string('attachment_path')->nullable();
            $table->unsignedInteger('test_taken_by_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_marks');
    }
};
