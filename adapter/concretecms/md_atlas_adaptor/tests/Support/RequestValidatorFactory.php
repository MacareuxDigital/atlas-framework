<?php

namespace Macareux\AtlasAdaptor\Tests\Support;

use Macareux\AtlasAdaptor\API\RequestValidator;

class RequestValidatorFactory
{
    /**
     * @param array{bannedWordsEnabled?: bool, hasBannedWords?: bool} $options
     */
    public static function make(array $options = []): RequestValidator
    {
        $bannedWordsEnabled = $options['bannedWordsEnabled'] ?? false;
        $hasBannedWords = $options['hasBannedWords'] ?? false;

        return new RequestValidator(
            static function () use ($bannedWordsEnabled): bool {
                return $bannedWordsEnabled;
            },
            static function (string $term) use ($hasBannedWords): bool {
                return $hasBannedWords;
            }
        );
    }
}
