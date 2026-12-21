# hospitable-webhook-php

Laravel middleware for receiving [Hospitable](https://hospitable.com) webhooks. It does two things:

- **Checks the signature.** Anything not signed with your secret gets a 401.
- **Skips repeats.** Hospitable retries a delivery up to 5 times with the same `id`. Once your handler has returned a 200, later copies are answered without running it again. A failed delivery isn't remembered, so its retry gets through.

It doesn't filter by `action`, so events Hospitable adds later still reach you.

This is unofficial. I'm not affiliated with Hospitable, and I've tested it against their docs, not live deliveries.

## Install

Needs PHP 8.2+ and Laravel 11, 12 or 13. It isn't on Packagist, so point Composer at this repo:

```
composer config repositories.hospitable-webhook vcs https://github.com/Nosrac/hospitable-webhook-php
composer require nosrac/hospitable-webhook-php:dev-main
```

Add your secret to `config/services.php`:

```php
'hospitable' => [
    'webhook_secret' => env('HOSPITABLE_WEBHOOK_SECRET'),
],
```

[Hospitable's webhook docs](https://developer.hospitable.com/docs/public-api-docs/webhooks-docs) say where to find yours.
Hospitable also recommends allowing only its IP range, `38.80.170.0/24`.

## Use

Put the route in `routes/api.php`, where there's no CSRF check (`php artisan install:api` creates the file if you don't have one). Queue the work and return a 200 right away:

```php
use App\Jobs\HandleHospitableEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Nosrac\HospitableWebhook\ReceiveHospitableWebhook;

Route::post('/webhooks/hospitable', function (Request $request) {
    HandleHospitableEvent::dispatch($request->json()->all());

    return response('', 200);
})->middleware(ReceiveHospitableWebhook::class);
```

`HandleHospitableEvent` is your own queued job, and there's one to start from below. Return exactly 200, because Hospitable retries anything else.

Repeats are remembered for a day in your default cache. Two copies arriving at the same moment can both get through, so jobs should still be safe to run twice.

## Examples

These are all in one queued job you can copy: [`examples/HandleHospitableEvent.php`](examples/HandleHospitableEvent.php).
`tell()` posts to Laravel's built-in Slack log channel, so set `LOG_SLACK_WEBHOOK_URL` in `.env` and keep `php artisan queue:work` running. Swap in a text or an email if you like.

**Hear about the broken AC before the review does**

```php
// "Broken AC" reaches you before the bad review does.
if (in_array('guest_issue_detected', $triggers) && ! empty($stay['issue_alert'])) {
    $this->tell("🚨 {$home}: {$stay['issue_alert']}");
}
```

> 🚨 Beach House: Broken AC

**Catch the surprise dog**

```php
// The guest added a dog to a no-pets booking.
$petsAllowed = $stay['properties'][0]['house_rules']['pets_allowed'] ?? null;
$pets = $stay['guests']['pet_count'] ?? 0;

if (in_array('guests_changed', $triggers) && $pets > 0 && $petsAllowed === false) {
    $this->tell("🐕 {$home}: {$pets} pet(s) on the booking, but pets aren't allowed");
}
```

> 🐕 Beach House: 1 pet(s) on the booking, but pets aren't allowed

**Tell the cleaner when checkout moves**

```php
// The date and the time have separate triggers. The cleaner cares about both.
if (array_intersect(['dates_changed', 'checkout_changed'], $triggers) && ! empty($stay['check_out'])) {
    $checkout = Carbon::parse($stay['check_out'])->format('D M j, g:i A');
    $this->tell("🧹 {$home}: checkout is now {$checkout}");
}
```

> 🧹 Beach House: checkout is now Sat Jan 5, 11:00 AM

**Find the cleaning problem hiding in a 5-star review**

```php
// A 5-star review can still have a 3 for cleanliness, and only the host sees it.
foreach ($review['private']['detailed_ratings'] ?? [] as $detail) {
    if ($detail['type'] === 'cleanliness' && $detail['rating'] < 5) {
        $comment = $detail['comment'] ?? 'no comment';
        $this->tell("🧽 {$review['property']['name']}: {$detail['rating']}/5 for cleanliness ({$comment})");
    }
}
```

> 🧽 Beach House: 3/5 for cleanliness (Hair in the shower)

### Break the AC yourself

You don't need a real guest to test this. Sign a fake delivery and send it to your local app:

```bash
SECRET='your-webhook-secret'
BODY='{"id":"test-1","action":"reservation.changed","triggers":["guest_issue_detected"],"data":{"issue_alert":"Broken AC","properties":[{"name":"Beach House"}]}}'
SIGNATURE=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/.* //')

curl -i http://localhost:8000/api/webhooks/hospitable \
  -H 'Content-Type: application/json' -H "Signature: $SIGNATURE" -d "$BODY"
```

The first reply is an empty 200, and the alert goes out when the queue runs. Send it twice and the second reply is `Already received`. Change one letter of the body without signing it again and you get a 401.

## Two things to watch for in Hospitable's docs

Both were there on December 21, 2026.

- **The signature example.** [The docs](https://developer.hospitable.com/docs/public-api-docs/webhooks-docs) show the payload as `{"foo": "bar"}`, but the signature beside it is for `{"foo":"bar"}`, without the space. If your own check fails on that example, that's why.
- **The IP range.** [The help article](https://help.hospitable.com/en/articles/10008203-webhooks-for-reservations-properties-messages-and-reviews) says `38.80.170.0/24` ends at `38.80.170.24`. A `/24` ends at `38.80.170.255`, so allow the whole range.

## Test

```
composer install
composer test
```
