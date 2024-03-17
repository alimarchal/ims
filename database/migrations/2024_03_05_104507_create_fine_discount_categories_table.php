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
        Schema::create('fine_discount_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->decimal('amount')->nullable();
            $table->string('type')->nullable();
            $table->string('category')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fine_discount_categories');
    }
};
