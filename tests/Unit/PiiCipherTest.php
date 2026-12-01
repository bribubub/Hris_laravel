<?php

namespace Tests\Unit;

use App\Services\Security\PiiCipher;
use RuntimeException;
use Tests\TestCase;

class PiiCipherTest extends TestCase
{
    public function test_encrypt_decrypt_roundtrip_and_unique_iv(): void
    {
        $cipher = app(PiiCipher::class);
        $nik = '3174012345670001';

        $encryptedA = $cipher->encrypt($nik);
        $encryptedB = $cipher->encrypt($nik);

        $this->assertNotSame($encryptedA, $encryptedB);
        $this->assertLessThanOrEqual(512, strlen($encryptedA));
        $this->assertSame($nik, $cipher->decrypt($encryptedA));
        $this->assertSame($nik, $cipher->decrypt($encryptedB));
    }

    public function test_tampered_ciphertext_is_rejected(): void
    {
        $cipher = app(PiiCipher::class);
        $encrypted = $cipher->encrypt('3174012345670001');

        // Flip a bit in the ciphertext
        $tampered = $encrypted;
        $tampered[strlen($tampered) - 1] = chr(ord($tampered[strlen($tampered) - 1]) ^ 0xFF);

        $this->expectException(RuntimeException::class);
        $cipher->decrypt($tampered);
    }

    public function test_hash_normalizes_and_produces_64_char_hex_and_last4(): void
    {
        $cipher = app(PiiCipher::class);

        $packedFormatted = $cipher->pack('01.234.567.8-901.000');
        $packedPlain = $cipher->pack('012345678901000');

        $this->assertSame(64, strlen($packedFormatted['hash']));
        $this->assertSame($packedFormatted['hash'], $packedPlain['hash']);
        $this->assertSame('1000', $packedFormatted['last4']);
        $this->assertSame('••••1000', $cipher->mask($packedFormatted['last4']));
    }
}
