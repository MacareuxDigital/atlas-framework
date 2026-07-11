<?php

use Macareux\AtlasAdaptor\Security\ServiceAuthValidator;
use Macareux\AtlasAdaptor\Tests\Support\StubHmacSecretProvider;
use Symfony\Component\HttpFoundation\Request;

test('service auth validator accepts valid signature', function () {
    $secret = 'service-auth-secret';
    $validator = new ServiceAuthValidator(new StubHmacSecretProvider($secret));
    $body = '{"assistantSessionToken":"abc","searchTerms":["workflow"]}';
    $timestamp = (string) time();
    $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

    $request = Request::create(
        '/ccm/md_atlas_adaptor/assistant/search-candidates',
        'POST',
        [],
        [],
        [],
        [
            'HTTP_X_ATLAS_TIMESTAMP' => $timestamp,
            'HTTP_X_ATLAS_SIGNATURE' => $signature,
        ],
        $body
    );

    expect($validator->validate($request))->toBeTrue();
});

test('service auth validator rejects stale timestamp', function () {
    $secret = 'service-auth-secret';
    $validator = new ServiceAuthValidator(new StubHmacSecretProvider($secret));
    $body = '{}';
    $timestamp = (string) (time() - 600);
    $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

    $request = Request::create(
        '/ccm/md_atlas_adaptor/assistant/search-candidates',
        'POST',
        [],
        [],
        [],
        [
            'HTTP_X_ATLAS_TIMESTAMP' => $timestamp,
            'HTTP_X_ATLAS_SIGNATURE' => $signature,
        ],
        $body
    );

    expect($validator->validate($request))->toBeFalse();
});
