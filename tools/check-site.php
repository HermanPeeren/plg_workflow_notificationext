<?php

/**
 * Check the plugin on the development site: run transitions and see who got what.
 *
 *   php tools/smtp-sink.php &               # first: a mail server that delivers nothing
 *   php tools/check-site.php                # ./joomla
 *
 * Sets the site up with tools/setup-test-site.php, then, as the Super User "admin",
 * creates articles written by Alice and last modified by Mia, runs the test transitions
 * through com_content's ArticleModel::executeTransition(), and compares the new rows of
 * #__messages and the new mails in the sink (build/tmp/mail) with what should have been
 * sent. Then, in a second process (the plugin reads its parameters once), the same with
 * the plugin limited to one workflow. Exits 1 on any difference.
 *
 * Only for a development site whose mail goes to tools/smtp-sink.php.
 */

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Content;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Content\Administrator\Model\ArticleModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

$arguments = \array_slice($argv, 1);
$included  = \in_array('--included', $arguments, true);
$arguments = array_values(array_diff($arguments, ['--included']));
$root      = \dirname(__DIR__);
$site      = realpath($arguments[0] ?? $root . '/joomla');
$mailDir   = $root . '/build/tmp/mail';

if ($site === false || !is_file($site . '/configuration.php')) {
    fwrite(STDERR, "No Joomla site there.\n");
    exit(1);
}

$setup = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/setup-test-site.php') . ' ' . escapeshellarg($site));
$ids   = json_decode((string) $setup, true);

if (!\is_array($ids)) {
    fwrite(STDERR, "The setup failed:\n" . $setup);
    exit(1);
}

\define('_JEXEC', 1);
define('JPATH_BASE', $site . DIRECTORY_SEPARATOR . 'administrator');

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

// As if in the administrator: core's workflow code only works there (it looks for the
// component's models by the application's name), and the links point there.
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/' . basename(\dirname($site)) . '/' . basename($site) . '/administrator/index.php';
// In CLI, Uri::base() is the request path itself; the administrator application takes
// the site root as its parent folder.
$_SERVER['REQUEST_URI'] = \dirname($_SERVER['SCRIPT_NAME']) . '/';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app                  = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;

// The extensions' namespaces; the application only maps them when it runs.
$app->createExtensionNamespaceMap();
$app->loadLanguage();
$app->getLanguage()->load('com_messages', JPATH_ADMINISTRATOR);

$config = $app->getConfig();

if ($config->get('mailer') !== 'smtp' || $config->get('smtphost') !== '127.0.0.1') {
    fwrite(STDERR, "The site's mail does not go to 127.0.0.1: set it to tools/smtp-sink.php first (docs/development.md).\n");
    exit(1);
}

/** @var DatabaseInterface $db */
$db    = $container->get(DatabaseInterface::class);
$users = $container->get(UserFactoryInterface::class);
$admin = $users->loadUserById((int) $ids['admin']);
$app->loadIdentity($admin);

// The second run: the plugin limited to the Silent workflow, set before the plugin loads.
if ($included) {
    $params = json_encode(['workflows_included' => [(string) $ids['workflows']['silent']], 'workflows_excluded' => []]);
    $query  = $db->createQuery()
        ->update($db->quoteName('#__extensions'))
        ->set($db->quoteName('params') . ' = :params')
        ->where($db->quoteName('element') . ' = ' . $db->quote('notificationext'))
        ->where($db->quoteName('folder') . ' = ' . $db->quote('workflow'))
        ->bind(':params', $params);
    $db->setQuery($query)->execute();
}

PluginHelper::importPlugin('workflow');

$u = $ids['users'] + ['admin' => (int) $ids['admin']];
$t = $ids['transitions'];

$failures = 0;

$check = static function (string $what, mixed $expected, mixed $actual) use (&$failures): void {
    if ($expected === $actual) {
        echo "  ok    {$what}\n";

        return;
    }

    $failures++;
    echo "  FAIL  {$what}\n        expected " . json_encode($expected) . "\n        actual   " . json_encode($actual) . "\n";
};

$model = static function () use ($app): ArticleModel {
    $model = $app->bootComponent('com_content')->getMVCFactory()->createModel('Article', 'Administrator', ['ignore_request' => true]);

    if (!$model instanceof ArticleModel) {
        throw new RuntimeException('No ArticleModel.');
    }

    return $model;
};

/**
 * A new article in this category, in the first stage of its workflow, written by Alice
 * and last modified by Mia, unless told otherwise. Stored with the table:
 * ArticleModel::save() needs a web request.
 */
