<?php

namespace Macareux\AtlasAdaptor\Security;

use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Symfony\Component\HttpFoundation\Request;

class WidgetSessionValidator
{
    public const HEADER_WIDGET = 'X-Atlas-Widget';
    public const WIDGET_VALUE = '1';

    /** @var AtlasConfig */
    protected $config;

    public function __construct(AtlasConfig $config)
    {
        $this->config = $config;
    }

    public function isWidgetRequest(Request $request): bool
    {
        return $request->headers->get(self::HEADER_WIDGET) === self::WIDGET_VALUE;
    }

    public function isAllowedOrigin(Request $request): bool
    {
        $allowedOrigins = $this->config->getAllowedOrigins();
        if ($allowedOrigins === []) {
            return false;
        }

        $normalizedAllowed = [];
        foreach ($allowedOrigins as $origin) {
            $normalized = $this->normalizeOrigin($origin);
            if ($normalized !== null) {
                $normalizedAllowed[] = $normalized;
            }
        }

        if ($normalizedAllowed === []) {
            return false;
        }

        $requestOrigin = $this->resolveRequestOrigin($request);
        if ($requestOrigin === null) {
            return false;
        }

        return in_array($requestOrigin, $normalizedAllowed, true);
    }

    public function resolveRequestOrigin(Request $request): ?string
    {
        $origin = $request->headers->get('Origin');
        if (is_string($origin) && $origin !== '') {
            return $this->normalizeOrigin($origin);
        }

        $referer = $request->headers->get('Referer');
        if (!is_string($referer) || $referer === '') {
            return null;
        }

        $parts = parse_url($referer);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        return $this->buildOrigin((string) $parts['scheme'], (string) $parts['host'], $port);
    }

    public function normalizeOrigin(string $origin): ?string
    {
        $origin = trim($origin);
        if ($origin === '') {
            return null;
        }

        $parts = parse_url($origin);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        return $this->buildOrigin((string) $parts['scheme'], (string) $parts['host'], $port);
    }

    protected function buildOrigin(string $scheme, string $host, ?int $port): string
    {
        $scheme = strtolower($scheme);
        $host = strtolower($host);
        $origin = $scheme . '://' . $host;

        if ($port !== null && !$this->isDefaultPort($scheme, $port)) {
            $origin .= ':' . $port;
        }

        return $origin;
    }

    protected function isDefaultPort(string $scheme, int $port): bool
    {
        return ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
    }
}
