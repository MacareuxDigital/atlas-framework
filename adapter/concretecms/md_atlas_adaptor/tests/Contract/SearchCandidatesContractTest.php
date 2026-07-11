<?php

use Macareux\AtlasAdaptor\API\RequestValidator;
use Macareux\AtlasAdaptor\API\ResponseFactory;
use Macareux\AtlasAdaptor\Tests\Mock\MockAssistantAdapter;
use Macareux\AtlasAdaptor\Tests\Support\RequestValidatorFactory;

test('response factory emits search unavailable details', function () {
    $factory = new ResponseFactory();
    $response = $factory->searchUnavailable([
        'reason' => 'timeout',
        'phase' => 'overview_results',
        'mode' => 'overview',
        'elapsedMs' => 5120,
        'timeoutMs' => 5000,
    ]);
    $data = json_decode($response->getContent(), true);

    expect($response->getStatusCode())->toBe(503);
    expect($data['error']['code'])->toBe('SEARCH_UNAVAILABLE');
    expect($data['error']['details']['reason'])->toBe('timeout');
    expect($data['error']['details']['phase'])->toBe('overview_results');
});

test('search unavailable exception carries structured details', function () {
    $exception = new \Macareux\AtlasAdaptor\Candidate\SearchUnavailableException(
        \Macareux\AtlasAdaptor\Candidate\SearchUnavailableException::REASON_INTERNAL,
        [
            'mode' => 'overview',
            'phase' => 'overview_count',
            'error' => 'RuntimeException',
            'message' => 'Example failure',
        ]
    );

    expect($exception->getMessage())->toBe('SEARCH_UNAVAILABLE');
    expect($exception->getDetails()['reason'])->toBe('internal_error');
    expect($exception->getDetails()['phase'])->toBe('overview_count');
});

test('response factory emits spec error codes', function () {
    $factory = new ResponseFactory();

    $response = $factory->invalidSession();
    $data = json_decode($response->getContent(), true);

    expect($response->getStatusCode())->toBe(401);
    expect($data['error']['code'])->toBe('INVALID_SESSION');
});

test('response factory emits candidate id error codes', function () {
    $factory = new ResponseFactory();

    $invalid = json_decode($factory->invalidCandidateIds()->getContent(), true);
    expect($invalid['error']['code'])->toBe('INVALID_CANDIDATE_IDS');

    $tooMany = json_decode($factory->tooManyCandidateIds(10)->getContent(), true);
    expect($tooMany['error']['code'])->toBe('TOO_MANY_CANDIDATE_IDS');
    expect($tooMany['error']['details']['max'])->toBe(10);
});

test('request validator rejects empty search terms', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchTerms([]);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('INVALID_SEARCH_TERMS');
});

test('request validator rejects too many search terms', function () {
    $validator = RequestValidatorFactory::make();
    $terms = array_fill(0, 11, 'term');
    $result = $validator->validateSearchTerms($terms);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('TOO_MANY_SEARCH_TERMS');
    expect($result['details']['max'])->toBe(10);
});

test('request validator rejects long search term', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchTerms([str_repeat('a', 101)]);

    expect($result['valid'])->toBeFalse();
});

test('request validator rejects banned search terms when enabled', function () {
    $validator = RequestValidatorFactory::make([
        'bannedWordsEnabled' => true,
        'hasBannedWords' => true,
    ]);
    $result = $validator->validateSearchTerms(['workflow']);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('INVALID_SEARCH_TERMS');
});

test('request validator allows terms when banned words are disabled', function () {
    $validator = RequestValidatorFactory::make([
        'bannedWordsEnabled' => false,
        'hasBannedWords' => true,
    ]);
    $result = $validator->validateSearchTerms(['workflow']);

    expect($result['valid'])->toBeTrue();
});

test('request validator accepts overview search request', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchRequest([
        'searchTerms' => ['workflow'],
        'match' => 'and',
        'limit' => 15,
    ]);

    expect($result['valid'])->toBeTrue();
    expect($result['mode'])->toBe('overview');
    expect($result['match'])->toBe('and');
    expect($result['limit'])->toBe(15);
});

test('request validator rejects candidate ids in overview mode', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchRequest([
        'searchTerms' => ['workflow'],
        'candidateIds' => ['page-1'],
    ]);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('INVALID_CANDIDATE_IDS');
});

test('request validator requires candidate ids for detail mode', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchRequest([
        'mode' => 'detail',
    ]);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('INVALID_CANDIDATE_IDS');
});

