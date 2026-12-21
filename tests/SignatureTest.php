<?php

declare(strict_types=1);

namespace Nosrac\HospitableWebhook\Tests;

use Nosrac\HospitableWebhook\Signature;
use PHPUnit\Framework\TestCase;

final class SignatureTest extends TestCase
{
    // The worked example from https://developer.hospitable.com/docs/public-api-docs/webhooks-docs
    // The docs print the payload as {"foo": "bar"}, but their signature is for the version without the space.
    private const BODY = '{"foo":"bar"}';
    private const SECRET = '123456';
    private const SIGNATURE = 'cc99bf5947391ddb0d0d9866f5b9d3a68e8b273c5ac8f699b4ae2399a7433118';

    public function test_it_accepts_the_example_in_hospitables_docs(): void
    {
        $this->assertTrue(Signature::isValid(self::BODY, self::SIGNATURE, self::SECRET));
    }

    public function test_it_rejects_a_changed_body(): void
    {
        $this->assertFalse(Signature::isValid('{"foo": "bar"}', self::SIGNATURE, self::SECRET));
    }

    public function test_it_rejects_the_wrong_secret(): void
    {
        $this->assertFalse(Signature::isValid(self::BODY, self::SIGNATURE, '654321'));
    }

    public function test_it_rejects_a_missing_signature(): void
    {
        $this->assertFalse(Signature::isValid(self::BODY, null, self::SECRET));
    }

    public function test_it_rejects_everything_when_no_secret_is_set(): void
    {
        $this->assertFalse(Signature::isValid(self::BODY, hash_hmac('sha256', self::BODY, ''), ''));
    }
}
