<?php

namespace Macareux\AtlasAdaptor\Authorization;

use Concrete\Core\Entity\Express\Entry;
use Concrete\Core\Page\Page;
use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;

class AccessLevelResolver
{
    /** @var SessionPermissionChecker */
    protected $permissionChecker;

    /** @var AtlasConfig */
    protected $config;

    public function __construct(SessionPermissionChecker $permissionChecker, AtlasConfig $config)
    {
        $this->permissionChecker = $permissionChecker;
        $this->config = $config;
    }

    public function isEligibleForSearch(Page $page, AssistantSessionRecord $session): bool
    {
        if ($page->isExternalLink() || $page->isSystemPage() || $page->isAdminArea()) {
            return false;
        }

        if ($session->getUserId() > 0) {
            return $this->permissionChecker->canViewPage($page, $session);
        }

        if ($this->permissionChecker->canGuestViewPage($page)) {
            return true;
        }

        $groupHandle = $this->config->getGuestRestrictedSearchGroupHandle();
        if ($groupHandle === '') {
            return false;
        }

        return $this->permissionChecker->canViewPageAsGroupMember($page, $groupHandle);
    }

    public function isEligibleForExpressSearch(Entry $entry, AssistantSessionRecord $session): bool
    {
        $entity = $entry->getEntity();
        if (!$entity->isPublished()) {
            return false;
        }

        if (!in_array((string) $entity->getHandle(), $this->config->getSearchExpressEntities(), true)) {
            return false;
        }

        if ($session->getUserId() > 0) {
            return $this->permissionChecker->canViewExpressEntry($entry, $session);
        }

        if ($this->permissionChecker->canGuestViewExpressEntry($entry)) {
            return true;
        }

        $groupHandle = $this->config->getGuestRestrictedSearchGroupHandle();
        if ($groupHandle === '') {
            return false;
        }

        return $this->permissionChecker->canViewExpressEntryAsGroupMember($entry, $groupHandle);
    }

    public function resolveAccessLevel(Page $page, AssistantSessionRecord $session): string
    {
        if ($this->permissionChecker->canGuestViewPage($page)) {
            return 'public';
        }

        if ($session->getUserId() > 0) {
            return 'tenant';
        }

        return 'restricted';
    }

    public function resolveExpressAccessLevel(Entry $entry, AssistantSessionRecord $session): string
    {
        if ($this->permissionChecker->canGuestViewExpressEntry($entry)) {
            return 'public';
        }

        if ($session->getUserId() > 0) {
            return 'tenant';
        }

        return 'restricted';
    }

    public function describeIneligibility(Page $page, AssistantSessionRecord $session): string
    {
        if ($page->isExternalLink()) {
            return 'external_link';
        }

        if ($page->isSystemPage()) {
            return 'system_page';
        }

        if ($page->isAdminArea()) {
            return 'admin_area';
        }

        if ($session->getUserId() > 0) {
            return $this->permissionChecker->canViewPage($page, $session)
                ? 'eligible'
                : 'logged_in_user_cannot_view';
        }

        if ($this->permissionChecker->canGuestViewPage($page)) {
            return 'eligible';
        }

        if ($this->config->getGuestRestrictedSearchGroupHandle() === '') {
            return 'guest_cannot_view_no_restricted_group';
        }

        return 'guest_not_in_restricted_group';
    }

    public function describeExpressIneligibility(Entry $entry, AssistantSessionRecord $session): string
    {
        $entity = $entry->getEntity();
        if (!$entity->isPublished()) {
            return 'express_entity_unpublished';
        }

        if (!in_array((string) $entity->getHandle(), $this->config->getSearchExpressEntities(), true)) {
            return 'express_entity_out_of_scope';
        }

        if ($session->getUserId() > 0) {
            return $this->permissionChecker->canViewExpressEntry($entry, $session)
                ? 'eligible'
                : 'logged_in_user_cannot_view';
        }

        if ($this->permissionChecker->canGuestViewExpressEntry($entry)) {
            return 'eligible';
        }

        if ($this->config->getGuestRestrictedSearchGroupHandle() === '') {
            return 'guest_cannot_view_no_restricted_group';
        }

        return 'guest_not_in_restricted_group';
    }
}
