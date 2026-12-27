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
        Schema::create('bloom_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique(); // Unique identifier for the filter (e.g. "table_name:column_name")
            $table->unsignedInteger('expected_elements');
            $table->double('false_positive_rate');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bloom_filters');
    }
};
