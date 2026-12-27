<?php

namespace App\Services;

use RuntimeException;

/**
 * Envelope encryption service for sensitive model fields.
 *
 * Architecture:
 *   Master Key (USER_FIELD_ENCRYPTION_KEY)
 *       + Salt    (USER_FIELD_ENCRYPTION_SALT, optional but recommended)
 *       ──HKDF(sha256)──▶ KEK ──AES-256-GCM──▶ wraps DEK
 *                              DEK ──AES-256-GCM──▶ encrypts each field
 *
 * Each model row gets its own random DEK stored in encrypted_dek.
 * Individual fields are encrypted with the row's DEK using AES-256-GCM.
 */
class FieldEncryptionService
{
    private const CIPHER = 'aes-256-gcm';
    private const NONCE_LENGTH = 12; // 96-bit nonce for GCM
    private const TAG_LENGTH = 16;   // 128-bit auth tag
    private const DEK_LENGTH = 32;   // 256-bit DEK

    private const HKDF_ALGO = 'sha256';
    private const HKDF_INFO = 'host-user-field-encryption-kek-v1';
    private const HKDF_KEK_LENGTH = 32; // 256-bit KEK
    private const MIN_SALT_LENGTH = 16;

    // Fields listed here are encrypted before they are stored in the host database.
    public const ENCRYPTABLE_FIELDS = [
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
        // 'languages_spoken' — excluded: Eloquent 'array' cast conflicts with field-level encryption
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
        'timezone',
        'preferred_language',
        // 'communication_preferences' — excluded: Eloquent 'array' cast conflicts with field-level encryption
        'face_image_path',
    ];

    private ?string $kek = null;

    public static function encryptableFields(): array
    {
        return self::ENCRYPTABLE_FIELDS;
    }

    public function isEnabled(): bool
    {
        return !empty($this->getMasterKeyRaw());
    }

    public function generateDek(): string
    {
        return random_bytes(self::DEK_LENGTH);
    }

    public function wrapDek(string $dekRaw): string
    {
        return $this->encryptRaw($dekRaw, $this->getKek());
    }

    public function unwrapDek(string $wrappedDekB64): string
    {
        return $this->decryptRaw($wrappedDekB64, $this->getKek());
    }

    public function encryptField(?string $plaintext, string $dekRaw): ?string
    {
        if ($plaintext === null || $plaintext === '') {
            return $plaintext;
        }

        return $this->encryptRaw($plaintext, $dekRaw);
    }

    public function decryptField(?string $ciphertext, string $dekRaw): ?string
    {
        if ($ciphertext === null || $ciphertext === '') {
            return $ciphertext;
        }

        $decoded = base64_decode($ciphertext, true);
        if ($decoded === false || strlen($decoded) < self::NONCE_LENGTH + self::TAG_LENGTH + 1) {
            return $ciphertext;
        }

        return $this->decryptRaw($ciphertext, $dekRaw);
    }

    public function encryptAttributes(array &$attributes): string
    {
        $dekRaw = $this->generateDek();

        foreach (static::encryptableFields() as $field) {
            if (array_key_exists($field, $attributes) && $attributes[$field] !== null && $attributes[$field] !== '') {
                $value = is_string($attributes[$field]) ? $attributes[$field] : (string) $attributes[$field];
                $attributes[$field] = $this->encryptField($value, $dekRaw);
            }
        }

        return $this->wrapDek($dekRaw);
    }

    public function decryptAttributes(array &$attributes, string $wrappedDekB64): void
    {
        $dekRaw = $this->unwrapDek($wrappedDekB64);

        foreach (static::encryptableFields() as $field) {
            if (array_key_exists($field, $attributes) && $attributes[$field] !== null && $attributes[$field] !== '') {
                $attributes[$field] = $this->decryptField($attributes[$field], $dekRaw);
            }
        }
    }

    private function encryptRaw(string $plaintext, string $key): string
    {
        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('AES-256-GCM encryption failed: ' . openssl_error_string());
        }

