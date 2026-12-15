<?php
/**
 * Minimal SMTP server for tools/integration-test.php: accepts AUTH LOGIN with the expected test login,
 * stores each message as MOCK_DIR/mail-N.eml and exits when the test harness kills it.
 *   php tools/mock-smtp.php 2525
 */
declare(strict_types=1);
$dir = getenv('MOCK_DIR') ?: sys_get_temp_dir() . '/si-mock';
@mkdir($dir, 0777, true);
$server = stream_socket_server('tcp://127.0.0.1:' . (int) ($argv[1] ?? 2525), $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "mock-smtp: $errstr\n");
    exit(1);
}
$n = 0;
while (true) {
    $c = @stream_socket_accept($server, 600);
    if (!$c) {
        continue;
    }
    stream_set_timeout($c, 10);
    $say = fn(string $line) => fwrite($c, $line . "\r\n");
    $say('220 mock.smtp.local ESMTP ready');
    $authed = false;
    $from = '';
    $to = [];
    while (($line = fgets($c)) !== false) {
        $cmd = rtrim($line, "\r\n");
        $u = strtoupper($cmd);
        if (str_starts_with($u, 'EHLO') || str_starts_with($u, 'HELO')) {
            fwrite($c, "250-mock.smtp.local\r\n250-AUTH LOGIN PLAIN\r\n250 SIZE 20000000\r\n");
        } elseif ($u === 'AUTH LOGIN') {
            $say('334 VXNlcm5hbWU6');
            $user = base64_decode(rtrim((string) fgets($c)));
            $say('334 UGFzc3dvcmQ6');
            $pass = base64_decode(rtrim((string) fgets($c)));
            $authed = $user === getenv('MOCK_SMTP_USER') && $pass === getenv('MOCK_SMTP_PASS');
            $say($authed ? '235 2.7.0 Authentication successful' : '535 5.7.8 Username and Password not accepted');
        } elseif (str_starts_with($u, 'MAIL FROM:')) {
            if (!$authed) {
                $say('530 5.7.0 Authentication required');
                continue;
            }
            $from = trim(substr($cmd, 10), '<> ');
            $say('250 2.1.0 OK');
        } elseif (str_starts_with($u, 'RCPT TO:')) {
            $to[] = trim(substr($cmd, 8), '<> ');
            $say('250 2.1.5 OK');
        } elseif ($u === 'DATA') {
            $say('354 End data with <CR><LF>.<CR><LF>');
            $data = '';
            while (($l = fgets($c)) !== false && rtrim($l, "\r\n") !== '.') {
                $data .= str_starts_with($l, '..') ? substr($l, 1) : $l;
            }
            file_put_contents($dir . '/mail-' . (++$n) . '.eml', "X-Envelope-From: $from\r\nX-Envelope-To: " . implode(',', $to) . "\r\n" . $data);
            $to = [];
            $say('250 2.0.0 OK queued as mock' . $n);
        } elseif ($u === 'QUIT') {
            $say('221 2.0.0 Bye');
            break;
        } elseif ($u === 'STARTTLS') {
            $say('454 4.7.0 TLS not available on the mock');
        } else {
            $say('250 OK');
        }
    }
    fclose($c);
}
