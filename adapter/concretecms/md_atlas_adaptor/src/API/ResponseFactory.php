<?php

namespace Macareux\AtlasAdaptor\API;

use Symfony\Component\HttpFoundation\JsonResponse;

class ResponseFactory
{
    public function success(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    public function sessionStartResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function error(string $code, string $message, int $status, ?array $details = null): JsonResponse
    {
        $payload = [
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ];

        return new JsonResponse($payload, $status);
    }

    public function captchaFailed(): JsonResponse
    {
        return $this->error('CAPTCHA_FAILED', 'CAPTCHA verification failed.', 400);
    }

    public function invalidRequest(): JsonResponse
    {
        return $this->error('INVALID_REQUEST', 'The request is invalid.', 400);
    }

    public function forbiddenOrigin(): JsonResponse
    {
        return $this->error('FORBIDDEN_ORIGIN', 'The request origin is not allowed.', 403);
    }

    public function rateLimited(): JsonResponse
    {
        return $this->error('RATE_LIMITED', 'Too many requests.', 429);
    }

    public function sessionStartFailed(): JsonResponse
    {
        return $this->error('SESSION_START_FAILED', 'Unable to start assistant session.', 500);
    }

    public function invalidSession(): JsonResponse
    {
        return $this->error('INVALID_SESSION', 'The assistant session is invalid.', 401);
    }

    public function sessionExpired(): JsonResponse
    {
        return $this->error('SESSION_EXPIRED', 'The assistant session has expired.', 401);
    }

    public function invalidSearchTerms(): JsonResponse
    {
        return $this->error('INVALID_SEARCH_TERMS', 'Search terms are invalid.', 400);
    }

    public function tooManySearchTerms(int $max): JsonResponse
    {
        return $this->error('TOO_MANY_SEARCH_TERMS', 'Search term limit exceeded.', 400, ['max' => $max]);
    }

    public function invalidCandidateIds(): JsonResponse
    {
        return $this->error('INVALID_CANDIDATE_IDS', 'Candidate IDs are invalid.', 400);
    }

    public function tooManyCandidateIds(int $max): JsonResponse
    {
        return $this->error('TOO_MANY_CANDIDATE_IDS', 'Candidate ID limit exceeded.', 400, ['max' => $max]);
    }

    public function searchUnavailable(?array $details = null): JsonResponse
    {
        return $this->error('SEARCH_UNAVAILABLE', 'Search service unavailable.', 503, $details);
    }

    public function unauthorizedService(): JsonResponse
    {
        return $this->error('UNAUTHORIZED', 'Service authentication failed.', 401);
    }

    public function invalidFeedback(): JsonResponse
    {
        return $this->error('INVALID_FEEDBACK', 'Feedback payload is invalid.', 400);
    }
}