$article = static function (
    int $categoryId,
    int $stageId,
    ?int $author = null,
    ?int $modifier = null,
    string $title = 'Check',
    ?string $publishUp = null
) use (
    $db,
    $u
): int {
    $table = new Content($db);
    $now   = Factory::getDate()->toSql();
    $title = $title . ' ' . uniqid();

    $table->bind([
        'title'     => $title, 'alias' => strtolower(str_replace(' ', '-', $title)), 'catid' => $categoryId,
        'introtext' => 'Text', 'fulltext' => '', 'state' => 0, 'language' => '*', 'access' => 1,
        'created'   => $now, 'created_by' => $author ?? (int) $u['alice'], 'modified' => $now, 'modified_by' => $modifier ?? (int) $u['mia'],
        'metakey'   => '', 'metadesc' => '', 'metadata' => '{}', 'attribs' => '{}', 'images' => '{}', 'urls' => '{}',
        'note'      => '', 'publish_up' => $publishUp ?? $now,
    ]);

    if (!$table->check() || !$table->store()) {
        throw new RuntimeException('The article was not stored.');
    }

    $id          = (int) $table->id;
    $association = (object) ['item_id' => $id, 'stage_id' => $stageId, 'extension' => 'com_content.article'];
    $db->insertObject('#__workflow_associations', $association);

    // Table::store() made the current user the modifier.
    $modifier ??= (int) $u['mia'];
    $query = $db->createQuery()
        ->update($db->quoteName('#__content'))
        ->set($db->quoteName('modified_by') . ' = :modifier')
        ->where($db->quoteName('id') . ' = :id')
        ->bind(':modifier', $modifier, ParameterType::INTEGER)
        ->bind(':id', $id, ParameterType::INTEGER);
    $db->setQuery($query)->execute();

    return $id;
};

$lastMessage = static fn (): int => (int) $db->setQuery('SELECT MAX(message_id) FROM ' . $db->quoteName('#__messages'))->loadResult();

$mailFiles = static fn (): array => glob($mailDir . '/*.eml') ?: [];

/**
 * Run a transition; return the private messages and this plugin's mails it caused.
 *
 * @return  array{messages: array<int, array{from: int, subject: string, message: string}>, mails: array<string, string>}
 */
$transition = static function (int $articleId, int $transitionId) use ($model, $db, $lastMessage, $mailFiles): array {
    $before = $lastMessage();
    $files  = $mailFiles();

    if (!$model()->executeTransition([$articleId], $transitionId)) {
        throw new RuntimeException("Transition {$transitionId} of article {$articleId} failed.");
    }

    $query = $db->createQuery()
        ->select($db->quoteName(['user_id_from', 'user_id_to', 'subject', 'message']))
        ->from($db->quoteName('#__messages'))
        ->where($db->quoteName('message_id') . ' > :before')
        ->bind(':before', $before, ParameterType::INTEGER)
        ->order($db->quoteName('user_id_to'));

    $messages = [];

    foreach ($db->setQuery($query)->loadObjectList() as $row) {
        $messages[(int) $row->user_id_to] = ['from' => (int) $row->user_id_from, 'subject' => $row->subject, 'message' => $row->message];
    }

    // The sink writes a mail when the SMTP session ends, which is before send() returns.
    $mails = [];

    foreach (array_diff($mailFiles(), $files) as $file) {
        $raw = (string) file_get_contents($file);

        preg_match('/^X-Sink-To: <?([^>\r\n]+)>?/m', $raw, $to);
        preg_match('/^Subject: (.*(?:\r?\n[ \t].*)*)/m', $raw, $subject);

        $decoded = mb_decode_mimeheader(trim(str_replace(["\r\n ", "\r\n\t"], ' ', $subject[1] ?? '')));

        // Only the transition mail, not com_messages' "you have a new message".
        if (str_contains($decoded, 'is now in stage') || str_contains($decoded, 'is nu in fase')) {
            // The subject, then the body (a plain-text mail).
            [$head, $body] = array_pad(preg_split('/\r?\n\r?\n/', $raw, 2) ?: [], 2, '');

            if (preg_match('/^Content-Transfer-Encoding: quoted-printable/mi', $head)) {
                $body = quoted_printable_decode($body);
            } elseif (preg_match('/^Content-Transfer-Encoding: base64/mi', $head)) {
                $body = (string) base64_decode($body);
            }

            $mails[$to[1] ?? '?'] = $decoded . "\n" . $body;
        }
    }

    ksort($mails);

    return ['messages' => $messages, 'mails' => $mails];
};

$receivers = static fn (array $result): array => array_keys($result['messages']);

