<?php

namespace Tests\Unit\Services;

use App\Services\RefreshTokenHasher;
use Tests\TestCase;

class RefreshTokenHasherTest extends TestCase
{
    public function test_same_input_produces_same_output(): void
    {
        $hasher = new RefreshTokenHasher;

        $result1 = $hasher->hash('same-raw-token');
        $result2 = $hasher->hash('same-raw-token');

        $this->assertSame($result1, $result2);
    }

    public function test_output_is_64_character_hex_string(): void
    {
        $hasher = new RefreshTokenHasher;

        $result = $hasher->hash('some-raw-token');

        $this->assertSame(64, strlen($result));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $result);
    }

    public function test_different_input_produces_different_output(): void
    {
        $hasher = new RefreshTokenHasher;

        $result1 = $hasher->hash('raw-token-a');
        $result2 = $hasher->hash('raw-token-b');

        $this->assertNotSame($result1, $result2);
    }
}
