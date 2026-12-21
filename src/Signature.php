<?php

declare(strict_types=1);

namespace Nosrac\HospitableWebhook;

final class Signature
{
    /** Pass the raw request body. Decoding and re-encoding the JSON changes the bytes and breaks the check. */
    public static function isValid(string $rawBody, ?string $signature, string $secret): bool
    {
        // An empty secret would let anyone sign a payload, so treat it as a failure.
        if ($secret === '' || $signature === null) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }
}
