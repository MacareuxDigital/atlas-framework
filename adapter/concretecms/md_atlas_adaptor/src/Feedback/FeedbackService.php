<?php

namespace Macareux\AtlasAdaptor\Feedback;

use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;

class FeedbackService
{
    /** @var FeedbackRepository */
    protected $repository;

    public function __construct(FeedbackRepository $repository)
    {
        $this->repository = $repository;
    }

    public function submit(AssistantSessionRecord $session, string $conversationId, int $rating, ?string $comment): void
    {
        $this->repository->create(
            $session->getSessionId(),
            $conversationId,
            $rating,
            $comment !== null && $comment !== '' ? $comment : null
        );
    }
}
