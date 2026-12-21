<?php

declare(strict_types=1);

namespace Nosrac\HospitableWebhook\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Nosrac\HospitableWebhook\ReceiveHospitableWebhook;
use Orchestra\Testbench\TestCase;

final class ReceiveHospitableWebhookTest extends TestCase
{
    private int $handled = 0;
    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.hospitable.webhook_secret' => 'secret', 'cache.default' => 'array']);

        Route::post('/webhooks/hospitable', function () {
            $this->handled++;

            return response('', $this->status);
        })->middleware(ReceiveHospitableWebhook::class);
    }

    public function test_a_signed_delivery_reaches_the_handler(): void
    {
        $this->deliver('A')->assertOk();
        $this->assertSame(1, $this->handled);
    }

    public function test_a_bad_signature_never_reaches_the_handler(): void
    {
        $this->deliver('A', signature: 'nope')->assertUnauthorized();
        $this->assertSame(0, $this->handled);
    }

    public function test_a_repeat_is_answered_without_running_the_handler_again(): void
    {
        $this->deliver('A')->assertOk();
        $this->deliver('A')->assertOk();
        $this->assertSame(1, $this->handled);
    }

    public function test_a_different_delivery_still_gets_through(): void
    {
        $this->deliver('A');
        $this->deliver('B');
        $this->assertSame(2, $this->handled);
    }

    public function test_a_failed_delivery_can_be_retried(): void
    {
        $this->status = 500;
        $this->deliver('A')->assertServerError();

        $this->status = 200;
        $this->deliver('A')->assertOk();
        $this->assertSame(2, $this->handled);
    }

    public function test_only_a_200_counts_as_received(): void
    {
        $this->status = 202;
        $this->deliver('A');
        $this->deliver('A');
        $this->assertSame(2, $this->handled);
    }

    public function test_events_added_later_are_passed_through(): void
    {
        $this->deliver('A', action: 'something.new')->assertOk();
        $this->assertSame(1, $this->handled);
    }

    private function deliver(string $id, string $action = 'reservation.changed', ?string $signature = null): TestResponse
    {
        $body = json_encode(['id' => $id, 'action' => $action, 'data' => []]);

        return $this->call('POST', '/webhooks/hospitable', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, 'secret'),
        ], content: $body);
    }
}
