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
        Schema::create('students', function (Blueprint $table) {
            $table->id()->from(13001);
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->foreignId('session_year_id')->nullable()->constrained();
            $table->foreignId('blood_group_id')->nullable()->constrained();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('gender')->nullable();
            $table->string('guardian_is')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('address')->nullable();
            $table->date('dob')->nullable();
            $table->string('district')->nullable();
            $table->string('qualification')->nullable();
            $table->string('cnic')->nullable();
            $table->string('email')->nullable();
            $table->string('mobile_no')->nullable();
            $table->integer('certification_required')->nullable();
            $table->integer('admission_type')->nullable();
            $table->integer('computer_knowledge')->nullable();
            $table->string('guardian_emergency_contact')->nullable();
            $table->foreignId('phone_network_id')->nullable()->constrained();
            $table->string('mobile_number_for_sms_alert')->nullable();
            $table->string('profile_picture')->nullable();
            $table->string('cnic_front_picture')->nullable();
            $table->string('cnic_back_picture')->nullable();
            $table->boolean('is_lock')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
