<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('airport_travelers', function (Blueprint $table): void {
            $table->char('gate_token_hash', 64)->nullable()->unique()->after('session_id');
            $table->char('gate_claim_secret_hash', 64)->nullable()->unique()->after('gate_token_hash');
            $table->string('gate_token_status', 24)->nullable()->index()->after('gate_claim_secret_hash');
            $table->string('gate_claimed_ip', 64)->nullable()->after('gate_token_status');
            $table->timestamp('gate_token_expires_at')->nullable()->index()->after('gate_claimed_ip');
        });
    }

    public function down(): void
    {
        Schema::table('airport_travelers', function (Blueprint $table): void {
            $table->dropUnique(['gate_token_hash']);
            $table->dropUnique(['gate_claim_secret_hash']);
            $table->dropColumn([
                'gate_token_hash',
                'gate_claim_secret_hash',
                'gate_token_status',
                'gate_claimed_ip',
                'gate_token_expires_at',
            ]);
        });
    }
};
