<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('epass_users') && ! Schema::hasColumn('epass_users', 'linked_accounts_count')) {
            Schema::table('epass_users', function (Blueprint $table): void {
                $table->unsignedInteger('linked_accounts_count')->default(1)->after('epass_registered_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('epass_users') && Schema::hasColumn('epass_users', 'linked_accounts_count')) {
            Schema::table('epass_users', function (Blueprint $table): void {
                $table->dropColumn('linked_accounts_count');
            });
        }
    }
};
