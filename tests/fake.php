<?php

// Pretended remote controls, answering as the documents say. Not the games: nothing of them is run.
//   php fake.php <rcon|battleye|fivem|tshock> <port> <password or token>     Every request is written to fake-<port>.log.
declare(strict_types=1);

[, $kind, $port, $secret] = $argv;
$log = __DIR__."/fake-$port.log";
$note = fn (string $line) => file_put_contents($log, "$line\n", FILE_APPEND);

$answers = [
    // Conan Exiles (the columns as third-party tools read them) and Squad (as SquadJS reads it).
    'listplayers' => "Idx | Char name | Player name | User ID | Platform ID | Platform Name\n  0 | Ada the Bold | ada_1 | 1A2B3C4D | 76561198000000000 | Steam\n",
    'listbans' => "76561198000000009 cheating\n",
    'ListPlayers' => "----- Active Players -----\nID: 7 | Online IDs: EOS: 0002a10186d9424436bf2f1c65c8da1c steam: 76561198000000001 | Name: Benno | Team ID: 1 | Squad ID: 2 | Is Leader: False | Role: Rifleman\n----- Recently Disconnected Players [Max of 15] -----\nID: 9 | Online IDs: steam: 76561198000000002 | Since Disconnect: 01m.30s | Name: Gone\n",
    // BattlEye, DayZ.
    'players' => "Players on server:\n[#] [IP Address]:[Port] [Ping] [GUID] [Name]\n--------------------------------------------------\n0   203.0.113.9:2304    45   331e64806b30277076963283eea16438(OK) Ada Lovelace\n1   203.0.113.10:2304   -1   0123456789abcdef0123456789abcdef(?) Cleo (Lobby)\n(2 players in total)",
    'bans' => "GUID Bans:\n[#] [GUID] [Minutes left] [Reason]\n----------------------------------------\n0  331e64806b30277076963283eea16438 perm destruction of equipment\n\nIP Bans:\n",
];
$reforger = "Players on server: [Player#] ; [Player UID] ; [Player Name]\n1 ; 0ac6169c-15e4-4b5d-8073-08e602583069 ; kolya_500\n";

if ($kind === 'fivem' || $kind === 'tshock') {
    $socket = stream_socket_server("tcp://127.0.0.1:$port") ?: exit(1);
    while (true) {
        $client = @stream_socket_accept($socket, 120) ?: exit(0);
        $head = '';
        while (! str_contains($head, "\r\n\r\n") && ($part = fread($client, 4096)) !== false && $part !== '') {
            $head .= $part;
        }
        $line = strtok($head, "\r\n");
        $note($line);
        $body = ['status' => '401', 'error' => 'Not authorized.'];
        if ($kind === 'fivem') {
            $body = preg_match('/^X-Players-Token: '.preg_quote($secret, '/').'\s*$/mi', $head) === 1
                ? [['endpoint' => '203.0.113.5:1234', 'id' => 3, 'identifiers' => ['ip:203.0.113.5', 'license:abc123'], 'name' => 'Ada', 'ping' => 40]]
                : [['endpoint' => '127.0.0.1', 'id' => 0, 'identifiers' => [], 'name' => 'Player', 'ping' => 40]];
        } elseif (str_contains($line, "token=$secret")) {
            $path = parse_url(explode(' ', $line)[1], PHP_URL_PATH);
            $body = match ($path) {
                '/v2/players/list' => ['status' => '200', 'players' => [['nickname' => 'Ada', 'username' => 'ada', 'group' => 'default', 'active' => true, 'state' => 10, 'team' => 0]]],
                '/v3/bans/list' => ['status' => '200', 'bans' => [['ticket_number' => 4, 'identifier' => 'name:Benno', 'reason' => 'griefing', 'banning_user' => 'x', 'start_date_ticks' => 0, 'end_date_ticks' => 3155378975999999999], ['ticket_number' => 2, 'identifier' => 'name:Old', 'reason' => 'ended', 'end_date_ticks' => 630000000000000000]]],
                default => ['status' => '200', 'response' => 'ok'],
            };
        }
        $json = json_encode($body);
        fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: ".strlen($json)."\r\nConnection: close\r\n\r\n$json");
        fclose($client);
    }
}

if ($kind === 'battleye') {
    $socket = stream_socket_server("udp://127.0.0.1:$port", $code, $message, STREAM_SERVER_BIND) ?: exit(1);
    stream_set_timeout($socket, 120);
    $packet = fn (string $payload): string => 'BE'.pack('V', crc32("\xFF$payload"))."\xFF$payload";
    while (true) {
        $data = stream_socket_recvfrom($socket, 4096, 0, $from);
        if ($data === false || $data === '') {
            exit(0);
        }
        // Wrong checksum: a real server drops the packet.
        if (strlen($data) < 8 || unpack('V', substr($data, 2, 4))[1] !== crc32(substr($data, 6))) {
            continue;
        }
        $payload = substr($data, 7);
        $send = fn (string $p) => stream_socket_sendto($socket, $packet($p), 0, $from);
        if ($payload[0] === "\x00") {
            $send("\x00".(substr($payload, 1) === $secret ? "\x01" : "\x00"));
        } elseif ($payload[0] === "\x01") {
            $command = substr($payload, 2);
            $note($command);
            // A message of the server's own in between, then the answer in two pieces, the second first.
            $send("\x02\x00Player #0 connected");
            $answer = $command === 'players' && str_ends_with($secret, 'reforger') ? $reforger : ($answers[$command] ?? '');
            $half = intdiv(strlen($answer), 2);
            $send("\x01".$payload[1]."\x00\x02\x01".substr($answer, $half));
            $send("\x01".$payload[1]."\x00\x02\x00".substr($answer, 0, $half));
        }
    }
}

$socket = stream_socket_server("tcp://127.0.0.1:$port") ?: exit(1);
$read = function ($client, int $length): ?string {
    $data = '';
    while (strlen($data) < $length) {
        $part = fread($client, $length - strlen($data));
        if ($part === false || $part === '') {
            return null;
        }
        $data .= $part;
    }

    return $data;
};
$send = function ($client, int $id, int $type, string $body): void {
    $data = pack('VV', $id, $type).$body."\0\0";
    fwrite($client, pack('V', strlen($data)).$data);
};
while (true) {
    $client = @stream_socket_accept($socket, 120) ?: exit(0);
    while (($head = $read($client, 4)) !== null && ($data = $read($client, unpack('V', $head)[1])) !== null) {
        ['id' => $id, 'type' => $type] = unpack('Vid/Vtype', $data);
        $body = substr($data, 8, -2);
        if ($type === 3) {
            $send($client, $id, 0, '');
            $send($client, $body === $secret ? $id : 0xFFFFFFFF, 2, '');
        } else {
            $note($body);
            $send($client, $id, 0, $answers[$body] ?? '');
        }
    }
    fclose($client);
}
