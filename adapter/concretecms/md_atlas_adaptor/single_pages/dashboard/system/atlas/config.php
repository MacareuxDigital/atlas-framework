<?php defined('C5_EXECUTE') or die('Access Denied.');

/** @var \Concrete\Core\Page\View\PageView $view */
/** @var string $hmac_secret */
/** @var int $session_ttl */
/** @var string $search_page_types */
/** @var int $search_root_page_id */
/** @var bool $captcha_required_anonymous */
/** @var int $rate_limit_session_start */
/** @var int $summary_max_length */
/** @var string $guest_restricted_search_group */
/** @var string $allowed_origins */
/** @var bool $search_debug */
/** @var array $groups */
/** @var array $recentFeedback */
?>

<form method="post" action="<?= h((string) $view->action('submit')) ?>">
    <?= $token->output('atlas_update_config') ?>

    <fieldset>
        <legend><?= t('General') ?></legend>
        <div class="form-group">
            <label class="form-label" for="hmac_secret"><?= t('HMAC Shared Secret') ?></label>
            <input class="form-control" type="text" name="hmac_secret" id="hmac_secret" value="<?= h($hmac_secret) ?>">
            <div class="form-text"><?= t('Leave unchanged to keep the current secret.') ?></div>
        </div>
        <div class="form-group">
            <label class="form-label" for="session_ttl"><?= t('Session TTL (seconds)') ?></label>
            <input class="form-control" type="number" name="session_ttl" id="session_ttl" value="<?= (int) $session_ttl ?>" min="60">
        </div>
    </fieldset>

    <fieldset class="mt-4">
        <legend><?= t('Search') ?></legend>
        <div class="form-group">
            <label class="form-label" for="search_page_types"><?= t('Search Page Types (comma-separated handles)') ?></label>
            <input class="form-control" type="text" name="search_page_types" id="search_page_types" value="<?= h($search_page_types) ?>">
            <div class="form-text"><?= t('Leave blank to search all page types.') ?></div>
        </div>
        <div class="form-group">
            <label class="form-label" for="search_express_entities"><?= t('Search Express Entities (comma-separated handles)') ?></label>
            <input class="form-control" type="text" name="search_express_entities" id="search_express_entities" value="<?= h($search_express_entities) ?>">
            <div class="form-text"><?= t('Express entity handles to include in assistant search (e.g. glossary, faq). Leave blank to search pages only.') ?></div>
        </div>
        <div class="form-group">
            <label class="form-label" for="search_root_page_id"><?= t('Search Root Page ID (optional)') ?></label>
            <input class="form-control" type="number" name="search_root_page_id" id="search_root_page_id" value="<?= (int) $search_root_page_id ?>" min="0">
        </div>
        <div class="form-group">
            <label class="form-label" for="summary_max_length"><?= t('Restricted Content Max Description Length') ?></label>
            <input class="form-control" type="number" name="summary_max_length" id="summary_max_length" value="<?= (int) $summary_max_length ?>" min="100">
            <div class="form-text"><?= t('For guest sessions, restricted pages return the page description only. This setting caps the maximum length (fallback: truncated page index content).') ?></div>
        </div>
        <div class="form-group">
            <label class="form-label" for="guest_restricted_search_group"><?= t('Guest Restricted Search Group') ?></label>
            <select class="form-select" name="guest_restricted_search_group" id="guest_restricted_search_group">
                <option value=""><?= t('None (public content only)') ?></option>
                <?php foreach ($groups as $group) { ?>
                    <option value="<?= h($group->getGroupName()) ?>" <?= $guest_restricted_search_group === $group->getGroupName() ? 'selected' : '' ?>>
                        <?= h($group->getGroupName()) ?>
                    </option>
                <?php } ?>
            </select>
            <div class="form-text"><?= t('When set, guest sessions may discover restricted pages viewable by this group. Those pages return description only and are marked restricted.') ?></div>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="search_debug" id="search_debug" value="1" <?= $search_debug ? 'checked' : '' ?>>
            <label class="form-check-label" for="search_debug"><?= t('Enable search debug logging') ?></label>
            <div class="form-text"><?= t('Logs diagnostic details to the application log and includes meta.debug in search responses. Disable in production after troubleshooting.') ?></div>
        </div>
    </fieldset>

    <fieldset class="mt-4">
        <legend><?= t('Security') ?></legend>
        <div class="form-group">
            <label class="form-label" for="allowed_origins"><?= t('Allowed Origins (comma-separated)') ?></label>
            <input class="form-control" type="text" name="allowed_origins" id="allowed_origins" value="<?= h($allowed_origins) ?>">
            <div class="form-text"><?= t('Origins permitted to call session/start, e.g. https://manual.example.com. The widget must send a matching Origin or Referer header.') ?></div>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="captcha_required_anonymous" id="captcha_required_anonymous" value="1" <?= $captcha_required_anonymous ? 'checked' : '' ?>>
            <label class="form-check-label" for="captcha_required_anonymous"><?= t('Require CAPTCHA for anonymous session start') ?></label>
        </div>
        <div class="form-group mt-3">
            <label class="form-label" for="rate_limit_session_start"><?= t('Session Start Rate Limit (per IP per hour)') ?></label>
            <input class="form-control" type="number" name="rate_limit_session_start" id="rate_limit_session_start" value="<?= (int) $rate_limit_session_start ?>" min="1">
        </div>
    </fieldset>

    <div class="ccm-dashboard-form-actions-wrapper">
        <div class="ccm-dashboard-form-actions">
            <button class="btn btn-primary float-end" type="submit"><?= t('Save') ?></button>
        </div>
    </div>
</form>

<?php if (!empty($recentFeedback)) { ?>
    <hr>
    <h3><?= t('Recent Feedback') ?></h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th><?= t('Date') ?></th>
                <th><?= t('Conversation') ?></th>
                <th><?= t('Rating') ?></th>
                <th><?= t('Comment') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($recentFeedback as $row) { ?>
                <tr>
                    <td><?= h($row['dateCreated']) ?></td>
                    <td><?= h($row['conversationId']) ?></td>
                    <td><?= (int) $row['rating'] ?></td>
                    <td><?= h((string) $row['comment']) ?></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
<?php } ?>