test('request validator rejects invalid candidate id format', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchRequest([
        'mode' => 'detail',
        'candidateIds' => ['manual-001'],
    ]);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('INVALID_CANDIDATE_IDS');
});

test('request validator rejects too many candidate ids', function () {
    $validator = RequestValidatorFactory::make();
    $ids = [];
    for ($i = 1; $i <= 11; $i++) {
        $ids[] = 'page-' . $i;
    }

    $result = $validator->validateSearchRequest([
        'mode' => 'detail',
        'candidateIds' => $ids,
    ]);

    expect($result['valid'])->toBeFalse();
    expect($result['error'])->toBe('TOO_MANY_CANDIDATE_IDS');
});

test('request validator accepts detail search request', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchRequest([
        'mode' => 'detail',
        'candidateIds' => ['page-42', 'page-108'],
    ]);

    expect($result['valid'])->toBeTrue();
    expect($result['mode'])->toBe('detail');
    expect($result['candidateIds'])->toBe(['page-42', 'page-108']);
});

test('request validator accepts exact match mode', function () {
    $validator = RequestValidatorFactory::make();
    $result = $validator->validateSearchRequest([
        'searchTerms' => ['Advanced Workflow'],
        'match' => 'exact',
    ]);

    expect($result['valid'])->toBeTrue();
    expect($result['match'])->toBe('exact');
});

test('mock adapter exact match treats search terms as phrases', function () {
    $mock = new MockAssistantAdapter();

    $exact = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'searchTerms' => ['Approval Workflow'],
        'match' => 'exact',
    ]);

    expect($exact['body']['meta']['match'])->toBe('exact');
    expect(count($exact['body']['candidates']))->toBe(1);
    expect($exact['body']['candidates'][0]['title'])->toBe('Approval Workflow Configuration');

    $split = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'searchTerms' => ['Approval Workflow'],
        'match' => 'or',
    ]);

    expect(count($split['body']['candidates']))->toBe(2);
});

test('mock adapter returns session token', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->startSession();

    expect($result['status'])->toBe(200);
    expect($result['body']['assistantSessionToken'])->toBe(MockAssistantAdapter::TOKEN_VALID);
});

test('mock adapter overview omits content and includes meta', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'searchTerms' => ['approval'],
    ]);

    expect($result['body']['meta']['mode'])->toBe('overview');
    expect($result['body']['candidates'][0])->not->toHaveKey('content');
});

test('mock adapter hides restricted pages from anonymous sessions without group config', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'searchTerms' => ['approval'],
        'anonymous' => true,
    ]);

    expect(count($result['body']['candidates']))->toBe(1);
    expect($result['body']['candidates'][0]['accessLevel'])->toBe('public');
});

test('mock adapter returns restricted descriptions for anonymous detail fetch with group config', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'mode' => 'detail',
        'candidateIds' => ['page-002'],
        'anonymous' => true,
        'restrictedSearchGroupEnabled' => true,
    ]);

    expect($result['body']['meta']['mode'])->toBe('detail');
    expect($result['body']['candidates'][0]['accessLevel'])->toBe('restricted');
    expect($result['body']['candidates'][0]['answerPolicy'])->toBe('summary_only');
    expect($result['body']['candidates'][0]['content'])->toBe('Restricted overview description.');
});

test('mock adapter marks member-only pages as tenant for registered users in detail mode', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'mode' => 'detail',
        'candidateIds' => ['page-002'],
    ]);

    expect($result['body']['candidates'][0]['accessLevel'])->toBe('tenant');
    expect($result['body']['candidates'][0]['answerPolicy'])->toBe('full');
    expect($result['body']['candidates'][0]['content'])->toBe('Full member-only manual content.');
});

test('mock adapter returns expired session error', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_EXPIRED,
        'searchTerms' => ['workflow'],
    ]);

    expect($result['status'])->toBe(401);
    expect($result['body']['error']['code'])->toBe('SESSION_EXPIRED');
});

test('mock adapter rejects candidate ids in overview mode', function () {
    $mock = new MockAssistantAdapter();
    $result = $mock->searchCandidates([
        'assistantSessionToken' => MockAssistantAdapter::TOKEN_VALID,
        'searchTerms' => ['workflow'],
        'candidateIds' => ['page-1'],
    ]);

    expect($result['status'])->toBe(400);
    expect($result['body']['error']['code'])->toBe('INVALID_CANDIDATE_IDS');
});
