<?php

namespace Macareux\AtlasAdaptor\Provider;

use Concrete\Core\Foundation\Service\Provider as ServiceProviderBase;
use Concrete\Core\Validation\BannedWord\Service as BannedWordService;
use Macareux\AtlasAdaptor\API\RequestValidator;
use Macareux\AtlasAdaptor\API\ResponseFactory;
use Macareux\AtlasAdaptor\Authorization\AccessLevelResolver;
use Macareux\AtlasAdaptor\Authorization\AnswerPolicyResolver;
use Macareux\AtlasAdaptor\Authorization\SessionPermissionChecker;
use Macareux\AtlasAdaptor\Candidate\CandidateBuilder;
use Macareux\AtlasAdaptor\Candidate\CandidateSearchService;
use Macareux\AtlasAdaptor\Candidate\ExpressEntryContentExtractor;
use Macareux\AtlasAdaptor\Candidate\ExpressSearchApplier;
use Macareux\AtlasAdaptor\Candidate\PageSearchApplier;
use Macareux\AtlasAdaptor\Candidate\SearchDebugLogger;
use Macareux\AtlasAdaptor\Candidate\SnippetExtractor;
use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Macareux\AtlasAdaptor\Config\HmacSecretProvider;
use Macareux\AtlasAdaptor\Feedback\FeedbackRepository;
use Macareux\AtlasAdaptor\Feedback\FeedbackService;
use Macareux\AtlasAdaptor\Security\CaptchaValidator;
use Macareux\AtlasAdaptor\Security\RateLimiter;
use Macareux\AtlasAdaptor\Security\ServiceAuthValidator;
use Macareux\AtlasAdaptor\Security\WidgetSessionValidator;
use Macareux\AtlasAdaptor\Session\AssistantSessionRepository;
use Macareux\AtlasAdaptor\Session\AssistantSessionService;
use Macareux\AtlasAdaptor\Session\AssistantSessionTokenFactory;

class ServiceProvider extends ServiceProviderBase
{
    public function register()
    {
        $this->app->singleton(AtlasConfig::class);
        $this->app->singleton(HmacSecretProvider::class, function ($app) {
            return $app->make(AtlasConfig::class);
        });
        $this->app->singleton(ResponseFactory::class);
        $this->app->singleton(RequestValidator::class, function ($app) {
            return new RequestValidator(
                static function () use ($app): bool {
                    return (bool) $app->make('config')->get('conversations.banned_words');
                },
                static function (string $term) use ($app): bool {
                    return $app->make(BannedWordService::class)->hasBannedWords($term);
                }
            );
        });
        $this->app->singleton(AssistantSessionRepository::class);
        $this->app->singleton(AssistantSessionTokenFactory::class);
        $this->app->singleton(AssistantSessionService::class);
        $this->app->singleton(SessionPermissionChecker::class);
        $this->app->singleton(AccessLevelResolver::class);
        $this->app->singleton(AnswerPolicyResolver::class);
        $this->app->singleton(SnippetExtractor::class);
        $this->app->singleton(PageSearchApplier::class);
        $this->app->singleton(ExpressSearchApplier::class);
        $this->app->singleton(ExpressEntryContentExtractor::class);
        $this->app->singleton(CandidateBuilder::class);
        $this->app->singleton(SearchDebugLogger::class);
        $this->app->singleton(CandidateSearchService::class);
        $this->app->singleton(CaptchaValidator::class);
        $this->app->singleton(RateLimiter::class);
        $this->app->singleton(WidgetSessionValidator::class);
        $this->app->singleton(ServiceAuthValidator::class);
        $this->app->singleton(FeedbackRepository::class);
        $this->app->singleton(FeedbackService::class);
    }
}
