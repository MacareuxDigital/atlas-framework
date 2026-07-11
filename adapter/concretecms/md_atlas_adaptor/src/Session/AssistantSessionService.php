<?php

namespace Macareux\AtlasAdaptor\Session;

use Concrete\Core\Error\UserMessageException;
use Concrete\Core\Application\Application;
use Concrete\Core\User\User;
use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Macareux\AtlasAdaptor\Security\CaptchaValidator;
use Macareux\AtlasAdaptor\Security\RateLimiter;

class AssistantSessionService
{
    /** @var Application */
    protected $app;

    /** @var AtlasConfig */
    protected $config;

    /** @var AssistantSessionRepository */
    protected $repository;

    /** @var AssistantSessionTokenFactory */
    protected $tokenFactory;

    /** @var CaptchaValidator */
    protected $captchaValidator;

    /** @var RateLimiter */
    protected $rateLimiter;

    public function __construct(
        Application $app,
        AtlasConfig $config,
        AssistantSessionRepository $repository,
        AssistantSessionTokenFactory $tokenFactory,
        CaptchaValidator $captchaValidator,
        RateLimiter $rateLimiter
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->repository = $repository;
        $this->tokenFactory = $tokenFactory;
        $this->captchaValidator = $captchaValidator;
        $this->rateLimiter = $rateLimiter;
    }

    /**
     * @throws UserMessageException with error code as message key
     */
    public function startSession(string $ipAddress, array $requestData): AssistantSessionToken
    {
        if (!$this->rateLimiter->allowSessionStart($ipAddress)) {
            throw new UserMessageException('RATE_LIMITED');
        }

        /** @var User $user */
        $user = $this->app->make(User::class);
        $userId = (int) $user->getUserID();

        if ($userId < 1 && $this->config->isCaptchaRequiredForAnonymous()) {
            if (!$this->captchaValidator->validate($requestData)) {
                throw new UserMessageException('CAPTCHA_FAILED');
            }
        }

        $expires = (new \DateTimeImmutable())->modify(sprintf('+%d seconds', $this->config->getSessionTtl()));

        $record = $this->repository->create($userId, $ipAddress, $expires);

        return $this->tokenFactory->create($record);
    }

    public function resolveSession(string $token): ?AssistantSessionRecord
    {
        $parsed = $this->tokenFactory->parse($token);
        if ($parsed === null) {
            return null;
        }

        if ($parsed['exp'] < time()) {
            return null;
        }

        $record = $this->repository->findById($parsed['sessionId']);
        if ($record === null || !$record->isActive()) {
            return null;
        }

        if ($record->isExpired()) {
            return null;
        }

        return $record;
    }

    public function isExpired(string $token): bool
    {
        $parsed = $this->tokenFactory->parse($token);

        return $parsed !== null && $parsed['exp'] < time();
    }
}
