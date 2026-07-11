<?php

namespace Macareux\AtlasAdaptor\API\Controller;

use Concrete\Core\Api\ApiController;
use Macareux\AtlasAdaptor\API\RequestValidator;
use Macareux\AtlasAdaptor\API\ResponseFactory;
use Macareux\AtlasAdaptor\Feedback\FeedbackService;
use Macareux\AtlasAdaptor\Security\ServiceAuthValidator;
use Macareux\AtlasAdaptor\Session\AssistantSessionService;
use Symfony\Component\HttpFoundation\JsonResponse;

class Feedback extends ApiController
{
    public function submit(): JsonResponse
    {
        /** @var ResponseFactory $responses */
        $responses = $this->app->make(ResponseFactory::class);

        /** @var ServiceAuthValidator $authValidator */
        $authValidator = $this->app->make(ServiceAuthValidator::class);
        if (!$authValidator->validate($this->request)) {
            return $responses->unauthorizedService();
        }

        $payload = json_decode((string) $this->request->getContent(), true);
        if (!is_array($payload)) {
            return $responses->invalidFeedback();
        }

        $token = (string) ($payload['assistantSessionToken'] ?? '');
        if ($token === '') {
            return $responses->invalidSession();
        }

        /** @var AssistantSessionService $sessionService */
        $sessionService = $this->app->make(AssistantSessionService::class);

        if ($sessionService->isExpired($token)) {
            return $responses->sessionExpired();
        }

        $session = $sessionService->resolveSession($token);
        if ($session === null) {
            return $responses->invalidSession();
        }

        /** @var RequestValidator $validator */
        $validator = $this->app->make(RequestValidator::class);
        $feedbackValidation = $validator->validateFeedback(
            $payload['rating'] ?? null,
            $payload['conversationId'] ?? null
        );

        if (!$feedbackValidation['valid']) {
            return $responses->invalidFeedback();
        }

        $comment = isset($payload['comment']) ? (string) $payload['comment'] : null;

        /** @var FeedbackService $feedbackService */
        $feedbackService = $this->app->make(FeedbackService::class);
        $feedbackService->submit(
            $session,
            (string) $payload['conversationId'],
            (int) $feedbackValidation['rating'],
            $comment
        );

        return $responses->success(['success' => true]);
    }
}
