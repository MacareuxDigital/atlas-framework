<?php

namespace Macareux\AtlasAdaptor\Command;

use Concrete\Core\Command\Task\Output\OutputAwareInterface;
use Concrete\Core\Command\Task\Output\OutputAwareTrait;
use Macareux\AtlasAdaptor\Session\AssistantSessionRepository;

class PurgeExpiredSessionsCommandHandler implements OutputAwareInterface
{
    use OutputAwareTrait;

    /** @var AssistantSessionRepository */
    protected $repository;

    public function __construct(AssistantSessionRepository $repository)
    {
        $this->repository = $repository;
    }

    public function __invoke(PurgeExpiredSessionsCommand $command): void
    {
        $count = $this->repository->purgeExpired();

        if ($this->output) {
            $this->output->write(t2(
                '%d expired Atlas assistant session removed.',
                '%d expired Atlas assistant sessions removed.',
                $count,
                number_format($count)
            ));
        }
    }
}
