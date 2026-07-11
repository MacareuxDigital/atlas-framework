<?php

namespace Macareux\AtlasAdaptor\Security;

use Concrete\Core\Application\Application;

class CaptchaValidator
{
    /** @var Application */
    protected $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function validate(array $requestData): bool
    {
        if (!$this->app->make('helper/validation/captcha')->check()) {
            return false;
        }

        return true;
    }
}