        return base64_encode($nonce . $ciphertext . $tag);
    }

    private function decryptRaw(string $envelopeB64, string $key): string
    {
        $envelope = base64_decode($envelopeB64, true);
        if ($envelope === false) {
            throw new RuntimeException('Invalid base64 in encrypted envelope.');
        }

        $minLength = self::NONCE_LENGTH + self::TAG_LENGTH + 1;
        if (strlen($envelope) < $minLength) {
            throw new RuntimeException('Encrypted envelope too short.');
        }

        $nonce      = substr($envelope, 0, self::NONCE_LENGTH);
        $tag        = substr($envelope, -self::TAG_LENGTH);
        $ciphertext = substr($envelope, self::NONCE_LENGTH, -self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );

        if ($plaintext === false) {
            throw new RuntimeException('AES-256-GCM decryption failed — key mismatch or data tampered.');
        }

        return $plaintext;
    }

    private function getKek(): string
    {
        if ($this->kek !== null) {
            return $this->kek;
        }

        $masterRaw = $this->getMasterKeyRaw();
        if (empty($masterRaw)) {
            throw new RuntimeException(
                'HOST_USER_FIELD_ENCRYPTION_KEY is not set in environment.'
            );
        }

        $saltRaw = $this->getSaltRaw();

        $this->kek = hash_hkdf(
            self::HKDF_ALGO,
            $masterRaw,
            self::HKDF_KEK_LENGTH,
            self::HKDF_INFO,
            $saltRaw,
        );

        if ($this->kek === false || strlen($this->kek) !== self::HKDF_KEK_LENGTH) {
            throw new RuntimeException('HKDF derivation of KEK failed.');
        }

        return $this->kek;
    }

    private function getMasterKeyRaw(): string
    {
        $b64 = trim((string) config('epass.field_encryption_key', env('EPASS_FIELD_ENCRYPTION_KEY', '')));
        if ($b64 === '') {
            return '';
        }

        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) < 32) {
            throw new RuntimeException(
                'USER_FIELD_ENCRYPTION_KEY must be a valid base64-encoded 256-bit (32-byte) key.'
            );
        }

        return $raw;
    }

    private function getSaltRaw(): string
    {
        $b64 = trim((string) config('epass.field_encryption_salt', env('EPASS_FIELD_ENCRYPTION_SALT', '')));

        if ($b64 === '') {
            return '';
        }

        $raw = base64_decode($b64, true);

        if ($raw === false) {
            throw new RuntimeException('EPASS_FIELD_ENCRYPTION_SALT is set but is not valid base64.');
        }

        if (strlen($raw) < self::MIN_SALT_LENGTH) {
            throw new RuntimeException('EPASS_FIELD_ENCRYPTION_SALT must decode to at least 16 bytes.');
        }

        return $raw;
    }

    public function encryptEmail(string $email): string
    {
        $key = $this->getKek();
        // Derive a deterministic 12-byte nonce from the email and KEK
        $nonce = substr(hash_hmac('sha256', $email, $key, true), 0, self::NONCE_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $email,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('AES-256-GCM email encryption failed: ' . openssl_error_string());
        }

        return base64_encode($nonce . $ciphertext . $tag);
    }

    public function decryptEmail(string $ciphertext): string
    {
        $key = $this->getKek();
        $envelope = base64_decode($ciphertext, true);
        if ($envelope === false) {
            return $ciphertext;
        }

        $minLength = self::NONCE_LENGTH + self::TAG_LENGTH + 1;
        if (strlen($envelope) < $minLength) {
            return $ciphertext;
        }

        $nonce      = substr($envelope, 0, self::NONCE_LENGTH);
        $tag        = substr($envelope, -self::TAG_LENGTH);
        $ciphertextOnly = substr($envelope, self::NONCE_LENGTH, -self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertextOnly,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );

        if ($plaintext === false) {
            return $ciphertext;
        }

        return $plaintext;
    }
}
