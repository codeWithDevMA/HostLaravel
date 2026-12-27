<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use App\Models\Concerns\HasEncryptedHostUserFields;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute as EloquentAttribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Ghazali\UniversalProbabilisticEngine\Traits\ShieldsWithUpe;

#[Fillable([
    'epass_uuid',
    'role',
    'name',
    'email',
    'password',
    'encrypted_dek',
    'phone_number',
    'address_line',
    'address_city',
    'address_country',
    'address_postal_code',
    'occupation',
    'marital_status',
    'languages_spoken',
    'emergency_contact_name',
    'emergency_contact_relationship',
    'emergency_contact_phone',
    'timezone',
    'preferred_language',
    'communication_preferences',
    'face_image_path',
])]
#[Hidden(['password', 'remember_token', 'encrypted_dek'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasEncryptedHostUserFields, ShieldsWithUpe;

    /**
     * Available roles — extend this list as your app grows.
     *
     * Example:
     *   public const ROLE_ADMIN  = 'admin';
     *   public const ROLE_EDITOR = 'editor';
     */
    public const ROLE_CLIENT = 'client';
    public const ROLE_DEVELOPER = 'developer';

    /**
     * Get the authentication guard name associated with the User model.
     */
    public static function hostGuardName(): string
    {
        return 'web';
    }

    public function getGuardName(): string
    {
        return static::hostGuardName();
    }

    public function canAccessDeveloperPortal(): bool
    {
        return in_array($this->role, [self::ROLE_DEVELOPER, self::ROLE_CLIENT, 'admin'], true);
    }

    public function canAccessAdminPanel(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    // UPE indexes email for protected lookups without querying plaintext values directly.
    protected array $upeShieldedColumns = [
        'email',
    ];

    protected array $encryptableFields = [
        'name',
        'email',
        'role',
        'phone_number',
        'address_line',
        'address_city',
        'address_country',
        'address_postal_code',
        'occupation',
        'marital_status',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
        'timezone',
        'preferred_language',
        'face_image_path',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'languages_spoken'   => 'array',
            'communication_preferences' => 'array',
        ];
    }

    /**
     * Treat a null role as 'client'.
     *
     * get: null in the DB always reads back as 'client' (handles legacy rows).
     * set: null passed from code is stored as 'client' (prevents accidental null writes).
     */
    protected function role(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: fn (?string $value) => $value ?? self::ROLE_CLIENT,
            set: fn (?string $value) => $value ?? self::ROLE_CLIENT,
        );
    }

    public static function epassProfileValidationRules(): array
    {
        $rules = [];
        $table = (new static())->getTable();
        $stringRule = static fn (int $max): array => ['nullable', 'string', 'max:' . $max];

        if (Schema::hasColumn($table, 'phone_number')) {
            $rules['phone_number'] = $stringRule(30);
        }

        if (Schema::hasColumn($table, 'address_line')) {
            $rules['address_line'] = $stringRule(255);
        }

        if (Schema::hasColumn($table, 'address_city')) {
            $rules['address_city'] = $stringRule(120);
        }

        if (Schema::hasColumn($table, 'address_country')) {
            $rules['address_country'] = $stringRule(120);
        }

        if (Schema::hasColumn($table, 'address_postal_code')) {
            $rules['address_postal_code'] = $stringRule(20);
        }

        if (Schema::hasColumn($table, 'occupation')) {
            $rules['occupation'] = $stringRule(120);
        }

        if (Schema::hasColumn($table, 'marital_status')) {
            $rules['marital_status'] = $stringRule(30);
        }

        if (Schema::hasColumn($table, 'languages_spoken')) {
            $rules['languages_spoken'] = ['nullable', 'array'];
            $rules['languages_spoken.*'] = ['string', 'max:120'];
        }

        if (Schema::hasColumn($table, 'emergency_contact_name')) {
            $rules['emergency_contact_name'] = $stringRule(120);
        }

        if (Schema::hasColumn($table, 'emergency_contact_relationship')) {
            $rules['emergency_contact_relationship'] = $stringRule(80);
        }

        if (Schema::hasColumn($table, 'emergency_contact_phone')) {
            $rules['emergency_contact_phone'] = $stringRule(30);
        }

        if (Schema::hasColumn($table, 'timezone')) {
            $rules['timezone'] = $stringRule(80);
        }

        if (Schema::hasColumn($table, 'preferred_language')) {
            $rules['preferred_language'] = $stringRule(30);
        }

        if (Schema::hasColumn($table, 'communication_preferences')) {
            $rules['communication_preferences'] = ['nullable', 'array'];
            $rules['communication_preferences.*'] = ['string', 'max:120'];
        }

        return $rules;
    }

    public static function epassVisibilityValidationRules(): array
    {
        $fields = [
            'email_visible',
            'phone_number_visible',
            'address_line_visible',
            'address_city_visible',
            'address_country_visible',
            'address_postal_code_visible',
            'role',
            'address_visible',
            'occupation_visible',
            'marital_status_visible',
            'languages_spoken_visible',
            'emergency_contact_name_visible',
            'emergency_contact_relationship_visible',
            'emergency_contact_phone_visible',
            'emergency_contact_visible',
            'timezone_visible',
            'preferred_language_visible',
            'communication_preferences_visible',
            'profile_photo_visible',
            'full_name_visible',
            'gender_visible',
            'nationality_visible',
            'place_of_birth_visible',
            'birth_date_visible',
            'expiry_date_visible',
        ];

        $rules = [];
        $table = (new static())->getTable();
        foreach ($fields as $field) {
            if (Schema::hasColumn($table, $field)) {
                $rules[$field] = ['nullable', 'boolean'];
            }
        }

        return $rules;
    }

    public function canDisablePasswordLogin(): bool
    {
        return Schema::hasColumn($this->getTable(), 'password_login_enabled')
            && (
                (Schema::hasColumn($this->getTable(), 'epass_uuid') && ! empty($this->epass_uuid))
            );
    }

    // ── Role helpers ─────────────────────────────────────────────────────────

    /**
     * Check if the user has a specific role.
     *
     * Usage example in a controller or middleware:
     *
     *   if (! $user->hasRole(User::ROLE_CLIENT)) {
     *       abort(404);
     *   }
     */
    public function hasRole(string $role): bool
    {
        return strtolower((string) $this->role) === strtolower($role);
    }

    /** Convenience shorthand */
    public function isClient(): bool { return $this->hasRole(self::ROLE_CLIENT); }

    /** Convenience shorthand */
    public function isDeveloper(): bool { return $this->hasRole(self::ROLE_DEVELOPER); }
}
