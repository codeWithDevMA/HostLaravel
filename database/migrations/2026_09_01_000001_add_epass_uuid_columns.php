<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('epass_users') && ! Schema::hasColumn('epass_users', 'uuid')) {
            Schema::table('epass_users', function (Blueprint $table): void {
                $table->uuid('uuid')->nullable()->unique();
            });
        }

        if (Schema::hasTable('epass_users') && Schema::hasColumn('epass_users', 'id') && Schema::hasColumn('epass_users', 'uuid')) {
            DB::table('epass_users')
                ->whereNull('uuid')
                ->orWhere('uuid', '')
                ->orderBy('id')
                ->select(['id'])
                ->get()
                ->each(function ($user): void {
                    DB::table('epass_users')
                        ->where('id', $user->id)
                        ->update(['uuid' => (string) Str::uuid()]);
                });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'epass_uuid')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->uuid('epass_uuid')->nullable()->unique();
            });
        }

        if (
            Schema::hasTable('users')
            && Schema::hasTable('epass_users')
            && Schema::hasColumn('users', 'epass_id')
            && Schema::hasColumn('users', 'epass_uuid')
            && Schema::hasColumn('epass_users', 'id')
            && Schema::hasColumn('epass_users', 'uuid')
        ) {
            DB::table('users')
                ->whereNotNull('epass_id')
                ->where(function ($query): void {
                    $query->whereNull('epass_uuid')->orWhere('epass_uuid', '');
                })
                ->orderBy('id')
                ->select(['id', 'epass_id'])
                ->get()
                ->each(function ($user): void {
                    $uuid = DB::table('epass_users')
                        ->where('id', $user->epass_id)
                        ->value('uuid');

                    if (is_string($uuid) && $uuid !== '') {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['epass_uuid' => $uuid]);
                    }
                });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'epass_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('epass_id');
            });
        }
    }

    public function down(): void
    {
        // Intentionally preserved. Existing links should not be downgraded.
    }
};
