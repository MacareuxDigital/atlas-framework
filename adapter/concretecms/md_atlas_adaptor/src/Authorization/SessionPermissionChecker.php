<?php

namespace Macareux\AtlasAdaptor\Authorization;

use Concrete\Core\Entity\Express\Entry;
use Concrete\Core\Page\Page;
use Concrete\Core\Permission\Access\Access;
use Concrete\Core\Permission\Access\Entity\Entity;
use Concrete\Core\Permission\Access\Entity\GroupEntity;
use Concrete\Core\Permission\Key\ExpressEntryKey;
use Concrete\Core\Permission\Key\PageKey;
use Concrete\Core\User\Group\GroupRepository;
use Concrete\Core\User\User;
use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;

class SessionPermissionChecker
{
    /** @var GroupRepository */
    protected $groupRepository;

    public function __construct(GroupRepository $groupRepository)
    {
        $this->groupRepository = $groupRepository;
    }

    public function canViewPage(Page $page, AssistantSessionRecord $session): bool
    {
        if ($session->getUserId() < 1) {
            return $this->canGuestViewPage($page);
        }

        $user = User::getByUserID($session->getUserId());
        if (!$user instanceof User) {
            return false;
        }

        return $this->canUserViewPage($page, $user);
    }

    public function canGuestViewPage(Page $page): bool
    {
        return $this->canGroupViewPage($page, GUEST_GROUP_ID);
    }

    public function canViewPageAsGroupMember(Page $page, string $groupHandle): bool
    {
        $groupHandle = trim($groupHandle);
        if ($groupHandle === '') {
            return false;
        }

        $group = $this->groupRepository->getGroupByName($groupHandle);
        if (!$group) {
            return false;
        }

        return $this->canGroupViewPage($page, (int) $group->getGroupID());
    }

    public function canViewExpressEntry(Entry $entry, AssistantSessionRecord $session): bool
    {
        if ($session->getUserId() < 1) {
            return $this->canGuestViewExpressEntry($entry);
        }

        $user = User::getByUserID($session->getUserId());
        if (!$user instanceof User) {
            return false;
        }

        return $this->canUserViewExpressEntry($entry, $user);
    }

    public function canGuestViewExpressEntry(Entry $entry): bool
    {
        return $this->canGroupViewExpressEntry($entry, GUEST_GROUP_ID);
    }

    public function canViewExpressEntryAsGroupMember(Entry $entry, string $groupHandle): bool
    {
        $groupHandle = trim($groupHandle);
        if ($groupHandle === '') {
            return false;
        }

        $group = $this->groupRepository->getGroupByName($groupHandle);
        if (!$group) {
            return false;
        }

        return $this->canGroupViewExpressEntry($entry, (int) $group->getGroupID());
    }

    protected function canUserViewPage(Page $page, User $user): bool
    {
        $pa = $this->getViewPagePermissionAccess($page);
        if (!$pa) {
            return false;
        }

        if ($user->isSuperUser()) {
            return true;
        }

        return $pa->validateAccessEntities(Entity::getForUser($user));
    }

    protected function canGroupViewPage(Page $page, int $groupId): bool
    {
        $pa = $this->getViewPagePermissionAccess($page);
        if (!$pa) {
            return false;
        }

        $group = $this->groupRepository->getGroupById($groupId);
        if (!$group) {
            return false;
        }

        $entity = GroupEntity::getOrCreate($group);

        return $pa->validateAccessEntities([$entity]);
    }

    protected function canUserViewExpressEntry(Entry $entry, User $user): bool
    {
        $pa = $this->getViewExpressEntryPermissionAccess($entry);
        if (!$pa) {
            return false;
        }

        if ($user->isSuperUser()) {
            return true;
        }

        return $pa->validateAccessEntities(Entity::getForUser($user));
    }

    protected function canGroupViewExpressEntry(Entry $entry, int $groupId): bool
    {
        $pa = $this->getViewExpressEntryPermissionAccess($entry);
        if (!$pa) {
            return false;
        }

        $group = $this->groupRepository->getGroupById($groupId);
        if (!$group) {
            return false;
        }

        $entity = GroupEntity::getOrCreate($group);

        return $pa->validateAccessEntities([$entity]);
    }

    protected function getViewPagePermissionAccess(Page $page): ?Access
    {
        $pk = PageKey::getByHandle('view_page');
        if (!$pk) {
            return null;
        }

        $pk->setPermissionObject($page);

        return $pk->getPermissionAccessObject();
    }

    protected function getViewExpressEntryPermissionAccess(Entry $entry): ?Access
    {
        $pk = ExpressEntryKey::getByHandle('view_express_entry');
        if (!$pk) {
            return null;
        }

        $pk->setPermissionObject($entry);

        return $pk->getPermissionAccessObject();
    }
}
