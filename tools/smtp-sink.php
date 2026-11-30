<?php

/**
 * A mail server for the development site that delivers nothing: it accepts every mail
 * and writes it to a file.
 *
 *   php tools/smtp-sink.php                 # 127.0.0.1:2525, into build/tmp/mail/
 *   php tools/smtp-sink.php 2525 some/dir
 *
 * Point the development site at it (see docs/development.md):
 *
 *   php joomla/cli/joomla.php config:set mailer=smtp smtphost=127.0.0.1 smtpport=2525 smtpauth=false
 *
 * Each mail becomes <dir>/<time>-<n>.eml, with the envelope (MAIL FROM, RCPT TO) as
 * X-Sink- headers on top. Only for development: it listens on 127.0.0.1 only, has no
 * authentication, and handles one connection at a time.
 */

declare(strict_types=1);

$port = (int) ($argv[1] ?? 2525);
$dir  = $argv[2] ?? \dirname(__DIR__) . '/build/tmp/mail';

if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
    fwrite(STDERR, "Cannot create {$dir}.\n");
    exit(1);
}

$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage);

if ($server === false) {
    fwrite(STDERR, "Cannot listen on 127.0.0.1:{$port}: {$errorMessage}\n");
    exit(1);
}

echo "SMTP sink on 127.0.0.1:{$port}, mail into {$dir}\n";

$count = 0;

for (;;) {
    $client = @stream_socket_accept($server, -1);

    if ($client === false) {
        continue;
    }

    stream_set_timeout($client, 30);

    $reply = static function (string $line) use ($client): void {
        fwrite($client, $line . "\r\n");
    };

    $reply('220 localhost smtp-sink');

    $from = '';
    $to   = [];

    while (($line = fgets($client)) !== false) {
        $command = strtoupper(substr(rtrim($line, "\r\n"), 0, 4));

        if ($command === 'EHLO' || $command === 'HELO') {
            $reply('250 localhost');
        } elseif ($command === 'MAIL') {
            $from = trim(substr(rtrim($line, "\r\n"), 10));
            $to   = [];
            $reply('250 OK');
        } elseif ($command === 'RCPT') {
            $to[] = trim(substr(rtrim($line, "\r\n"), 8));
            $reply('250 OK');
        } elseif ($command === 'DATA') {
            $reply('354 End data with <CR><LF>.<CR><LF>');

            $data = '';

            while (($dataLine = fgets($client)) !== false) {
                if (rtrim($dataLine, "\r\n") === '.') {
                    break;
                }

                // Dot-stuffing: a line starting with a dot was sent with an extra one.
                $data .= str_starts_with($dataLine, '..') ? substr($dataLine, 1) : $dataLine;
            }

            $count++;
            $file = \sprintf('%s/%s-%03d.eml', $dir, date('Ymd-His'), $count);

            file_put_contents($file, 'X-Sink-From: ' . $from . "\r\nX-Sink-To: " . implode(', ', $to) . "\r\n" . $data);
            echo 'mail ', $count, ' to ', implode(', ', $to), ' -> ', basename($file), "\n";

            $reply('250 OK: queued');
        } elseif ($command === 'QUIT') {
            $reply('221 Bye');
            break;
        } elseif ($command === 'RSET' || $command === 'NOOP') {
            $reply('250 OK');
        } else {
            $reply('502 Command not implemented');
        }
    }

    fclose($client);
}
