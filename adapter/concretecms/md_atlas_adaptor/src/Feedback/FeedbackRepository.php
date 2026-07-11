<?php

namespace Macareux\AtlasAdaptor\Feedback;

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Application\Application;

class FeedbackRepository
{
    /** @var Application */
    protected $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function create(int $sessionId, string $conversationId, int $rating, ?string $comment): void
    {
        $this->getConnection()->insert('MacareuxAtlasFeedback', [
            'sessionID' => $sessionId,
            'conversationId' => $conversationId,
            'rating' => $rating,
            'comment' => $comment,
            'dateCreated' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRecent(int $limit = 100): array
    {
        $limit = max(1, min(1000, $limit));

        return $this->getConnection()->createQueryBuilder()
            ->select('*')
            ->from('MacareuxAtlasFeedback')
            ->orderBy('feedbackID', 'DESC')
            ->setMaxResults($limit)
            ->execute()
            ->fetchAllAssociative();
    }

    protected function getConnection(): Connection
    {
        return $this->app->make('database')->connection();
    }
}
