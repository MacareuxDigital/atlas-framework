<?php

namespace Macareux\AtlasAdaptor\Session;

class AssistantSessionRecord
{
    /** @var int */
    private $sessionId;

    /** @var int */
    private $userId;

    /** @var string */
    private $customerId;

    /** @var string */
    private $ipAddress;

    /** @var \DateTimeInterface */
    private $dateCreated;

    /** @var \DateTimeInterface */
    private $dateExpires;

    /** @var bool */
    private $isActive;

    public function __construct(
        int $sessionId,
        int $userId,
        string $customerId,
        string $ipAddress,
        \DateTimeInterface $dateCreated,
        \DateTimeInterface $dateExpires,
        bool $isActive
    ) {
        $this->sessionId = $sessionId;
        $this->userId = $userId;
        $this->customerId = $customerId;
        $this->ipAddress = $ipAddress;
        $this->dateCreated = $dateCreated;
        $this->dateExpires = $dateExpires;
        $this->isActive = $isActive;
    }

    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['sessionID'],
            (int) $row['uID'],
            (string) ($row['customerID'] ?? ''),
            (string) $row['ipAddress'],
            new \DateTimeImmutable($row['dateCreated']),
            new \DateTimeImmutable($row['dateExpires']),
            (bool) $row['isActive']
        );
    }

    public function getSessionId(): int
    {
        return $this->sessionId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getCustomerId(): string
    {
        return $this->customerId;
    }

    public function getIpAddress(): string
    {
        return $this->ipAddress;
    }

    public function getDateCreated(): \DateTimeInterface
    {
        return $this->dateCreated;
    }

    public function getDateExpires(): \DateTimeInterface
    {
        return $this->dateExpires;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function isExpired(): bool
    {
        return $this->dateExpires < new \DateTimeImmutable();
    }
}
