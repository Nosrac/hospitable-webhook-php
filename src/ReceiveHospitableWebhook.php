<?php

declare(strict_types=1);

namespace Nosrac\HospitableWebhook;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware: rejects unsigned deliveries and answers repeats without running your handler again.
 */
final class ReceiveHospitableWebhook
{
    /** Hospitable's last retry comes a little over 7 hours after the first try. A day leaves room. */
    private const REMEMBER_SECONDS = 86400;

    public function __construct(private Cache $cache, private Config $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) $this->config->get('services.hospitable.webhook_secret');

        if (! Signature::isValid($request->getContent(), $request->header('Signature'), $secret)) {
            return new Response('Invalid signature', 401);
        }

        // Retries carry the same envelope id as the first try.
        $id = $request->json('id');
        $key = is_string($id) && $id !== '' ? "hospitable-webhook:{$id}" : null;

        if ($key !== null && $this->cache->has($key)) {
            return new Response('Already received', 200);
        }

        $response = $next($request);

        // Remember it only once it worked. Hospitable retries anything but a 200, and those retries must get through.
        if ($key !== null && $response->getStatusCode() === 200) {
            $this->cache->put($key, true, self::REMEMBER_SECONDS);
        }

        return $response;
    }
}
