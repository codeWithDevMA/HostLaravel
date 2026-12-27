<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: Separate TTL nonce replay store for offline AA evidence.
 *
 * Stores ONLY SHA-256(localNonce) as primary key (never the raw nonce).
 * Atomic single-use claim: insert and catch duplicate key error.
 * Cleanup: run `php artisan epass:prune-evidence-nonces` on an hourly schedule.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('offline_evidence_nonces')) {
            Schema::create('offline_evidence_nonces', function (Blueprint $table): void {
                $table->char('nonce_hash', 64)->primary();
                $table->timestamp('expires_at')->index();
                $table->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_evidence_nonces');
    }
};
