<?php

declare(strict_types=1);

namespace Players\Others;

use Players\Refused;

/** BattlEye RCon version 2, over UDP, as its protocol paper describes it (DayZ, Arma Reforger). */
final class BattlEyeWay implements Way
{
    /** @param  list<string>  $hosts  the server's own addresses */
    public function __construct(private readonly array $hosts, private readonly int $port, private readonly string $password) {}

    public function ask(string $command, callable $done): array
    {
        foreach ($this->hosts as $host) {
            $socket = @stream_socket_client('udp://'.(str_contains($host, ':') ? "[$host]" : $host).":$this->port", $code, $message, 2);
            if ($socket === false) {
                continue;
            }
            try {
                stream_set_timeout($socket, 2);
                @fwrite($socket, self::packet("\x00$this->password"));
                $answer = self::read($socket);
                if ($answer === null) {
                    continue;
                }
                str_starts_with($answer, "\x00\x01") || throw new Refused('wrong_password', 409);
                @fwrite($socket, self::packet("\x01\x00$command"));

                return Answers::plain(explode("\n", $this->answer($socket)));
            } finally {
                fclose($socket);
            }
        }
        throw new Refused('unreachable', 502);
    }

    /** @param  resource  $socket  the pieces of the answer to command 0, in their order */
    private function answer($socket): string
    {
        $pieces = [];
        $total = 1;
        $until = microtime(true) + 5;
        while (count($pieces) < $total && microtime(true) < $until && ($data = self::read($socket)) !== null) {
            if (str_starts_with($data, "\x02")) {
                // A message of the server's own: it has to be acknowledged.
                @fwrite($socket, self::packet("\x02".($data[1] ?? "\x00")));
            } elseif (str_starts_with($data, "\x01\x00")) {
                $body = substr($data, 2);
                if (strlen($body) >= 3 && $body[0] === "\x00") {
                    [$total, $index, $body] = [ord($body[1]), ord($body[2]), substr($body, 3)];
                } else {
                    $index = 0;
                }
                $pieces[$index] = $body;
            }
        }
        ksort($pieces);

        return implode('', $pieces);
    }

    public static function packet(string $payload): string
    {
        return 'BE'.pack('V', crc32("\xFF$payload"))."\xFF$payload";
    }

    /** @param  resource  $socket  the payload of one packet, or null */
    private static function read($socket): ?string
    {
        $data = @fread($socket, 65_535);
        if ($data === false || strlen($data) < 8 || ! str_starts_with($data, 'BE') || $data[6] !== "\xFF") {
            return null;
        }

        return unpack('V', substr($data, 2, 4))[1] === crc32(substr($data, 6)) ? substr($data, 7) : null;
    }
}
