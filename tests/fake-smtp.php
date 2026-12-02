<?php

// A stand-in mail server for the tests: speaks just enough SMTP to take messages and writes each
// one, as received, to a file in the given folder. Command line only; never on a real server.
//
//   php tests/fake-smtp.php 2525 /tmp/lx-mail

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$port = (int) ($argv[1] ?? 2525);
$dir = rtrim($argv[2] ?? sys_get_temp_dir() . '/lx-mail', '/');
@mkdir($dir, 0700, true);

$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "can't listen on $port: $errstr\n");
    exit(1);
}

while (true) {
    $c = @stream_socket_accept($server, -1);
    if (!$c) {
        continue;
    }
    stream_set_timeout($c, 10);
    $say = function ($line) use ($c) {
        fwrite($c, $line . "\r\n");
    };
    $say('220 fake-smtp ready');
    $from = '';
    $to = [];
    while (($line = fgets($c)) !== false) {
        $cmd = strtoupper(substr(trim($line), 0, 4));
        if ($cmd === 'EHLO' || $cmd === 'HELO') {
            $say('250 fake-smtp');
        } elseif ($cmd === 'MAIL') {
            $from = trim(substr(trim($line), 10));
            $say('250 OK');
        } elseif ($cmd === 'RCPT') {
            $to[] = trim(substr(trim($line), 8));
            $say('250 OK');
        } elseif ($cmd === 'DATA') {
            $say('354 go on');
            $data = '';
            while (($l = fgets($c)) !== false) {
                if ($l === ".\r\n" || $l === ".\n") {
                    break;
                }
                $data .= $l;
            }
            $name = $dir . '/' . date('His') . '-' . bin2hex(random_bytes(4)) . '.eml';
            file_put_contents($name, "X-Envelope-From: $from\r\nX-Envelope-To: " . implode(', ', $to) . "\r\n" . $data);
            $say('250 queued');
            $to = [];
        } elseif ($cmd === 'QUIT') {
            $say('221 bye');
            break;
        } elseif ($cmd === 'RSET' || $cmd === 'NOOP') {
            $say('250 OK');
        } else {
            $say('502 not here');
        }
    }
    fclose($c);
}
