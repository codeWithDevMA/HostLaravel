<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * WebLoginEcdhService  (host-project copy)
 *
 * This is the host application's own copy of the ECDH/ML-KEM service used for
 * encrypted email+password login and registration. It is intentionally kept
 * independent of the ePass package so that:
 *
 *  - Email/password login continues to work even if ePass is uninstalled.
 *  - Changes to the package's version of this service don't silently affect
 *    the host login flow.
 *
 * The encryption keys are shared with the package at the same storage paths,
 * so the browser JS only needs one server public key regardless of which
 * flow is active.
 *
 * If you upgrade the ePass package and it changes its WebLoginEcdhService,
 * review whether the same change should be applied here as well.
 */
class WebLoginEcdhService
{
    private const KEY_PATH = 'app/web_login_ecdh_private.pem';
    private const CURVE_NAME = 'prime256v1';
    private const LEGACY_QR_CURVE_NAME = 'prime256v1';
    private const P256_PUBLIC_KEY_DER_PREFIX_HEX = '3059301306072A8648CE3D020106082A8648CE3D030107034200';
    private ?string $opensslConfigPath = null;

    public function __construct(
        private readonly MlKemService $mlKemService, // App\Services\MlKemService — host-local copy
    ) {
    }

    public function getServerPublicKeyBase64(): string
    {
        if (config('epass.anti_qcp')) {
            $keyPair = $this->getOrCreateMlKemKeyPair();
            return $keyPair['public_key_b64'];
        }

        $privateKey = $this->getPrivateKey();
        $details = openssl_pkey_get_details($privateKey);
        if (!is_array($details) || empty($details['key'])) {
            throw new \RuntimeException('Unable to extract server public key.');
        }

        return $this->pemToDerBase64($details['key']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed> | null
     */
    public function decrypt(array $payload): ?array
    {
        Log::info('WebLoginEcdhService: decrypt requested', [
            'anti_qcp' => (bool) config('epass.anti_qcp', false),
            'payload_keys' => array_keys($payload),
            'encrypted_length' => isset($payload['encrypted']) && is_string($payload['encrypted'])
                ? strlen($payload['encrypted'])
                : null,
            'iv_length' => isset($payload['iv']) && is_string($payload['iv'])
                ? strlen($payload['iv'])
                : null,
            'algorithm' => isset($payload['algorithm']) && is_string($payload['algorithm'])
                ? trim($payload['algorithm'])
                : null,
            'client_public_length' => isset($payload['client_public']) && is_string($payload['client_public'])
                ? strlen($payload['client_public'])
                : null,
            'mlkem_ciphertext_length' => isset($payload['mlkem_ciphertext']) && is_string($payload['mlkem_ciphertext'])
                ? strlen($payload['mlkem_ciphertext'])
                : null,
        ]);

        $encryptedB64 = $payload['encrypted'] ?? null;
        $ivB64 = $payload['iv'] ?? $payload['gcmNonce'] ?? null;
        $algorithm = $this->resolvePayloadAlgorithm($payload);

        if (!is_string($encryptedB64) || !is_string($ivB64)) {
            Log::warning('WebLoginEcdhService: Missing encrypted or iv field');
            return null;
        }

        if ($algorithm === null) {
            Log::warning('WebLoginEcdhService: Missing or invalid payload algorithm');
            return null;
        }

        $encrypted = base64_decode($encryptedB64, true);
        $iv = base64_decode($ivB64, true);
        if ($encrypted === false || $iv === false || strlen($encrypted) < 17) {
            Log::warning('WebLoginEcdhService: Invalid encrypted payload or IV', [
                'encrypted_decoded' => $encrypted !== false,
                'iv_decoded' => $iv !== false,
                'encrypted_length' => $encrypted !== false ? strlen($encrypted) : null,
                'iv_length' => $iv !== false ? strlen($iv) : null,
                'algorithm' => $algorithm,
            ]);
            return null;
        }

        if (config('epass.anti_qcp')) {
            Log::info('WebLoginEcdhService: Decrypting using ML-KEM-768 path');
            $mlkemCiphertextB64 = $payload['mlkem_ciphertext'] ?? null;
            if (!is_string($mlkemCiphertextB64)) {
                Log::warning('WebLoginEcdhService: Missing or invalid mlkem_ciphertext');
                return null;
            }

            try {
                $keyPair = $this->getOrCreateMlKemKeyPair();
                $sharedSecret = $this->mlKemService->decapsulate(
                    $keyPair['private_key_b64'],
                    $mlkemCiphertextB64
                );
                Log::info('WebLoginEcdhService: Successfully decapsulated ML-KEM shared secret');
            } catch (\Throwable $e) {
                Log::error('WebLoginEcdhService: ML-KEM decryption failed: ' . $e->getMessage());
                return null;
            }
        } else {
            Log::info('WebLoginEcdhService: Decrypting using classical ECDH path');
            $clientPublicB64 = $payload['client_public'] ?? null;
            if (!is_string($clientPublicB64)) {
                Log::warning('WebLoginEcdhService: Missing or invalid client_public');
                return null;
            }

            $clientPublic = base64_decode($clientPublicB64, true);
            if ($clientPublic === false) {
                Log::warning('WebLoginEcdhService: client_public base64 decode failed');
                return null;
            }

            Log::info('WebLoginEcdhService: Decoded client public key', [
                'client_public_length' => strlen($clientPublic),
                'branch' => strlen($clientPublic) === 32 ? 'x25519' : 'p256',
            ]);

            if (strlen($clientPublic) === 32) {
                $keyPath = storage_path('app/private/passport_server_key');
                if (!file_exists($keyPath)) {
                    Log::error('WebLoginEcdhService: Server private key not found at ' . $keyPath);
                    return null;
                }
                $serverPrivateKey = file_get_contents($keyPath);
                try {
                    $sharedSecret = sodium_crypto_scalarmult($serverPrivateKey, $clientPublic);
                } catch (\Throwable $e) {
                    Log::error('WebLoginEcdhService: X25519 scalarmult failed: ' . $e->getMessage());
                    return null;
                }
                if ($sharedSecret === false) {
                    return null;
                }
            } else {
                $clientPublicPem = $this->derBase64ToPem($clientPublicB64);
                $clientPublicKey = openssl_pkey_get_public($clientPublicPem);
                if ($clientPublicKey === false) {
                    Log::error('WebLoginEcdhService: Failed to load client public key as PEM');
                    return null;
                }

                $serverPrivateKey = $this->getPrivateKey();
                $sharedSecret = openssl_pkey_derive($clientPublicKey, $serverPrivateKey, 32);
                if ($sharedSecret === false) {
                    Log::error('WebLoginEcdhService: openssl_pkey_derive failed');
                    return null;
                }
            }
        }

        $kdfInfos = [
            'web-login-v1|' . $algorithm,
            'laravel-hybrid-crypto:v1|' . $algorithm,
        ];

        $tag = substr($encrypted, -16);
        $ciphertext = substr($encrypted, 0, -16);
        $plaintext = false;

        foreach ($kdfInfos as $info) {
            $aesKey = hash_hkdf('sha256', $sharedSecret, 32, $info, '');
            $plaintext = openssl_decrypt(
                $ciphertext,
                'aes-256-gcm',
                $aesKey,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );

            if ($plaintext !== false) {
                Log::info('WebLoginEcdhService: Derived AES key and decrypted successfully', [
                    'algorithm' => $algorithm,
                    'info' => $info,
                ]);
                break;
            }
        }

        if ($plaintext === false) {
            Log::error('WebLoginEcdhService: AES-GCM decryption failed', [
                'algorithm' => $algorithm,
                'encrypted_length' => strlen($encrypted),
                'iv_length' => strlen($iv),
            ]);
            return null;
        }

        $data = json_decode($plaintext, true);
        if (is_array($data)) {
            Log::info('WebLoginEcdhService: Payload decrypted and parsed successfully', [
                'payload_keys' => array_keys($data),
            ]);
            return $data;
        }

        Log::warning('WebLoginEcdhService: Decrypted payload is not a valid JSON array', [
            'decoded_type' => gettype($data),
        ]);
        return null;
    }

    private function resolvePayloadAlgorithm(array $payload): ?string
    {
        $algorithm = $this->normalizePayloadAlgorithm($payload['algorithm'] ?? null);
        if ($algorithm === null) {
            Log::warning('WebLoginEcdhService: normalizePayloadAlgorithm failed', [
                'algorithm' => $payload['algorithm'] ?? null,
            ]);
            return null;
        }

        return $algorithm;
    }

    private function normalizePayloadAlgorithm(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return null;
        }

        if (in_array($normalized, ['p384', 'p-384', 'prime384v1', 'secp384r1'], true)) {
            Log::warning('WebLoginEcdhService: P-384 payload algorithm rejected for this host flow', [
                'algorithm' => $value,
            ]);
            return null;
        }

        return match ($normalized) {
            'p256', 'p-256', 'prime256v1', 'secp256r1' => 'p256',
            'ecdh', 'x25519' => 'ecdh',
            'mlkem768', 'ml-kem-768', 'mlkem-768' => 'mlkem768',
            default => null,
        };
    }

    /**
     * @return array{private_pem: string, public_raw_b64: string}
     */
    public function generateLegacyQrKeyPair(bool $antiQcp = false): array
    {
        if ($antiQcp) {
            $keyPair = $this->mlKemService->generateKeyPair();

            return [
                'private_pem' => json_encode($keyPair, JSON_THROW_ON_ERROR),
                'public_raw_b64' => $keyPair['public_key_b64'],
            ];
        }

        $options = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => self::LEGACY_QR_CURVE_NAME,
        ];
        if ($configPath = $this->resolveOpenSslConfigPath()) {
            $this->opensslConfigPath = $configPath;
            putenv('OPENSSL_CONF=' . $configPath);
            $modulesDir = $this->resolveOpenSslModulesPath($configPath);
            if ($modulesDir) {
                putenv('OPENSSL_MODULES=' . $modulesDir);
            }
            $options['config'] = $configPath;
        }

        $key = openssl_pkey_new($options);
        if ($key === false) {
            throw new \RuntimeException('Failed to generate legacy QR ECDH keypair.');
        }

        $privatePem = '';
        if (!openssl_pkey_export($key, $privatePem, null, $configPath ? ['config' => $configPath] : [])) {
            throw new \RuntimeException('Failed to export legacy QR ECDH private key.');
        }

        $details = openssl_pkey_get_details($key);
        if (!is_array($details) || empty($details['key']) || !is_string($details['key'])) {
            throw new \RuntimeException('Failed to extract legacy QR ECDH public key.');
        }

        return [
            'private_pem' => $privatePem,
            'public_raw_b64' => base64_encode($this->publicPemToRawPoint($details['key'])),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function decryptLegacyQrPayload(array $payload, string $serverPrivatePem, string $serverPublicRawB64, bool $antiQcp = false): ?array
    {
        $encryptedB64 = $payload['encrypted'] ?? null;
        $phonePublicB64 = $payload['phone_public'] ?? null;

        if (!is_string($encryptedB64) || !is_string($phonePublicB64)) {
            return null;
        }

        $encrypted = base64_decode($encryptedB64, true);
        if ($encrypted === false || strlen($encrypted) < 29) {
            return null;
        }

        if ($antiQcp) {
            Log::info('WebLoginEcdhService: Decrypting Legacy QR payload using ML-KEM path');
            try {
                $serverKeyMaterial = json_decode($serverPrivatePem, true, 512, JSON_THROW_ON_ERROR);
                $sharedSecret = $this->mlKemService->decapsulate(
                    (string) ($serverKeyMaterial['private_key_b64'] ?? ''),
                    (string) ($payload['mlkem_ciphertext'] ?? ''),
                );
                $phonePublicRaw = base64_decode($phonePublicB64, true);
                $serverPublicRaw = base64_decode($serverPublicRawB64, true);
                if ($phonePublicRaw === false || $serverPublicRaw === false) {
                    return null;
                }
                $infoBase = 'epass-web-v1-quantum' . $phonePublicRaw . $serverPublicRaw;
            } catch (\Throwable $e) {
                Log::error('WebLoginEcdhService: ML-KEM Legacy QR decryption failed: ' . $e->getMessage());
                return null;
            }
        } else {
            Log::info('WebLoginEcdhService: Decrypting Legacy QR payload using classical ECDH path');
            $serverPublicRaw = base64_decode($serverPublicRawB64, true);
            $phonePublicRaw = base64_decode($phonePublicB64, true);

            if (
                $serverPublicRaw === false || strlen($serverPublicRaw) !== 65
                || $phonePublicRaw === false || strlen($phonePublicRaw) !== 65
            ) {
                return null;
            }

            $phonePublicPem = $this->rawPointToPublicPem($phonePublicRaw);
            $phonePublicKey = openssl_pkey_get_public($phonePublicPem);
            $serverPrivateKey = openssl_pkey_get_private($serverPrivatePem);
            if ($phonePublicKey === false || $serverPrivateKey === false) {
                return null;
            }

            $sharedSecret = openssl_pkey_derive($phonePublicKey, $serverPrivateKey, 32);
            if ($sharedSecret === false) {
                return null;
            }

            $infoBase = 'epass-web-v1' . substr($phonePublicRaw, 1) . $serverPublicRaw;
        }

        $aesKey = hash_hkdf('sha256', $sharedSecret, 32, 'aes-gcm' . $infoBase, str_repeat("\0", 32));

        $iv = substr($encrypted, 0, 12);
        $ciphertextWithTag = substr($encrypted, 12);
        $tag = substr($ciphertextWithTag, -16);
        $ciphertext = substr($ciphertextWithTag, 0, -16);

        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $aesKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            return null;
        }

        $decoded = json_decode($plaintext, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, string> $payload
     * @return array<string, string>
     */
    public function encryptLegacyQrPayloadForPhone(array $payload, string $phonePublicB64, string $serverPrivatePem, bool $antiQcp = false): array
    {
        if ($antiQcp) {
            Log::info('encryptLegacyQrPayloadForPhone: mlkem branch', [
                'phone_public_length' => strlen($phonePublicB64),
                'payload_keys' => array_keys($payload),
            ]);
            $encapsulated = $this->mlKemService->encapsulate($phonePublicB64);
            $sharedSecret = $encapsulated['shared_secret'];
            $serverKeyMaterial = json_decode($serverPrivatePem, true, 512, JSON_THROW_ON_ERROR);
            $serverPublicRaw = base64_decode((string) ($serverKeyMaterial['public_key_b64'] ?? ''), true);
            $phonePublicRaw = base64_decode($phonePublicB64, true);
            if ($serverPublicRaw === false || $phonePublicRaw === false) {
                throw new \RuntimeException('Invalid ML-KEM legacy QR public key material.');
            }
            $aesKey = hash_hkdf('sha256', $sharedSecret, 32, 'qr-auth-key-v1-quantum', str_repeat("\0", 32));
        } else {
            $phonePublicRaw = base64_decode($phonePublicB64, true);
            if ($phonePublicRaw === false || strlen($phonePublicRaw) !== 65) {
                throw new \InvalidArgumentException('Invalid legacy QR phone public key.');
            }

            $serverPrivateKey = openssl_pkey_get_private($serverPrivatePem);
            if ($serverPrivateKey === false) {
                throw new \RuntimeException('Invalid legacy QR server private key.');
            }

            $serverDetails = openssl_pkey_get_details($serverPrivateKey);
            if (!is_array($serverDetails) || empty($serverDetails['key']) || !is_string($serverDetails['key'])) {
                throw new \RuntimeException('Unable to extract legacy QR server public key.');
            }

            $serverPublicRaw = $this->publicPemToRawPoint($serverDetails['key']);
            $phonePublicPem = $this->rawPointToPublicPem($phonePublicRaw);
            $phonePublicKey = openssl_pkey_get_public($phonePublicPem);
            if ($phonePublicKey === false) {
                throw new \RuntimeException('Invalid legacy QR phone public key.');
            }

            $sharedSecret = openssl_pkey_derive($phonePublicKey, $serverPrivateKey, 32);
            if ($sharedSecret === false) {
                throw new \RuntimeException('Failed to derive legacy QR shared secret.');
            }

            $aesKey = hash_hkdf('sha256', $sharedSecret, 32, 'qr-auth-key-v1', str_repeat("\0", 32));
        }
        $iv = random_bytes(12);
        $plaintext = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($plaintext === false) {
            throw new \RuntimeException('Failed to encode legacy QR payload.');
        }

        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-gcm',
            $aesKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Failed to encrypt legacy QR payload.');
        }

        $response = [
            'browser_public' => base64_encode($serverPublicRaw),
            'encrypted_payload' => base64_encode($ciphertext . $tag),
            'iv' => base64_encode($iv),
        ];

        if ($antiQcp) {
            $response['mlkem_ciphertext'] = $encapsulated['ciphertext_b64'];
        }

        Log::info('encryptLegacyQrPayloadForPhone: response summary', [
            'anti_qcp' => $antiQcp,
            'response_keys' => array_keys($response),
            'browser_public_length' => strlen($response['browser_public']),
            'encrypted_payload_length' => strlen($response['encrypted_payload']),
            'iv_length' => strlen($response['iv']),
            'mlkem_ciphertext_length' => isset($response['mlkem_ciphertext']) ? strlen($response['mlkem_ciphertext']) : null,
        ]);

        return $response;
    }

    private function getPrivateKey(): \OpenSSLAsymmetricKey
    {
        $pem = $this->getOrCreatePrivateKeyPem();
        $privateKey = openssl_pkey_get_private($pem);
        if ($privateKey === false) {
            throw new \RuntimeException('Invalid server ECDH private key.');
        }

        return $privateKey;
    }

    private function getOrCreatePrivateKeyPem(): string
    {
        $path = storage_path(self::KEY_PATH);
        if (is_file($path)) {
            $pem = File::get($path);
            if (is_string($pem) && trim($pem) !== '') {
                $curveName = $this->readCurveNameFromPrivatePem($pem);
                if ($this->isP256CurveName($curveName)) {
                    return $pem;
                }

                Log::warning('WebLoginEcdhService: stale browser ECDH key detected; regenerating', [
                    'path' => $path,
                    'stored_curve' => $curveName,
                    'expected_curve' => self::CURVE_NAME,
                ]);
                File::delete($path);
            }
        }

        $key = $this->generateKeyPair();

        $pem = '';
        $exportOptions = [];
        if ($this->opensslConfigPath) {
            $exportOptions['config'] = $this->opensslConfigPath;
        }
        $exported = openssl_pkey_export($key, $pem, null, $exportOptions);
        if (!$exported || $pem === '') {
            $errors = $this->collectOpenSslErrors();
            $suffix = $errors !== '' ? " {$errors}" : '';
            throw new \RuntimeException('Failed to export ECDH private key.' . $suffix);
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $pem);

        return $pem;
    }

    private function getOrCreateMlKemKeyPair(): array
    {
        $path = storage_path('app/private/passport_mlkem_key.json');
        if (is_file($path)) {
            $json = File::get($path);
            $keyPair = json_decode($json, true);
            if (is_array($keyPair) && !empty($keyPair['private_key_b64']) && !empty($keyPair['public_key_b64'])) {
                return $keyPair;
            }
        }

        $keyPair = $this->mlKemService->generateKeyPair();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($keyPair, JSON_THROW_ON_ERROR));
        return $keyPair;
    }

    private function generateKeyPair(): \OpenSSLAsymmetricKey
    {
        $configPath = $this->resolveOpenSslConfigPath();
        $this->opensslConfigPath = $configPath;
        if ($configPath) {
            putenv('OPENSSL_CONF=' . $configPath);
            $modulesDir = $this->resolveOpenSslModulesPath($configPath);
            if ($modulesDir) {
                putenv('OPENSSL_MODULES=' . $modulesDir);
            }
        }
        $options = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'private_key_bits' => 256,
            'curve_name' => self::CURVE_NAME,
        ];
        if ($configPath) {
            $options['config'] = $configPath;
        }

        $key = openssl_pkey_new($options);
        if ($key !== false) {
            return $key;
        }

        $errors = $this->collectOpenSslErrors();
        $suffix = $errors !== '' ? " {$errors}" : '';
        throw new \RuntimeException('Failed to generate ECDH keypair.' . $suffix);
    }

