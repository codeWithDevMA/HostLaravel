<?php

namespace App\Models;

use Ghazali\EPassPackage\Models\EpassUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AirportTraveler extends Model
{
    use HasFactory;

    public const GATE_STATUS_ISSUED = 'issued';
    public const GATE_STATUS_CLAIMED = 'claimed';
    public const GATE_STATUS_LINKED = 'linked';
    public const GATE_STATUS_REVOKED = 'revoked';

    protected $table = 'airport_travelers';

    protected $fillable = [
        'user_id',
        'session_id',
        'gate_token_status',
        'gate_claimed_ip',
        'gate_token_expires_at',
        'epass_uuid',
        'passport_number',
        'surname',
        'given_names',
        'nationality',
        'gender',
        'birth_date',
        'expiry_date',
        'place_of_birth',
        'flight_number',
        'destination',
        'gate',
        'biometrics_verified',
        'sod_verification_status',
        'sod_verified_at',
        'sod_details',
        'visas_pulled',
        'visas',
        'onboarding_status',
        'onboarding_ready_at',
        'notes',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'expiry_date' => 'date',
        'biometrics_verified' => 'boolean',
        'visas_pulled' => 'boolean',
        'gate_token_expires_at' => 'datetime',
        'sod_verified_at' => 'datetime',
        'onboarding_ready_at' => 'datetime',
        'sod_details' => 'array',
        'visas' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function epassUser(): BelongsTo
    {
        return $this->belongsTo(EpassUser::class, 'epass_uuid', 'uuid');
    }

    public function getFullNameAttribute(): string
    {
        $parts = array_filter([$this->given_names, $this->surname]);
        return count($parts) > 0 ? implode(' ', $parts) : ($this->passport_number ? 'Traveler #' . $this->passport_number : 'Anonymous Traveler');
    }

    public function isPassportLinked(): bool
    {
        return !empty($this->epass_uuid);
    }

    public function isReadyForOnboarding(): bool
    {
        return $this->onboarding_status === 'ready_for_onboarding';
    }

    public function isSodVerified(): bool
    {
        return $this->sod_verification_status === 'verified';
    }

    public function isGateTokenExpired(): bool
    {
        return $this->gate_token_expires_at !== null && $this->gate_token_expires_at->isPast();
    }

    /**
     * Hydrate traveler identity fields from a verified EpassUser (tolerant of repeat/multi-account links).
     */
    public function linkFromEpassUser(EpassUser $epassUser): self
    {
        $epassUuid = (string) ($epassUser->uuid ?? $epassUser->getKey());

        DB::transaction(function () use ($epassUser, $epassUuid): void {
            $fields = [
                'epass_uuid' => $epassUuid,
                'passport_number' => $epassUser->current_document_number_lookup ?? $epassUser->document_number_hash ?? ('EP-' . substr($epassUuid, 0, 8)),
                'surname' => $epassUser->surname,
                'given_names' => $epassUser->given_names,
                'nationality' => $epassUser->nationality ?? 'DZA',
                'gender' => $epassUser->gender,
                'birth_date' => $epassUser->birth_date,
                'expiry_date' => $epassUser->current_expiry_date,
                'place_of_birth' => $epassUser->place_of_birth,
                'biometrics_verified' => true,
            ];

            if ($this->gate_token_status === self::GATE_STATUS_CLAIMED) {
                $fields['gate_token_status'] = self::GATE_STATUS_LINKED;
            }

            $this->forceFill($fields)->save();

            if (Schema::hasColumn($epassUser->getTable(), 'linked_accounts_count')) {
                $epassUser->increment('linked_accounts_count');
            }
        });

        return $this->fresh();
    }

    public function revokeGateToken(): void
    {
        if ($this->gate_token_hash === null && $this->gate_claim_secret_hash === null && $this->gate_token_status === self::GATE_STATUS_REVOKED) {
            return;
        }

        $this->forceFill([
            'gate_token_hash' => null,
            'gate_claim_secret_hash' => null,
            'gate_token_status' => self::GATE_STATUS_REVOKED,
            'gate_token_expires_at' => null,
        ])->save();
    }
}
