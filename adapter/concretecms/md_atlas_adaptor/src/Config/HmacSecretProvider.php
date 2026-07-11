<?php

namespace Macareux\AtlasAdaptor\Config;

interface HmacSecretProvider
{
    public function getHmacSecret(): string;
}
