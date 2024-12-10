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
        Schema::create('fee_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('session_year_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('student_id')->nullable()->constrained();
            $table->foreignId('institute_class_id')->nullable()->constrained();
            $table->foreignId('institute_class_time_id')->nullable()->constrained();
            $table->foreignId('course_id')->nullable()->constrained();
            $table->foreignId('certificate_category_id')->nullable()->constrained();
            $table->date('course_start_date')->nullable();
            $table->date('course_end_date')->nullable();
            $table->time('course_start_time')->nullable();
            $table->time('course_end_time')->nullable();
            $table->enum('course_selection',['Regular','Fast Track','Crash Program'])->nullable();


            $table->timestamp('issue_date')->nullable();
            $table->timestamp('due_date')->nullable();
            $table->timestamp('class_joining_date')->nullable();

            $table->foreignId('fine_discount_category_id')->nullable()->constrained();
            $table->boolean('is_discounted')->default(0);
            $table->enum('discount_type', ['FLAT','PERCENTAGE','NO DISCOUNT'])->nullable();
            $table->decimal('discounted_number', 14, 2)->default(0);

            $table->decimal('fee_amount', 14, 2)->default(0);
            $table->decimal('fee_amount_after_due_date', 14, 2)->default(0);

            $table->unsignedInteger('generated_user_id')->nullable();
            $table->unsignedInteger('teacher_id')->nullable();
            $table->unsignedInteger('fee_collected_by_id')->nullable();

            $table->decimal('payment_amount', 14, 2)->nullable();
            $table->timestamp('payment_date')->nullable();
            $table->decimal('day_pass_overdue', 14, 0)->nullable();
            $table->string('payment_scanned_path')->nullable();
            $table->text('comments')->nullable();




            $table->enum('is_certificate_issued',['Yes','No'])->nullable()->default('No');
            $table->enum('is_course_completed',['Yes','No'])->nullable()->default('No');
            $table->enum('is_return_voucher',['Yes','No'])->default('No')->nullable();
            // 0 for no 1 for yes send mail daily cron jobs
            $table->boolean('send_mail_student',)->default('0')->nullable();
            $table->enum('status', ['Paid', 'Un-Paid', 'Canceled'])->default('Un-Paid');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fee_schedules');
    }
};
