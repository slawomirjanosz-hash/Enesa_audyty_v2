<?php

// Local-only SMTP peer for transport tests. Never relays mail.
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $server) {
    exit(1);
}
echo stream_socket_get_name($server, false)."\n";
flush();
$client = stream_socket_accept($server, 10);
if (! $client) {
    exit(2);
}
stream_set_timeout($client, 10);
fwrite($client, "220 localhost ESMTP\r\n");
$data = '';
while (($line = fgets($client)) !== false) {
    if (str_starts_with($line, 'EHLO') || str_starts_with($line, 'HELO')) {
        fwrite($client, "250 localhost\r\n");
    } elseif (str_starts_with($line, 'MAIL FROM:') || str_starts_with($line, 'RCPT TO:')) {
        fwrite($client, "250 OK\r\n");
    } elseif (trim($line) === 'DATA') {
        fwrite($client, "354 Continue\r\n");
        while (($part = fgets($client)) !== false && $part !== ".\r\n") {
            $data .= $part;
        }
        fwrite($client, "250 Accepted for LOCAL TEST ONLY\r\n");
    } elseif (trim($line) === 'QUIT') {
        fwrite($client, "221 Bye\r\n");
        break;
    } else {
        fwrite($client, "250 OK\r\n");
    }
}
fclose($client);
fclose($server);
echo base64_encode($data)."\n";
