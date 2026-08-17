<?php

namespace Macareux\AtlasAdaptor\Authorization;

use Concrete\Core\Entity\Express\Entry;
use Concrete\Core\Page\Page;
use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;

class AnswerPolicyResolver
{
    /** @var SessionPermissionChecker */
    protected $permissionChecker;

    public function __construct(SessionPermissionChecker $permissionChecker)
    {
        $this->permissionChecker = $permissionChecker;
    }

    public function resolve(Page $page, AssistantSessionRecord $session, string $accessLevel): string
    {
        if ($session->getUserId() > 0) {
            return 'full';
        }

        if ($this->permissionChecker->canGuestViewPage($page)) {
            return 'full';
        }

        return 'summary_only';
    }

    public function resolveExpress(Entry $entry, AssistantSessionRecord $session, string $accessLevel): string
    {
        if ($session->getUserId() > 0) {
            return 'full';
        }

        if ($this->permissionChecker->canGuestViewExpressEntry($entry)) {
            return 'full';
        }

        return 'summary_only';
    }
}