    private function resolveOpenSslConfigPath(): ?string
    {
        $envPath = trim((string) env('OPENSSL_CONF', ''));
        if ($envPath !== '' && is_file($envPath)) {
            return $envPath;
        }

        $phpDir = dirname((string) PHP_BINARY);
        if ($phpDir !== '' && $phpDir !== DIRECTORY_SEPARATOR) {
            $candidate = $phpDir . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        $path = storage_path('app/openssl.cnf');
        if (!is_file($path)) {
            $contents = <<<CONF
openssl_conf = openssl_init

[openssl_init]
providers = provider_sect

[provider_sect]
default = default_sect

[default_sect]
activate = 1
CONF;
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $contents);
        }

        return is_file($path) ? $path : null;
    }

    private function resolveOpenSslModulesPath(string $configPath): ?string
    {
        $envPath = trim((string) env('OPENSSL_MODULES', ''));
        if ($this->looksLikeOpenSslModulesDir($envPath)) {
            return $envPath;
        }

        $configDir = dirname($configPath);
        $candidates = array_filter([
            $configDir,
            dirname($configDir) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'ossl-modules',
            dirname($configDir) . DIRECTORY_SEPARATOR . 'ossl-modules',
            dirname(dirname($configDir)) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'ossl-modules',
            '/usr/lib/ssl/modules',
            '/usr/lib64/ossl-modules',
            '/usr/lib/x86_64-linux-gnu/ossl-modules',
        ]);

        foreach ($candidates as $candidate) {
            if ($this->looksLikeOpenSslModulesDir($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function looksLikeOpenSslModulesDir(string $path): bool
    {
        if ($path === '' || !is_dir($path)) {
            return false;
        }

        foreach (['legacy', 'default', 'fips'] as $provider) {
            foreach (['so', 'dll', 'dylib'] as $extension) {
                $candidate = $path . DIRECTORY_SEPARATOR . $provider . '.' . $extension;
                if (is_file($candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function collectOpenSslErrors(): string
    {
        $errors = [];
        while ($error = openssl_error_string()) {
            $errors[] = $error;
        }

        return implode(' | ', $errors);
    }

    private function pemToDerBase64(string $pem): string
    {
        $clean = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\\s+/', '', $pem);
        return is_string($clean) ? $clean : '';
    }

    private function derBase64ToPem(string $derBase64): string
    {
        $clean = preg_replace('/\\s+/', '', $derBase64);
        $clean = is_string($clean) ? $clean : '';

        return "-----BEGIN PUBLIC KEY-----\n" .
            chunk_split($clean, 64, "\n") .
            "-----END PUBLIC KEY-----\n";
    }

    private function rawPointToPublicPem(string $rawPoint): string
    {
        $der = hex2bin(self::P256_PUBLIC_KEY_DER_PREFIX_HEX) . $rawPoint;

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function publicPemToRawPoint(string $pem): string
    {
        $clean = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\\s+/', '', $pem);
        $der = base64_decode(is_string($clean) ? $clean : '', true);
        if ($der === false) {
            throw new \RuntimeException('Failed to decode EC public key.');
        }

        $prefix = hex2bin(self::P256_PUBLIC_KEY_DER_PREFIX_HEX);
        if ($prefix === false || !str_starts_with($der, $prefix)) {
            throw new \RuntimeException('Unexpected EC public key format.');
        }

        return substr($der, strlen($prefix));
    }

    private function readCurveNameFromPrivatePem(string $pem): ?string
    {
        $privateKey = openssl_pkey_get_private($pem);
        if ($privateKey === false) {
            return null;
        }

        $details = openssl_pkey_get_details($privateKey);
        if (!is_array($details)) {
            return null;
        }

        $curveName = $details['ec']['curve_name'] ?? $details['curve_name'] ?? null;
        if (!is_string($curveName) || trim($curveName) === '') {
            return null;
        }

        return strtolower(trim($curveName));
    }

    private function isP256CurveName(?string $curveName): bool
    {
        if (!is_string($curveName)) {
            return false;
        }

        return in_array(strtolower(trim($curveName)), ['prime256v1', 'secp256r1'], true);
    }
}
