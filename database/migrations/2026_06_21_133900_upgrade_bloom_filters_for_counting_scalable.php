<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrades the bloom_filters table from the original standard bit-string schema
 * to the Counting + Scalable Bloom Filter schema required by
 * CountingScalableBloomDriver.
 *
 * Safe to run on an existing table (checks for column existence before adding).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bloom_filters')) {
            Schema::create('bloom_filters', function (Blueprint $table) {
                $table->id();
                $table->string('key');
                $table->unsignedTinyInteger('slice_index')->default(0);
                $table->mediumText('counter_string')->nullable();
                $table->unsignedInteger('element_count')->default(0);
                $table->unsignedInteger('expected_elements');
                $table->double('false_positive_rate');
                $table->timestamps();
                $table->unique(['key', 'slice_index']);
            });
            return;
        }

        // Add new columns to existing table safely.
        Schema::table('bloom_filters', function (Blueprint $table) {
            if (!Schema::hasColumn('bloom_filters', 'slice_index')) {
                $table->unsignedTinyInteger('slice_index')->default(0)->after('key');
            }
            if (!Schema::hasColumn('bloom_filters', 'counter_string')) {
                $table->mediumText('counter_string')->nullable()->after('key');
            }
            if (!Schema::hasColumn('bloom_filters', 'element_count')) {
                $table->unsignedInteger('element_count')->default(0)->after('counter_string');
            }
        });

        // Replace unique(key) with unique(key, slice_index).
        try {
            Schema::table('bloom_filters', function (Blueprint $table) {
                $table->dropUnique(['key']);
            });
        } catch (\Throwable) {}

        try {
            Schema::table('bloom_filters', function (Blueprint $table) {
                $table->unique(['key', 'slice_index']);
            });
        } catch (\Throwable) {}
    }

    public function down(): void
    {
        if (!Schema::hasTable('bloom_filters')) {
            return;
        }
        Schema::table('bloom_filters', function (Blueprint $table) {
            try { $table->dropUnique(['key', 'slice_index']); } catch (\Throwable) {}
            try { $table->unique('key'); }                     catch (\Throwable) {}
            foreach (['slice_index', 'element_count', 'counter_string'] as $col) {
                if (Schema::hasColumn('bloom_filters', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
