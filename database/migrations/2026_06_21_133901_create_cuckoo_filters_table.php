<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the cuckoo_filters table for the CuckooDriver.
 * Only needed if UPE_DRIVER=cuckoo is set in .env.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuckoo_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->unsignedInteger('num_buckets');
            $table->mediumText('data');          // base64(binary bucket array)
            $table->unsignedInteger('element_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuckoo_filters');
    }
};
