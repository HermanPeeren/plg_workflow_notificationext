<?php

/**
 * For the Cypress specs: what the plugin did, read from the database and the mail sink, as JSON.
 *
 *   php tests/cypress/tools/site-state.php plugin [<site>]     # the plugin's extension id, enabled and params
 *   php tests/cypress/tools/site-state.php mark [<site>]       # where the messages and the mails are now
 *   php tests/cypress/tools/site-state.php since <message id> <mail count> [<site>]
 *                                                              # the private messages and mails after a mark
 *
 * The mails are those tools/smtp-sink.php wrote into build/tmp/mail.
 */

declare(strict_types=1);

$command = $argv[1] ?? '';
$site    = $command === 'since' ? ($argv[4] ?? null) : ($argv[2] ?? null);
$site  ??= __DIR__ . '/../../../joomla';
$config  = $site . '/configuration.php';
$mailDir = __DIR__ . '/../../../build/tmp/mail';

if (!is_file($config)) {
    fwrite(STDERR, "No Joomla site at {$site}.\n");
    exit(1);
}

\define('_JEXEC', 1);
require $config;

$c  = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p  = $c->dbprefix;

/** @return list<string> */
$mailFiles = static function () use ($mailDir): array {
    $files = glob($mailDir . '/*.eml') ?: [];
    sort($files);

    return $files;
};

if ($command === 'plugin') {
    $row = $db->query(
        "SELECT extension_id, enabled, params FROM {$p}extensions"
        . " WHERE type = 'plugin' AND folder = 'workflow' AND element = 'notificationext'"
    )->fetch_assoc();
    echo json_encode($row) . "\n";
    exit(0);
}

if ($command === 'mark') {
    echo json_encode([
        'message' => (int) $db->query("SELECT MAX(message_id) FROM {$p}messages")->fetch_row()[0],
        'mails'   => \count($mailFiles()),
    ]) . "\n";
    exit(0);
}

if ($command === 'since') {
    $after     = (int) ($argv[2] ?? 0);
    $statement = $db->prepare(
        "SELECT m.user_id_from AS `from`, m.user_id_to AS `to`, u.username, m.subject, m.message
           FROM {$p}messages m
           JOIN {$p}users u ON u.id = m.user_id_to
          WHERE m.message_id > ?
          ORDER BY u.username"
    );
    $statement->bind_param('i', $after);
    $statement->execute();
    $messages = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

    $mails = [];

    foreach (\array_slice($mailFiles(), (int) ($argv[3] ?? 0)) as $file) {
        $raw = (string) file_get_contents($file);

        if (!preg_match('/^X-Sink-To: <?([^>\r\n]+)>?/m', $raw, $to)) {
            continue;
        }

        preg_match('/^Subject: (.*(?:\r?\n[ \t].*)*)/m', $raw, $subject);
        $mails[] = ['to' => $to[1], 'subject' => mb_decode_mimeheader(preg_replace('/\r?\n[ \t]/', ' ', $subject[1] ?? '') ?? '')];
    }

    usort($mails, static fn (array $a, array $b): int => strcmp($a['to'], $b['to']));

    echo json_encode(['messages' => $messages, 'mails' => $mails]) . "\n";
    exit(0);
}

fwrite(STDERR, "Use: plugin, mark, or since <message id> <mail count>.\n");
exit(1);
