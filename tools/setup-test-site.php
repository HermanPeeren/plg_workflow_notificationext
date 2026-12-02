<?php

/**
 * Set up the development site for the site checks and the Cypress specs.
 *
 *   php tools/setup-test-site.php            # ./joomla
 *   php tools/setup-test-site.php ../site
 *
 * Creates, once (it is safe to run again, and resets the options and the plugin):
 *
 * - workflows switched on for articles; core's Workflow - Notification plugin off, this
 *   plugin on, working in every workflow except "Silent [test]";
 * - a test language nl-NL for the administrator, with only this plugin's message strings
 *   (to see that a receiver gets the notification in their own language);
 * - the user group "Reviewers [test]" and the users (all "[test]", no usable password):
 *     Mia (Administrator, Reviewer, administrator language nl-NL), Lars (Administrator, Reviewer,
 *     inbox locked), Bob (Administrator, Reviewer, blocked), Nina (Administrator, Reviewer, no email
 *     address), Ed (Administrator: core's private messages are for Administrators), Alice (Author: no administrator access);
 * - the workflow "Notify [test]": Draft → Review → Published, with the transitions
 *     Submit (private messages to the Reviewers and the author, with an extra text),
 *     Publish (private message and email to Ed, the author and the last modifier),
 *     Back to Draft (email to the author and the current user);
 * - the workflow "Silent [test]" with one transition "Silent Submit [test]" that would
 *   notify the Reviewers in both ways, but the plugin excludes that workflow;
 * - the categories "Notify [test]" and "Silent [test]", each using its workflow.
 *
 * Prints the IDs as JSON. Only for a development site: it writes to the database directly.
 */

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Category;
use Joomla\CMS\Table\Usergroup;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

$site = realpath($argv[1] ?? \dirname(__DIR__) . '/joomla');

if ($site === false || !is_file($site . '/configuration.php')) {
    fwrite(STDERR, "No Joomla site there.\n");
    exit(1);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $site);

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

Factory::$application = $container->get(\Joomla\Console\Application::class);

/** @var DatabaseInterface $db */
$db  = $container->get(DatabaseInterface::class);
$now = Factory::getDate()->toSql();

/**
 * The ID of the row with this value in this column, or 0.
 *
 * @param  array<string, int>  $where
 */
$find = static function (string $table, string $value, array $where = [], string $column = 'title') use ($db): int {
    $query = $db->createQuery()
        ->select($db->quoteName('id'))
        ->from($db->quoteName($table))
        ->where($db->quoteName($column) . ' = :value')
        ->bind(':value', $value);

    foreach ($where as $name => $id) {
        $query->where($db->quoteName($name) . ' = ' . (int) $id);
    }

    return (int) $db->setQuery($query)->loadResult();
};

/**
 * @param  array<string, mixed>  $row
 */
$insert = static function (string $table, array $row) use ($db): int {
    $object = (object) $row;

    $db->insertObject($table, $object, 'id');

    return (int) $db->insertid();
};

/**
 * @param  array<string, mixed>  $row
 */
$update = static function (string $table, array $row, string $key) use ($db): void {
    $object = (object) $row;

    $db->updateObject($table, $object, $key);
};

/**
 * @param  array<string, mixed>  $row
 */
$add = static function (string $table, array $row) use ($db): void {
    $object = (object) $row;

    $db->insertObject($table, $object);
};

$execute = static function (string $sql) use ($db): void {
    $db->setQuery($sql)->execute();
};

// Workflows on for articles.
$query = $db->createQuery()
    ->select($db->quoteName(['extension_id', 'params']))
    ->from($db->quoteName('#__extensions'))
    ->where($db->quoteName('element') . ' = ' . $db->quote('com_content'))
    ->where($db->quoteName('type') . ' = ' . $db->quote('component'));
$content = $db->setQuery($query)->loadObject();
$params  = new Registry($content->params);
$params->set('workflow_enabled', 1);
$update('#__extensions', ['extension_id' => $content->extension_id, 'params' => $params->toString()], 'extension_id');

// The test language: an administrator language nl-NL with only this plugin's strings.
$languageDir = $site . '/administrator/language/nl-NL';

