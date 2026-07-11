<?php

namespace Macareux\AtlasAdaptor\Command\Task\Controller;

use Concrete\Core\Command\Task\Controller\AbstractController;
use Concrete\Core\Command\Task\Input\InputInterface;
use Concrete\Core\Command\Task\Runner\ProcessTaskRunner;
use Concrete\Core\Command\Task\Runner\TaskRunnerInterface;
use Concrete\Core\Command\Task\TaskInterface;
use Macareux\AtlasAdaptor\Command\PurgeExpiredSessionsCommand;

class PurgeExpiredSessions extends AbstractController
{
    public function getName(): string
    {
        return t('Purge Expired Atlas Assistant Sessions');
    }

    public function getDescription(): string
    {
        return t('Removes expired assistant sessions from the Atlas adaptor database.');
    }

    public function getTaskRunner(TaskInterface $task, InputInterface $input): TaskRunnerInterface
    {
        return new ProcessTaskRunner(
            $task,
            new PurgeExpiredSessionsCommand(),
            $input,
            t('Purging expired Atlas assistant sessions...')
        );
    }
}
