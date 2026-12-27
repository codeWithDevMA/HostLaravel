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
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->uuid('epass_uuid')->nullable()->unique()->after('id');
            $table->string('role', 30)->nullable()->default('client')->after('epass_uuid'); // e.g. 'client', 'admin', 'editor'
            $table->string('name')->nullable();
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();

            $table->string('phone_number', 30)->nullable();
            $table->string('address_line')->nullable();
            $table->string('address_city', 120)->nullable();
            $table->string('address_country', 120)->nullable();
            $table->string('address_postal_code', 20)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->json('languages_spoken')->nullable();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_relationship', 80)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->string('timezone', 80)->nullable();
            $table->string('preferred_language', 30)->nullable();
            $table->json('communication_preferences')->nullable();
            $table->string('face_image_path', 500)->nullable();

            $table->boolean('password_login_enabled')->default(true);
            $table->boolean('portal_access_enabled')->default(false);

            $table->boolean('email_visible')->default(false);
            $table->boolean('phone_number_visible')->default(false);
            $table->boolean('address_line_visible')->default(false);
            $table->boolean('address_city_visible')->default(false);
            $table->boolean('address_country_visible')->default(false);
            $table->boolean('address_postal_code_visible')->default(false);
            $table->boolean('address_visible')->default(false);
            $table->boolean('occupation_visible')->default(false);
            $table->boolean('marital_status_visible')->default(false);
            $table->boolean('languages_spoken_visible')->default(false);
            $table->boolean('emergency_contact_name_visible')->default(false);
            $table->boolean('emergency_contact_relationship_visible')->default(false);
            $table->boolean('emergency_contact_phone_visible')->default(false);
            $table->boolean('emergency_contact_visible')->default(false);
            $table->boolean('timezone_visible')->default(false);
            $table->boolean('preferred_language_visible')->default(false);
            $table->boolean('communication_preferences_visible')->default(false);
            $table->boolean('profile_photo_visible')->default(true);
            $table->boolean('full_name_visible')->default(true);
            $table->boolean('gender_visible')->default(false);
            $table->boolean('nationality_visible')->default(false);
            $table->boolean('place_of_birth_visible')->default(false);
            $table->boolean('birth_date_visible')->default(false);
            $table->boolean('expiry_date_visible')->default(false);
            if (! Schema::hasColumn('users', 'encrypted_dek')) {
                           $table->text('encrypted_dek')->nullable()->after('password');
                       }
            $table->rememberToken();
            $table->string('host_test_api_token', 64)->nullable()->unique();
            $table->timestamp('host_test_api_token_expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