if (!is_dir($languageDir)) {
    mkdir($languageDir, 0777, true);
}

$metadata = (string) file_get_contents($site . '/administrator/language/en-GB/langmetadata.xml');
$metadata = str_replace(['en-GB', 'English (en-GB)', 'English (United Kingdom)'], ['nl-NL', 'Nederlands [test]', 'Nederlands [test]'], $metadata);
file_put_contents($languageDir . '/langmetadata.xml', $metadata);
file_put_contents($languageDir . '/plg_workflow_notificationext.ini', implode("\n", [
    '; Test strings, written by tools/setup-test-site.php',
    'PLG_WORKFLOW_NOTIFICATIONEXT="Workflow - Notificatie Uitgebreid [test]"',
    'PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_SUBJECT="De fase van \"%s\" is veranderd"',
    'PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_MSG="Titel: %1$s. Overgang \"%2$s\" uitgevoerd door %3$s. Nieuwe fase: %4$s."',
    'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_SUBJECT="{SITENAME}: \"{TITLE}\" is nu in fase {STAGE}"',
    'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_BODY="Hallo {RECEIVER},\n\n{ACTOR} voerde de overgang \"{TRANSITION}\" uit op \"{TITLE}\".'
        . ' Nieuwe fase: {STAGE}.\n\n{TEXT}\n\n{ITEM_ADMIN_URL}"',
    'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_HTMLBODY="<p>Hallo {RECEIVER},</p>'
        . '<p>{ACTOR} voerde de overgang \"{TRANSITION}\" uit op \"{TITLE}\". Nieuwe fase: {STAGE}.</p><p>{TEXT}</p>"',
    '',
]));

$hasLanguage = (int) $db->setQuery(
    "SELECT COUNT(*) FROM #__extensions WHERE type = 'language' AND element = 'nl-NL' AND client_id = 1"
)->loadResult();

if ($hasLanguage === 0) {
    $add('#__extensions', [
        'package_id'     => 0, 'name' => 'Nederlands [test]', 'type' => 'language', 'element' => 'nl-NL', 'folder' => '',
        'client_id'      => 1, 'enabled' => 1, 'access' => 0, 'protected' => 0, 'locked' => 0,
        'manifest_cache' => '{}', 'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0, 'note' => '',
    ]);
}

// Core's notification plugin off (it reads the same transition options), this one on.
$execute("UPDATE #__extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'workflow' AND element = 'notification'");

// The group.
$reviewers = $find('#__usergroups', 'Reviewers [test]');

if ($reviewers === 0) {
    $group = new Usergroup($db);
    $group->bind(['parent_id' => 2, 'title' => 'Reviewers [test]']);

    if (!$group->check() || !$group->store()) {
        throw new RuntimeException('The group could not be stored.');
    }

    $group->rebuild();
    $reviewers = (int) $group->id;
}

// The users.
$users = [
    'mia'   => ['Mia Manager [test]', 'mia@example.invalid', [7, $reviewers], 0, ['admin_language' => 'nl-NL']],
    'lars'  => ['Lars Locked [test]', 'lars@example.invalid', [7, $reviewers], 0, []],
    'bob'   => ['Bob Blocked [test]', 'bob@example.invalid', [7, $reviewers], 1, []],
    'nina'  => ['Nina Noemail [test]', '', [7, $reviewers], 0, []],
    'ed'    => ['Ed Editor [test]', 'ed@example.invalid', [7], 0, []],
    'alice' => ['Alice Author [test]', 'alice@example.invalid', [3], 0, []],
    'sam'   => ['Sam Super [test]', 'sam@example.invalid', [8], 0, []],
];

$userIds = array_fill_keys(array_keys($users), 0);

foreach ($users as $key => [$name, $email, $groups, $block, $userParams]) {
    $username = $key . '-test';
    $id       = $find('#__users', $username, [], 'username');

    if ($id === 0) {
        $id = $insert('#__users', [
            'name' => $name, 'username' => $username, 'email' => $email,
            // Nobody can log in with this: it is no password hash of anything.
            'password' => '!' . bin2hex(random_bytes(16)),
            'block'    => $block, 'sendEmail' => 0, 'registerDate' => $now, 'lastvisitDate' => null, 'activation' => '',
            'params'   => json_encode($userParams), 'lastResetTime' => null, 'resetCount' => 0, 'requireReset' => 0,
            'otpKey'   => '', 'otep' => '', 'authProvider' => '',
        ]);

        foreach ($groups as $groupId) {
            $add('#__user_usergroup_map', ['user_id' => $id, 'group_id' => $groupId]);
        }
    }

    $userIds[$key] = $id;
}

