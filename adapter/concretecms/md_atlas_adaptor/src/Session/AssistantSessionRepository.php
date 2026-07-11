<?php

namespace Macareux\AtlasAdaptor\Session;

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Application\Application;

class AssistantSessionRepository
{
    /** @var Application */
    protected $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function create(int $userId, string $ipAddress, \DateTimeInterface $expires): AssistantSessionRecord
    {
        $now = new \DateTimeImmutable();
        $connection = $this->getConnection();

        $connection->insert('MacareuxAtlasAssistantSessions', [
            'uID' => $userId,
            'customerID' => '',
            'ipAddress' => $ipAddress,
            'dateCreated' => $now->format('Y-m-d H:i:s'),
            'dateExpires' => $expires->format('Y-m-d H:i:s'),
            'isActive' => 1,
        ]);

        $sessionId = (int) $connection->lastInsertId();

        return new AssistantSessionRecord(
            $sessionId,
            $userId,
            '',
            $ipAddress,
            $now,
            $expires,
            true
        );
    }

    public function findById(int $sessionId): ?AssistantSessionRecord
    {
        $row = $this->getConnection()->fetchAssociative(
            'SELECT * FROM MacareuxAtlasAssistantSessions WHERE sessionID = ?',
            [$sessionId]
        );

        if (!$row) {
            return null;
        }

        return AssistantSessionRecord::fromRow($row);
    }

    public function countRecentByIp(string $ipAddress, int $windowSeconds): int
    {
        $since = (new \DateTimeImmutable())->modify(sprintf('-%d seconds', $windowSeconds));

        return (int) $this->getConnection()->fetchOne(
            'SELECT COUNT(sessionID) FROM MacareuxAtlasAssistantSessions WHERE ipAddress = ? AND dateCreated >= ?',
            [$ipAddress, $since->format('Y-m-d H:i:s')]
        );
    }

    public function purgeExpired(): int
    {
        return $this->getConnection()->executeStatement(
            'DELETE FROM MacareuxAtlasAssistantSessions WHERE dateExpires < ? OR isActive = 0',
            [(new \DateTimeImmutable())->format('Y-m-d H:i:s')]
        );
    }

    protected function getConnection(): Connection
    {
        return $this->app->make('database')->connection();
    }
}
