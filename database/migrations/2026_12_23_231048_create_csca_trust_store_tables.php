<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3A: Per-country CSCA policy, stored CSCA certificates, and audit log.
 *
 * Unknown countries (no policy row) default to policy = 'tolerate' -> 'unmatched'.
 * Full ICAO PKD CRL download/parsing is out of scope for Phase 3A (known gap);
 * local admin-managed `revoked` flags on csca_certificates are enforced immediately.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('csca_country_policy')) {
            Schema::create('csca_country_policy', function (Blueprint $table): void {
                $table->string('country_code', 3)->primary();
                $table->string('csca_status', 16)->default('unavailable'); // available | unavailable
                $table->string('policy', 16)->default('tolerate'); // enforce | tolerate
                $table->timestamp('updated_at')->nullable();
            });
        }

        if (!Schema::hasTable('csca_certificates')) {
            Schema::create('csca_certificates', function (Blueprint $table): void {
                $table->id();
                $table->string('country_code', 3)->index();
                $table->text('subject_dn');
                $table->string('subject_key_identifier', 128)->nullable()->index();
                $table->char('fingerprint_sha256', 64)->unique();
                $table->longText('certificate_pem');
                $table->string('source', 255);
                $table->boolean('is_link_cert')->default(false);
                $table->timestamp('valid_from')->nullable();
                $table->timestamp('valid_to')->nullable();
                $table->boolean('revoked')->default(false);
                $table->timestamp('revoked_at')->nullable();
                $table->boolean('archived')->default(false)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('csca_audit_logs')) {
            Schema::create('csca_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('actor', 255);
                $table->string('action', 32); // cert_added | cert_revoked | policy_updated | reverify_triggered
                $table->string('country_code', 3)->nullable()->index();
                $table->char('fingerprint_sha256', 64)->nullable();
                $table->json('old_state')->nullable();
                $table->json('new_state')->nullable();
                $table->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('csca_audit_logs');
        Schema::dropIfExists('csca_certificates');
        Schema::dropIfExists('csca_country_policy');
    }
};