// Sam, a Super User, receives system emails: the Super Users fallback reaches him.
$execute('UPDATE #__users SET sendEmail = 1 WHERE id = ' . (int) $userIds['sam']);

// Lars locked his inbox.
$execute('DELETE FROM #__messages_cfg WHERE user_id = ' . (int) $userIds['lars']);
$add('#__messages_cfg', ['user_id' => $userIds['lars'], 'cfg_name' => 'lock', 'cfg_value' => '1']);

// The admin: the Super User the specs log in with.
$admin = $find('#__users', 'admin', [], 'username');

// The workflows and their stages.
$workflow = static function (string $title) use ($find, $insert, $now): int {
    return $find('#__workflows', $title) ?: $insert('#__workflows', [
        'asset_id'  => 0, 'published' => 1, 'title' => $title, 'description' => '',
        'extension' => 'com_content.article', 'default' => 0, 'ordering' => 2,
        'created'   => $now, 'created_by' => 0, 'modified' => $now, 'modified_by' => 0,
    ]);
};

/**
 * @param  array<string, int>  $titles  title => default
 *
 * @return array<string, int>
 */
$stages = static function (int $workflowId, array $titles) use ($find, $insert): array {
    $ids = [];

    foreach ($titles as $title => $default) {
        $ids[$title] = $find('#__workflow_stages', $title, ['workflow_id' => $workflowId])
            ?: $insert('#__workflow_stages', [
                'asset_id' => 0, 'ordering' => \count($ids) + 1, 'workflow_id' => $workflowId, 'published' => 1,
                'title'    => $title, 'description' => '', 'default' => $default,
            ]);
    }

    return $ids;
};

$notify       = $workflow('Notify [test]');
$silent       = $workflow('Silent [test]');
$notifyStages = $stages($notify, ['Draft' => 1, 'Review' => 0, 'Published' => 0]);
$silentStages = $stages($silent, ['Silent Draft' => 1, 'Silent Review' => 0]);

// The categories.
$category = static function (string $title, int $workflowId) use ($db, $find): int {
    $id = $find('#__categories', $title, ['parent_id' => 1]);

    if ($id > 0) {
        return $id;
    }

    $table = new Category($db);
    $table->setLocation(1, 'last-child');
    $table->bind([
        'title'       => $title,
        'alias'       => strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $title), '-')),
        'extension'   => 'com_content',
        'published'   => 1,
        'access'      => 1,
        'language'    => '*',
        'description' => '',
        'params'      => json_encode(['workflow_id' => (string) $workflowId]),
        'metadata'    => '{}',
    ]);

    if (!$table->check() || !$table->store()) {
        throw new RuntimeException('Category ' . $title . ' could not be stored.');
    }

    $table->rebuildPath($table->id);

    return (int) $table->id;
};

$categories = [
    'notify' => $category('Notify [test]', $notify),
    'silent' => $category('Silent [test]', $silent),
];

// The transitions.
$send = static fn (array $options): array => $options + [
    'publishing'                     => '',
    'notification_send_mail'         => '1',
    'notification_delivery'          => 'message',
    'notification_text'              => '',
    'notification_groups'            => [],
    'notification_receivers'         => [],
    'notification_send_author'       => '0',
    'notification_send_modified'     => '0',
    'notification_send_current_user' => '0',
];

