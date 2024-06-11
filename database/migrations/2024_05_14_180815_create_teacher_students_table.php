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
        Schema::create('teacher_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users');
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('course_selection')->nullable();

            $table->foreignId('fine_discount_category_id')->nullable()->constrained();
            $table->boolean('is_discounted')->default(0);
            $table->enum('discount_type', ['FLAT','PERCENTAGE','NO DISCOUNT'])->nullable();
            $table->decimal('discounted_number', 14, 2)->default(0);

            $table->string('institute_class_time_id')->nullable();
            $table->string('class_start_time')->nullable();
            $table->string('class_end_time')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_students');
    }
};
