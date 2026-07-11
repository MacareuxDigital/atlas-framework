<?php

namespace Macareux\AtlasAdaptor\Security;

use Macareux\AtlasAdaptor\Config\HmacSecretProvider;
use Symfony\Component\HttpFoundation\Request;

class ServiceAuthValidator
{
    public const HEADER_TIMESTAMP = 'X-Atlas-Timestamp';
    public const HEADER_SIGNATURE = 'X-Atlas-Signature';
    public const MAX_SKEW_SECONDS = 300;

    /** @var HmacSecretProvider */
    protected $secretProvider;

    public function __construct(HmacSecretProvider $secretProvider)
    {
        $this->secretProvider = $secretProvider;
    }

    public function validate(Request $request): bool
    {
        $secret = $this->secretProvider->getHmacSecret();
        if ($secret === '') {
            return false;
        }

        $timestamp = $request->headers->get(self::HEADER_TIMESTAMP);
        $signature = $request->headers->get(self::HEADER_SIGNATURE);

        if (!is_string($timestamp) || !is_string($signature) || $timestamp === '' || $signature === '') {
            return false;
        }

        if (!ctype_digit($timestamp)) {
            return false;
        }

        $timestampInt = (int) $timestamp;
        if (abs(time() - $timestampInt) > self::MAX_SKEW_SECONDS) {
            return false;
        }

        $body = (string) $request->getContent();
        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        return hash_equals($expected, $signature);
    }
}
