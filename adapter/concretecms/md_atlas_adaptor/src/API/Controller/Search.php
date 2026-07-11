<?php

namespace Macareux\AtlasAdaptor\API\Controller;

use Concrete\Core\Api\ApiController;
use Macareux\AtlasAdaptor\API\RequestValidator;
use Macareux\AtlasAdaptor\API\ResponseFactory;
use Macareux\AtlasAdaptor\Candidate\CandidateSearchService;
use Macareux\AtlasAdaptor\Candidate\SearchDebugLogger;
use Macareux\AtlasAdaptor\Candidate\SearchUnavailableException;
use Macareux\AtlasAdaptor\Security\ServiceAuthValidator;
use Macareux\AtlasAdaptor\Session\AssistantSessionService;
use Symfony\Component\HttpFoundation\JsonResponse;

class Search extends ApiController
{
    public function candidates(): JsonResponse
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
            return $responses->invalidSearchTerms();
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
        $validation = $validator->validateSearchRequest($payload);
        if (!$validation['valid']) {
            return $this->validationErrorResponse($responses, $validation);
        }

        /** @var CandidateSearchService $searchService */
        $searchService = $this->app->make(CandidateSearchService::class);

        /** @var SearchDebugLogger $debugLogger */
        $debugLogger = $this->app->make(SearchDebugLogger::class);
        if ($debugLogger->isEnabled() && $validation['mode'] === RequestValidator::MODE_OVERVIEW) {
            $debugLogger->log('search request received', [
                'searchTerms' => $validation['searchTerms'],
                'match' => $validation['match'],
                'limit' => $validation['limit'],
            ]);
        }

        try {
            if ($validation['mode'] === RequestValidator::MODE_DETAIL) {
                $result = $searchService->fetchDetail($session, $validation['candidateIds']);
            } else {
                $result = $searchService->searchOverview(
                    $session,
                    $validation['searchTerms'],
                    $validation['limit'],
                    $validation['match']
                );
            }

            return $responses->success($result);
        } catch (SearchUnavailableException $e) {
            $this->logSearchFailure($e);

            return $responses->searchUnavailable($e->getDetails());
        } catch (\Throwable $e) {
            $details = [
                'reason' => SearchUnavailableException::REASON_INTERNAL,
                'phase' => 'search',
                'error' => get_class($e),
                'message' => $e->getMessage(),
            ];
            $this->logSearchFailure($e, $details);

            return $responses->searchUnavailable($details);
        }
    }

    /**
     * @param array<string, mixed>|null $details
     */
    protected function logSearchFailure(\Throwable $e, ?array $details = null): void
    {
        try {
            $logger = $this->app->make('log/applications/events');
            $context = $details ?? ($e instanceof SearchUnavailableException ? $e->getDetails() : []);
            $logger->error('Atlas search unavailable: ' . $e->getMessage(), $context);
        } catch (\Throwable $ignored) {
            // Logging must not break the error response.
        }
    }

    /**
     * @param array{valid: bool, error: ?string, details: ?array} $validation
     */
    protected function validationErrorResponse(ResponseFactory $responses, array $validation): JsonResponse
    {
        switch ($validation['error']) {
            case 'TOO_MANY_SEARCH_TERMS':
                return $responses->tooManySearchTerms(RequestValidator::MAX_SEARCH_TERMS);
            case 'TOO_MANY_CANDIDATE_IDS':
                return $responses->tooManyCandidateIds(RequestValidator::MAX_CANDIDATE_IDS);
            case 'INVALID_CANDIDATE_IDS':
                return $responses->invalidCandidateIds();
            case 'INVALID_SEARCH_TERMS':
            default:
                return $responses->invalidSearchTerms();
        }
    }
}
