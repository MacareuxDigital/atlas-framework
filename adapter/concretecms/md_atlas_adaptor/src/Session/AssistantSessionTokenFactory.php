<?php

namespace Macareux\AtlasAdaptor\Session;

use Macareux\AtlasAdaptor\Config\HmacSecretProvider;

class AssistantSessionTokenFactory
{
    /** @var HmacSecretProvider */
    protected $config;

    public function __construct(HmacSecretProvider $config)
    {
        $this->config = $config;
    }

    public function create(AssistantSessionRecord $record): AssistantSessionToken
    {
        $payload = [
            'sid' => $record->getSessionId(),
            'uid' => $record->getUserId(),
            'cid' => $record->getCustomerId(),
            'iat' => $record->getDateCreated()->getTimestamp(),
            'exp' => $record->getDateExpires()->getTimestamp(),
        ];

        $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR);
        $payloadEncoded = $this->base64UrlEncode($payloadJson);
        $signature = hash_hmac('sha256', $payloadEncoded, $this->config->getHmacSecret(), true);
        $signatureEncoded = $this->base64UrlEncode($signature);

        return new AssistantSessionToken($payloadEncoded . '.' . $signatureEncoded, $record->getSessionId());
    }

    /**
     * @return array{sessionId: int, userId: int, customerId: string, exp: int}|null
     */
    public function parse(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadEncoded, $signatureEncoded] = $parts;
        $expectedSignature = hash_hmac('sha256', $payloadEncoded, $this->config->getHmacSecret(), true);
        $providedSignature = $this->base64UrlDecode($signatureEncoded);

        if ($providedSignature === false || !hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $payloadJson = $this->base64UrlDecode($payloadEncoded);
        if ($payloadJson === false) {
            return null;
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload) || !isset($payload['sid'], $payload['uid'], $payload['exp'])) {
            return null;
        }

        return [
            'sessionId' => (int) $payload['sid'],
            'userId' => (int) $payload['uid'],
            'customerId' => (string) ($payload['cid'] ?? ''),
            'exp' => (int) $payload['exp'],
        ];
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @return string|false
     */
    protected function base64UrlDecode(string $data)
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
