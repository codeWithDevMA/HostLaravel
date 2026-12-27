<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('airport_travelers')) {
            Schema::create('airport_travelers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('epass_uuid')->nullable()->index();
                $table->string('passport_number')->nullable();
                $table->string('surname')->nullable();
                $table->string('given_names')->nullable();
                $table->string('nationality', 10)->nullable();
                $table->string('gender', 10)->nullable();
                $table->date('birth_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->string('place_of_birth')->nullable();
                $table->string('flight_number')->default('FL-MOON-01');
                $table->string('destination')->default('Moon');
                $table->string('gate')->default('Gate 42');
                $table->boolean('biometrics_verified')->default(false);
                $table->string('sod_verification_status')->default('unverified');
                $table->timestamp('sod_verified_at')->nullable();
                $table->json('sod_details')->nullable();
                $table->boolean('visas_pulled')->default(false);
                $table->json('visas')->nullable();
                $table->string('onboarding_status')->default('pending');
                $table->timestamp('onboarding_ready_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('airport_visas')) {
            Schema::create('airport_visas', function (Blueprint $table): void {
                $table->id();
                $table->string('country')->default('Moon');
                $table->string('destination_code')->default('LUN-MOON');
                $table->string('visa_number')->unique();
                $table->string('visa_type')->default('Tourist & Lunar Surface Entry Permit');
                $table->string('entry_type')->default('Multiple Entry');
                $table->string('status')->default('Approved');
                $table->string('issuer')->default('Lunar Port Authority / Space Directorate');
                $table->date('issued_at')->nullable();
                $table->date('expires_at')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();
            });

            // Seed initial available visa for country 'Moon'
            DB::table('airport_visas')->insert([
                'country' => 'Moon',
                'destination_code' => 'LUN-MOON',
                'visa_number' => 'MOON-VIS-2026-90812',
                'visa_type' => 'Space Tourism & Orbital Expedition Permit',
                'entry_type' => 'Multiple Entry (Orbital + Surface)',
                'status' => 'Approved',
                'issuer' => 'United Nations Outer Space Affairs / Lunar Port Authority',
                'issued_at' => now()->toDateString(),
                'expires_at' => now()->addYears(5)->toDateString(),
                'remarks' => 'Biometric Authenticator verified traveler. Single-touch onboarding authorized without paper passport.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('airport_visas');
        Schema::dropIfExists('airport_travelers');
    }
};
