<?php

namespace Macareux\AtlasAdaptor\API\Controller;

use Concrete\Core\Api\ApiController;
use Concrete\Core\Error\UserMessageException;
use Macareux\AtlasAdaptor\API\ResponseFactory;
use Macareux\AtlasAdaptor\Security\WidgetSessionValidator;
use Macareux\AtlasAdaptor\Session\AssistantSessionService;
use Symfony\Component\HttpFoundation\JsonResponse;

class Session extends ApiController
{
    public function start(): JsonResponse
    {
        /** @var ResponseFactory $responses */
        $responses = $this->app->make(ResponseFactory::class);

        /** @var WidgetSessionValidator $widgetValidator */
        $widgetValidator = $this->app->make(WidgetSessionValidator::class);

        if (!$widgetValidator->isWidgetRequest($this->request)) {
            return $responses->sessionStartResponse($responses->invalidRequest());
        }

        if (!$widgetValidator->isAllowedOrigin($this->request)) {
            return $responses->sessionStartResponse($responses->forbiddenOrigin());
        }

        /** @var AssistantSessionService $sessionService */
        $sessionService = $this->app->make(AssistantSessionService::class);

        try {
            $payload = json_decode((string) $this->request->getContent(), true);
            $requestData = is_array($payload) ? $payload : [];

            $sessionToken = $sessionService->startSession(
                (string) $this->request->getClientIp(),
                $requestData
            );

            return $responses->sessionStartResponse($responses->success([
                'assistantSessionToken' => $sessionToken->getToken(),
            ]));
        } catch (UserMessageException $e) {
            switch ($e->getMessage()) {
                case 'CAPTCHA_FAILED':
                    return $responses->sessionStartResponse($responses->captchaFailed());
                case 'RATE_LIMITED':
                    return $responses->sessionStartResponse($responses->rateLimited());
                default:
                    return $responses->sessionStartResponse($responses->sessionStartFailed());
            }
        } catch (\Throwable $e) {
            return $responses->sessionStartResponse($responses->sessionStartFailed());
        }
    }
}
