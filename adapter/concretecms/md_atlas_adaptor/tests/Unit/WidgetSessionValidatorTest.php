<?php

use Macareux\AtlasAdaptor\Security\WidgetSessionValidator;
use Macareux\AtlasAdaptor\Tests\Support\StubAtlasConfig;
use Symfony\Component\HttpFoundation\Request;

test('widget session validator requires X-Atlas-Widget header', function () {
    $validator = new WidgetSessionValidator(new StubAtlasConfig());

    $request = Request::create('/assistant/session/start', 'POST');
    expect($validator->isWidgetRequest($request))->toBeFalse();

    $request->headers->set('X-Atlas-Widget', '1');
    expect($validator->isWidgetRequest($request))->toBeTrue();

    $request->headers->set('X-Atlas-Widget', '0');
    expect($validator->isWidgetRequest($request))->toBeFalse();
});

test('widget session validator normalizes origin values', function () {
    $validator = new WidgetSessionValidator(new StubAtlasConfig());

    expect($validator->normalizeOrigin('https://Manual.Example.com/'))->toBe('https://manual.example.com');
    expect($validator->normalizeOrigin('https://manual.example.com:443'))->toBe('https://manual.example.com');
    expect($validator->normalizeOrigin('http://manual.example.com:8080'))->toBe('http://manual.example.com:8080');
});

test('widget session validator resolves origin from referer fallback', function () {
    $validator = new WidgetSessionValidator(new StubAtlasConfig());

    $request = Request::create('/assistant/session/start', 'POST');
    $request->headers->set('Referer', 'https://manual.example.com/manual/workflow');

    expect($validator->resolveRequestOrigin($request))->toBe('https://manual.example.com');
});

test('widget session validator rejects disallowed origin', function () {
    $validator = new WidgetSessionValidator(new StubAtlasConfig(['https://manual.example.com']));

    $request = Request::create('/assistant/session/start', 'POST');
    $request->headers->set('Origin', 'https://evil.example.com');
    expect($validator->isAllowedOrigin($request))->toBeFalse();

    $request->headers->set('Origin', 'https://manual.example.com');
    expect($validator->isAllowedOrigin($request))->toBeTrue();
});

test('widget session validator rejects empty allowlist', function () {
    $validator = new WidgetSessionValidator(new StubAtlasConfig([]));

    $request = Request::create('/assistant/session/start', 'POST');
    $request->headers->set('Origin', 'https://manual.example.com');
    expect($validator->isAllowedOrigin($request))->toBeFalse();
});
