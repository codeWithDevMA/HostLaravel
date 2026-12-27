<?php

namespace App\Services;

use ParagonIE\PQCrypto\Compat;

/**
 * MlKemService  (host-project copy)
 *
 * Thin wrapper around the ML-KEM-768 post-quantum KEM (Key Encapsulation Mechanism).
 * Kept as a host-project copy so that email+password login (which uses
 * ML-KEM-768 in anti-QCP mode) survives ePass package uninstall.
 *
 * Requires the paragonie/pqcrypto composer package.
 */
class MlKemService
{
    public const ALGORITHM = 'mlkem768';

    /**
     * @return array{private_key_b64: string, public_key_b64: string}
     */
    public function generateKeyPair(): array
    {
        [$decapsulationKey, $encapsulationKey] = Compat::mlkem768_keygen();

        return [
            'private_key_b64' => base64_encode($decapsulationKey->bytes()),
            'public_key_b64' => base64_encode($encapsulationKey->bytes()),
        ];
    }

    /**
     * @return array{shared_secret: string, ciphertext_b64: string}
     */
    public function encapsulate(string $peerPublicKeyB64): array
    {
        $peerPublicKey = $this->decodeBase64Blob(
            $peerPublicKeyB64,
            Compat::MLKEM768_ENCAPSKEY_BYTES,
            'ML-KEM public key',
        );

        $result = Compat::mlkem768_encaps($peerPublicKey);

        return [
            'shared_secret' => $result['sharedKey'],
            'ciphertext_b64' => base64_encode($result['ciphertext']),
        ];
    }

    public function decapsulate(string $privateKeyB64, string $ciphertextB64): string
    {
        $privateKey = $this->decodeBase64Blob(
            $privateKeyB64,
            null,
            'ML-KEM private key',
        );
        $ciphertext = $this->decodeBase64Blob(
            $ciphertextB64,
            Compat::MLKEM768_CIPHERTEXT_BYTES,
            'ML-KEM ciphertext',
        );

        return Compat::mlkem768_decaps($privateKey, $ciphertext);
    }

    private function decodeBase64Blob(?string $value, ?int $expectedLength, string $label): string
    {
        if ($value === null || $value === '') {
            throw new \InvalidArgumentException("Missing {$label}.");
        }

        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            throw new \InvalidArgumentException("Invalid base64 for {$label}.");
        }

        if ($expectedLength !== null && strlen($decoded) !== $expectedLength) {
            throw new \InvalidArgumentException("Invalid {$label} length.");
        }

        return $decoded;
    }
}
