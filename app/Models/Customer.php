<?php

namespace App\Models;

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
    'password_login_enabled',
    'portal_access_enabled',
    'email_visible',
    'phone_number_visible',
    'address_line_visible',
    'address_city_visible',
    'address_country_visible',
    'address_postal_code_visible',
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
    'host_customer_test_api_token',
    'host_customer_test_api_token_expires_at',
])]
#[Hidden(['password', 'remember_token', 'encrypted_dek'])]
class Customer extends Authenticatable
{
    use HasFactory, Notifiable, HasEncryptedHostUserFields, ShieldsWithUpe;

    protected $table = 'customers';

    public const ROLE_CUSTOMER = 'customer';

    /**
     * Get the authentication guard name associated with the Customer model.
     */
    public static function hostGuardName(): string
    {
        return 'customer';
    }

    public function getGuardName(): string
    {
        return static::hostGuardName();
    }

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
            'host_customer_test_api_token_expires_at' => 'datetime',
        ];
    }

    /**
     * Treat a null role as 'customer'.
     */
    protected function role(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: fn (?string $value) => $value ?? self::ROLE_CUSTOMER,
            set: fn (?string $value) => $value ?? self::ROLE_CUSTOMER,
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

    public function hasRole(string $role): bool
    {
        return strtolower((string) $this->role) === strtolower($role);
    }

    public function isCustomer(): bool { return $this->hasRole(self::ROLE_CUSTOMER); }
}
