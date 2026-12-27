<?php

namespace App\Models\Concerns;

use App\Services\FieldEncryptionService;
use Illuminate\Support\Facades\Schema;

/**
 * HasEncryptedHostUserFields
 *
 * Automatically encrypts and decrypts all fields listed in
 * FieldEncryptionService::ENCRYPTABLE_FIELDS on any host model
 * that has an `encrypted_dek` column.
 *
 * Independent of the ePass package — survives package removal.
 */
trait HasEncryptedHostUserFields
{
    public static function bootHasEncryptedHostUserFields(): void
    {
        /** @var FieldEncryptionService $svc */
        $svc = app(FieldEncryptionService::class);

        if (! $svc->isEnabled()) {
            return;
        }

        // ── Decrypt after fetching from DB ───────────────────────────────────
        static::retrieved(function (object $model) use ($svc): void {
            if (! static::hasDekColumn($model)) {
                return;
            }
            $model->applyHostUserDecryption($svc);
        });

        // ── Encrypt before writing to DB ─────────────────────────────────────
        static::saving(function (object $model) use ($svc): void {
            if (! static::hasDekColumn($model)) {
                return;
            }
            $model->applyHostUserEncryption($svc);
        });

        // ── Decrypt again after save so in-memory model is readable ──────────
        static::saved(function (object $model) use ($svc): void {
            if (! static::hasDekColumn($model)) {
                return;
            }
            $model->applyHostUserDecryption($svc);
        });
    }

    // ── Encryption ───────────────────────────────────────────────────────────

    public function applyHostUserEncryption(FieldEncryptionService $svc): void
    {
        $attributes = $this->getAttributes();
        $wrappedDek = $attributes['encrypted_dek'] ?? null;

        // Try to reuse the existing DEK.
        // If it can't be unwrapped (key changed, old format, etc.),
        // generate a fresh DEK — the current plaintext values will be
        // re-encrypted cleanly.
        $dekRaw = null;
        if (! empty($wrappedDek)) {
            try {
                $dekRaw = $svc->unwrapDek($wrappedDek);
            } catch (\Throwable) {
                $dekRaw = null; // will generate a new DEK below
            }
        }

        if ($dekRaw === null) {
            $dekRaw  = $svc->generateDek();
            $wrappedDek = $svc->wrapDek($dekRaw);
            $attributes['encrypted_dek'] = $wrappedDek;
        }

        // Encrypt every field that exists on this model
        foreach ($this->getEncryptableFields() as $field) {
            if (
                array_key_exists($field, $attributes)
                && $attributes[$field] !== null
                && $attributes[$field] !== ''
            ) {
                $val = $attributes[$field];
                $plaintext = is_array($val) || is_object($val) ? json_encode($val) : (string) $val;

                if ($field === 'email') {
                    $attributes[$field] = $svc->encryptEmail($plaintext);
                } else {
                    $attributes[$field] = $svc->encryptField($plaintext, $dekRaw);
                }
            }
        }

        $this->setRawAttributes($attributes, false);
    }

    // ── Decryption ───────────────────────────────────────────────────────────

    public function applyHostUserDecryption(FieldEncryptionService $svc): void
    {
        $attributes = $this->getAttributes();
        $wrappedDek = $attributes['encrypted_dek'] ?? null;

        if (empty($wrappedDek)) {
            return;
        }

        // If the DEK can't be unwrapped (old key, corrupted row, etc.)
        // leave every field as-is rather than crashing the request.
        try {
            $dekRaw = $svc->unwrapDek($wrappedDek);
        } catch (\Throwable) {
            return;
        }

        foreach ($this->getEncryptableFields() as $field) {
            if (
                array_key_exists($field, $attributes)
                && $attributes[$field] !== null
                && $attributes[$field] !== ''
                && is_string($attributes[$field])
            ) {
                if ($field === 'email') {
                    $decrypted = $svc->decryptEmail($attributes[$field]);
                } else {
                    $decrypted = $svc->decryptField($attributes[$field], $dekRaw);
                }

                $attributes[$field] = $decrypted;
            }
        }

        $this->setRawAttributes($attributes, false);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function getEncryptableFields(): array
    {
        if (property_exists($this, 'encryptableFields') && is_array($this->encryptableFields)) {
            return $this->encryptableFields;
        }

        return FieldEncryptionService::encryptableFields();
    }

    private static function hasDekColumn(object $model): bool
    {
        return method_exists($model, 'getTable')
            && Schema::hasColumn($model->getTable(), 'encrypted_dek');
    }

    /**
     * Resolve the auth guard name for this model from auth configuration if not explicitly overridden.
     */
    public static function hostGuardName(): string
    {
        $class = static::class;
        $guards = (array) config('auth.guards', []);
        $providers = (array) config('auth.providers', []);

        foreach ($guards as $guardName => $guardConfig) {
            $provider = $guardConfig['provider'] ?? null;
            if ($provider && isset($providers[$provider])) {
                $providerModel = $providers[$provider]['model'] ?? null;
                if ($providerModel === $class) {
                    return (string) $guardName;
                }
            }
        }

        return (string) config('auth.defaults.guard', 'web');
    }

    public function getGuardName(): string
    {
        return static::hostGuardName();
    }
}