if (!$included) {
    echo "Notify [test], the plugin works in every workflow except Silent [test]:\n";

    $a = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Draft']);

    $r = $transition($a, (int) $t['Submit [test]']);
    $check(
        'Submit: private messages to the Reviewers who can read them (Mia, Nina), '
            . 'not to Lars (locked), Bob (blocked), Alice (no admin), admin (actor)',
        [$u['mia'], $u['nina']],
        $receivers($r)
    );
    $check('Submit: no transition mails', [], $r['mails']);
    $check('Submit: the messages are from the actor', [$u['admin'], $u['admin']], array_column($r['messages'], 'from'));
    $check('Submit: Mia\'s message is in Dutch', true, str_starts_with($r['messages'][$u['mia']]['subject'] ?? '', 'De fase van'));
    $check('Submit: Nina\'s message is in English', true, str_starts_with($r['messages'][$u['nina']]['subject'] ?? '', 'The stage of'));
    $check(
        'Submit: the extra text is escaped',
        true,
        str_contains($r['messages'][$u['nina']]['message'] ?? '', 'Please review this &lt;b&gt;soon&lt;/b&gt;.')
    );
    $check('Submit: the stage is translated', true, str_contains($r['messages'][$u['nina']]['message'] ?? '', 'New stage: Review'));

    $r = $transition($a, (int) $t['Publish [test]']);
    $check('Publish: private messages to Ed and Mia (last modifier); not Alice (no admin)', [$u['mia'], $u['ed']], $receivers($r));
    $check(
        'Publish: mails to Alice, Ed and Mia (Mia in Dutch)',
        ['alice@example.invalid', 'ed@example.invalid', 'mia@example.invalid'],
        array_keys($r['mails'])
    );
    $check('Publish: Mia\'s mail is in Dutch', true, str_contains($r['mails']['mia@example.invalid'] ?? '', 'is nu in fase Published'));
    $check('Publish: Ed\'s mail is in English', true, str_contains($r['mails']['ed@example.invalid'] ?? '', 'is now in stage Published'));
    $check(
        'Publish: Ed (administrator) gets the link in the administrator, not on the site',
        [true, false],
        [
            str_contains($r['mails']['ed@example.invalid'] ?? '', 'Open it in the administrator'),
            str_contains($r['mails']['ed@example.invalid'] ?? '', 'Open it on the site'),
        ]
    );
    $check(
        'Publish: Ed\'s link is the list of articles, filtered on the ID (checks nothing out)',
        [true, false],
        [
            str_contains($r['mails']['ed@example.invalid'] ?? '', 'view=articles&filter%5Bsearch%5D=id%3A' . $a),
            str_contains($r['mails']['ed@example.invalid'] ?? '', 'task=article.edit'),
        ]
    );
    $check(
        'Publish: Alice (Author, not published) gets the link to edit it on the site, not in the administrator',
        [false, true, true],
        [
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'Open it in the administrator'),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'Open it on the site'),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'a_id=' . $a),
        ]
    );

    $r = $transition($a, (int) $t['Back to Draft [test]']);
    $check('Back to Draft: no private messages', [], $receivers($r));
    $check(
        'Back to Draft: mails to Alice (author) and admin (current user)',
        ['admin@example.invalid', 'alice@example.invalid'],
        array_keys($r['mails'])
    );

    $r = $transition($a, (int) $t['Core Submit [test]']);
    $check('Core Submit (no Send As stored): private messages to Mia and Nina, as core sends them', [$u['mia'], $u['nina']], $receivers($r));
    $check(
        'Core Submit: a mail to Lars (locked inbox) only, not Bob (blocked), Mia and Nina (got a message)',
        ['lars@example.invalid'],
        array_keys($r['mails'])
    );

    echo "Private message, else email:\n";

    $b = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Draft']);
    $r = $transition($b, (int) $t['Author Submit [test]']);
    $check('Author Submit: private messages to Mia and Nina', [$u['mia'], $u['nina']], $receivers($r));
    $check(
        'Author Submit: mails to Alice (no administrator) and Lars (locked inbox), not to Mia and Nina',
        ['alice@example.invalid', 'lars@example.invalid'],
        array_keys($r['mails'])
    );
    $check(
        'Author Submit: Lars gets the link in the administrator, Alice the one to edit it on the site',
        [true, false, true],
        [
            str_contains($r['mails']['lars@example.invalid'] ?? '', 'Open it in the administrator'),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'Open it in the administrator'),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'a_id=' . $b),
        ]
    );

    $r = $transition($b, (int) $t['Author Publish [test]']);
    $check('Author Publish: a mail to Alice', ['alice@example.invalid'], array_keys($r['mails']));
    $check(
        'Author Publish: published, so Alice gets the article\'s page on the site',
        [true, false],
        [
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'Open it on the site'),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'a_id='),
        ]
    );

    echo "Titles and dates:\n";

    // A title with the mail template's block tags in it doesn't open a block.
    $c = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Review'], null, null, 'Tricky {SITE}');
    $r = $transition($c, (int) $t['Publish [test]']);
    $check(
        'Publish of a title with {SITE}: Ed\'s mail still has its stage and the administrator link',
        [true, true],
        [
            str_contains($r['mails']['ed@example.invalid'] ?? '', 'Its stage is now: Published'),
            str_contains($r['mails']['ed@example.invalid'] ?? '', 'Open it in the administrator'),
        ]
    );

    // Published, but only from tomorrow: Alice gets the edit link, not the article's page.
    $tomorrow = Factory::getDate('+1 day')->toSql();
    $d        = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Review'], null, null, 'Check', $tomorrow);
    $r        = $transition($d, (int) $t['Author Publish [test]']);
    $check(
        'Author Publish, Start Publishing tomorrow: Alice gets the link to edit it',
        true,
        str_contains($r['mails']['alice@example.invalid'] ?? '', 'a_id=' . $d)
    );

    // Published, but for the access level Super Users: Alice may not see it, so no link.
    $e     = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Review'], null, null, 'Special');
    $query = $db->createQuery()
        ->update($db->quoteName('#__content'))
        ->set($db->quoteName('access') . ' = 6')
        ->where($db->quoteName('id') . ' = :id')
        ->bind(':id', $e, ParameterType::INTEGER);
    $db->setQuery($query)->execute();
    $r = $transition($e, (int) $t['Author Publish [test]']);
    $check(
        'Author Publish, access level Super Users: Alice (an Author) gets the mail, without a link',
        [true, false, false],
        [
            isset($r['mails']['alice@example.invalid']),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'Open it on the site'),
            str_contains($r['mails']['alice@example.invalid'] ?? '', 'Open it in the administrator'),
        ]
    );

    echo "Nobody chosen gets it (discussion 47078): the Super Users do:\n";

    $own = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Draft'], (int) $u['admin'], (int) $u['admin']);
    $r   = $transition($own, (int) $t['Own Submit [test]']);
    $check('Own Submit: private message to Sam (Super User), not to admin (actor, author and modifier)', [$u['sam']], $receivers($r));
    $check('Own Submit: mail to Sam', ['sam@example.invalid'], array_keys($r['mails']));

    $own = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Draft'], (int) $u['admin'], (int) $u['admin']);
    $r   = $transition($own, (int) $t['Own Quiet Submit [test]']);
    $check('Own Quiet Submit (fallback off): nothing', [[], []], [$receivers($r), $r['mails']]);

    echo "Silent [test] is excluded:\n";

    $s = $article((int) $ids['categories']['silent'], (int) $ids['stages']['Silent Draft']);
    $r = $transition($s, (int) $t['Silent Submit [test]']);
    $check('Silent Submit: nothing', [[], []], [$receivers($r), $r['mails']]);
} else {
    echo "The plugin limited to Silent [test] (included):\n";

    $s = $article((int) $ids['categories']['silent'], (int) $ids['stages']['Silent Draft']);
    $r = $transition($s, (int) $t['Silent Submit [test]']);
    $check('Silent Submit: messages to Mia and Nina', [$u['mia'], $u['nina']], $receivers($r));
    $check(
        'Silent Submit: mails to Alice, Lars (locked inbox is no matter for mail) and Mia',
        ['alice@example.invalid', 'lars@example.invalid', 'mia@example.invalid'],
        array_keys($r['mails'])
    );

    $a = $article((int) $ids['categories']['notify'], (int) $ids['stages']['Draft']);
    $r = $transition($a, (int) $t['Submit [test]']);
    $check('Notify Submit: nothing, Notify is not included', [[], []], [$receivers($r), $r['mails']]);

    // Back to the setup's parameters.
    shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/setup-test-site.php') . ' ' . escapeshellarg($site));
}

foreach ($app->getMessageQueue() as $message) {
    echo '  (', $message['type'], ') ', strip_tags((string) $message['message']), "\n";
}

echo $failures === 0 ? "All checks passed.\n" : "{$failures} check(s) failed.\n";

if (!$included) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($site) . ' --included', $status);

    exit($failures === 0 && $status === 0 ? 0 : 1);
}

exit($failures === 0 ? 0 : 1);