$transitions = [
    [$notify, 'Submit [test]', $notifyStages['Draft'], $notifyStages['Review'], $send([
        'notification_groups'      => [(string) $reviewers],
        'notification_send_author' => '1',
        'notification_text'        => 'Please review this <b>soon</b>.',
    ])],
    [$notify, 'Publish [test]', $notifyStages['Review'], $notifyStages['Published'], $send([
        'notification_delivery'      => 'both',
        'notification_receivers'     => [(string) $userIds['ed']],
        'notification_send_author'   => '1',
        'notification_send_modified' => '1',
    ])],
    [$notify, 'Back to Draft [test]', -1, $notifyStages['Draft'], $send([
        'notification_delivery'          => 'email',
        'notification_send_author'       => '1',
        'notification_send_current_user' => '1',
    ])],
    // joomla/joomla-cms discussion 47078: only the author and the last modifier, who are
    // the user performing the transition: the notification falls back to the Super Users.
    [$notify, 'Own Submit [test]', $notifyStages['Draft'], $notifyStages['Review'], $send([
        'notification_delivery'      => 'both',
        'notification_send_author'   => '1',
        'notification_send_modified' => '1',
    ])],
    [$notify, 'Own Quiet Submit [test]', $notifyStages['Draft'], $notifyStages['Review'], $send([
        'notification_send_author'          => '1',
        'notification_send_modified'        => '1',
        'notification_fallback_super_users' => '0',
    ])],
    // "Private message, else email": Alice (Author, no administrator) and Lars (locked
    // inbox) get an email; Alice's has a link on the site, not in the administrator.
    [$notify, 'Author Submit [test]', $notifyStages['Draft'], $notifyStages['Review'], $send([
        'notification_delivery'    => 'message_or_email',
        'notification_groups'      => [(string) $reviewers],
        'notification_send_author' => '1',
    ])],
    [$notify, 'Author Publish [test]', $notifyStages['Review'], $notifyStages['Published'], $send([
        'publishing'               => '1',
        'notification_delivery'    => 'message_or_email',
        'notification_send_author' => '1',
    ])],
    // Saved with core's Workflow - Notification: no Send As stored, so it sends a private
    // message to who can read one and an email to the others.
    [$notify, 'Core Submit [test]', $notifyStages['Draft'], $notifyStages['Review'], [
        'publishing'             => '',
        'notification_send_mail' => '1',
        'notification_text'      => '',
        'notification_groups'    => [(string) $reviewers],
        'notification_receivers' => [],
    ]],
    [$silent, 'Silent Submit [test]', $silentStages['Silent Draft'], $silentStages['Silent Review'], $send([
        'notification_delivery'    => 'both',
        'notification_groups'      => [(string) $reviewers],
        'notification_send_author' => '1',
    ])],
];

$transitionIds = [];

foreach ($transitions as [$workflowId, $title, $from, $to, $options]) {
    $id = $find('#__workflow_transitions', $title, ['workflow_id' => $workflowId]);

    if ($id === 0) {
        $id = $insert('#__workflow_transitions', [
            'asset_id' => 0, 'ordering' => \count($transitionIds) + 1, 'workflow_id' => $workflowId, 'published' => 1,
            'title'    => $title, 'description' => '', 'from_stage_id' => $from, 'to_stage_id' => $to,
            'options'  => json_encode($options),
        ]);
    } else {
        $update('#__workflow_transitions', ['id' => $id, 'options' => json_encode($options)], 'id');
    }

    $transitionIds[$title] = $id;
}

// The plugin: enabled, in every workflow except Silent.
$pluginJson = (new Registry(['workflows_included' => [], 'workflows_excluded' => [(string) $silent]]))->toString();
$query      = $db->createQuery()
    ->update($db->quoteName('#__extensions'))
    ->set($db->quoteName('enabled') . ' = 1')
    ->set($db->quoteName('params') . ' = :params')
    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
    ->where($db->quoteName('folder') . ' = ' . $db->quote('workflow'))
    ->where($db->quoteName('element') . ' = ' . $db->quote('notificationext'))
    ->bind(':params', $pluginJson, ParameterType::STRING);
$db->setQuery($query)->execute();

echo json_encode([
    'admin'       => $admin,
    'users'       => $userIds,
    'reviewers'   => $reviewers,
    'workflows'   => ['notify' => $notify, 'silent' => $silent],
    'stages'      => $notifyStages + $silentStages,
    'categories'  => $categories,
    'transitions' => $transitionIds,
], JSON_PRETTY_PRINT) . "\n";
