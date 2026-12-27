<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('airport_travelers') && !Schema::hasColumn('airport_travelers', 'session_id')) {
            Schema::table('airport_travelers', function (Blueprint $table): void {
                $table->string('session_id', 128)->nullable()->index()->after('user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('airport_travelers') && Schema::hasColumn('airport_travelers', 'session_id')) {
            Schema::table('airport_travelers', function (Blueprint $table): void {
                $table->dropColumn('session_id');
            });
        }
    }
};
