<?php

namespace App\Services\Security;

use RuntimeException;

/**
 * Application-level PII encryption (AES-256-GCM) and keyed HMAC-SHA256 hashing
 * designed for HRIS v2.0 VARBINARY(512) + CHAR(64) hash + CHAR(4) last4 columns.
 *
 * Uses dedicated keys separate from Laravel's APP_KEY so rotating APP_KEY
 * never corrupts encrypted PII records in the database.
 */
final class PiiCipher
{
    private const CIPHER = 'aes-256-gcm';
    private const VERSION_BYTE = "\x01";
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;

    /**
     * Encrypt plaintext into a compact binary payload suitable for VARBINARY(512).
     * Format: [1 byte version][12 bytes IV][16 bytes GCM tag][ciphertext bytes]
     */
    public function encrypt(string $plaintext): string
    {
        $key = $this->resolveKey('hris.pii.encryption_key', 'PII_ENCRYPTION_KEY');
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new RuntimeException('Failed to encrypt PII value using AES-256-GCM.');
        }

        return self::VERSION_BYTE.$iv.$tag.$ciphertext;
    }

    /**
     * Decrypt a binary payload produced by encrypt().
     */
    public function decrypt(string $binaryPayload): string
    {
        $minLength = 1 + self::IV_LENGTH + self::TAG_LENGTH;
        if (strlen($binaryPayload) < $minLength) {
            throw new RuntimeException('Invalid encrypted PII payload length.');
        }

        $version = $binaryPayload[0];
        if ($version !== self::VERSION_BYTE) {
            throw new RuntimeException('Unsupported encrypted PII payload version.');
        }

        $key = $this->resolveKey('hris.pii.encryption_key', 'PII_ENCRYPTION_KEY');
        $iv = substr($binaryPayload, 1, self::IV_LENGTH);
        $tag = substr($binaryPayload, 1 + self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($binaryPayload, $minLength);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException('Failed to decrypt or authenticate PII payload.');
        }

        return $plaintext;
    }

    /**
     * Deterministic keyed HMAC-SHA256 hex digest (64 chars) for UNIQUE / lookup columns.
     */
    public function hash(string $plaintext, bool $stripNonAlphanumeric = true): string
    {
        $pepper = $this->resolveKey('hris.pii.hash_pepper', 'PII_HASH_PEPPER');
        $normalized = $stripNonAlphanumeric
            ? strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($plaintext)))
            : trim($plaintext);

        return hash_hmac('sha256', $normalized, $pepper);
    }

    /**
     * Extract up to the last 4 visible characters for masked UI display (CHAR(4)).
     */
    public function last4(string $plaintext): string
    {
        $cleaned = (string) preg_replace('/[^A-Za-z0-9]/', '', trim($plaintext));

        return substr($cleaned, -4);
    }

    /**
     * Format masked display value using last4.
     */
    public function mask(?string $last4): ?string
    {
        if ($last4 === null || $last4 === '') {
            return null;
        }

        return '••••'.$last4;
    }

    /**
     * Pack a plaintext PII string into encrypted binary, HMAC hash, and last4.
     *
     * @return array{encrypted: string, hash: string, last4: string}
     */
    public function pack(string $plaintext): array
    {
        return [
            'encrypted' => $this->encrypt($plaintext),
            'hash' => $this->hash($plaintext),
            'last4' => $this->last4($plaintext),
        ];
    }

    private function resolveKey(string $configKey, string $envName): string
    {
        $raw = (string) config($configKey, '');

        if ($raw === '') {
            throw new RuntimeException("Missing {$envName} configuration for PII cryptography.");
        }

        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if ($decoded === false) {
                throw new RuntimeException("Invalid base64 encoding in {$envName}.");
            }
            $raw = $decoded;
        }

        if (strlen($raw) !== 32) {
            throw new RuntimeException("{$envName} must be exactly 32 bytes (256-bit).");
        }

        return $raw;
    }
}
