<?php

use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;
use Macareux\AtlasAdaptor\Session\AssistantSessionTokenFactory;
use Macareux\AtlasAdaptor\Tests\Support\StubHmacSecretProvider;

test('session token factory creates and parses valid token', function () {
    $factory = new AssistantSessionTokenFactory(new StubHmacSecretProvider());

    $record = new AssistantSessionRecord(
        42,
        7,
        '',
        '127.0.0.1',
        new DateTimeImmutable('-1 minute'),
        new DateTimeImmutable('+30 minutes'),
        true
    );

    $token = $factory->create($record);
    $parsed = $factory->parse($token->getToken());

    expect($parsed)->not->toBeNull();
    expect($parsed['sessionId'])->toBe(42);
    expect($parsed['userId'])->toBe(7);
    expect($parsed['customerId'])->toBe('');
});

test('session token factory rejects tampered token', function () {
    $factory = new AssistantSessionTokenFactory(new StubHmacSecretProvider());

    expect($factory->parse('invalid.token.value'))->toBeNull();
});
