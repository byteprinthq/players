<?php

declare(strict_types=1);

namespace Players\Others;

use Players\Refused;

/** Source RCON, over TCP, as Conan Exiles and Squad speak it. */
final class RconWay implements Way
{
    /** @param  list<string>  $hosts  the server's own addresses */
    public function __construct(private readonly array $hosts, private readonly int $port, private readonly string $password) {}

    public function ask(string $command, callable $done): array
    {
        $socket = null;
        foreach ($this->hosts as $host) {
            $socket = @stream_socket_client('tcp://'.(str_contains($host, ':') ? "[$host]" : $host).":$this->port", $code, $message, 3) ?: null;
            if ($socket !== null) {
                break;
            }
        }
        $socket ?? throw new Refused('unreachable', 502);
        try {
            stream_set_timeout($socket, 3);
            $this->send($socket, 1, 3, $this->password);
            // Some games send an empty answer before the answer to the sign-in.
            for ($n = 0, $signed = false; $n < 3 && ! $signed; $n++) {
                [$id, $type] = $this->read($socket) ?? throw new Refused('unreachable', 502);
                if ($type === 2) {
                    $id === -1 && throw new Refused('wrong_password', 409);
                    $signed = true;
                }
            }
            $signed || throw new Refused('wrong_password', 409);
            $this->send($socket, 2, 2, $command);
            $body = '';
            stream_set_timeout($socket, 3);
            while (strlen($body) < 200_000 && ($packet = $this->read($socket)) !== null) {
                $packet[0] === 2 && $body .= $packet[2];
                // Long answers come in pieces; the next one follows at once.
                stream_set_timeout($socket, 0, 400_000);
            }

            return $body === '' ? [] : Answers::plain(explode("\n", $body));
        } finally {
            fclose($socket);
        }
    }

    /** @param  resource  $socket */
    private function send($socket, int $id, int $type, string $body): void
    {
        $data = pack('VV', $id, $type).$body."\0\0";
        fwrite($socket, pack('V', strlen($data)).$data);
    }

    /** @param  resource  $socket  @return array{int, int, string}|null */
    private function read($socket): ?array
    {
        $head = $this->exactly($socket, 4);
        $size = $head === null ? 0 : unpack('V', $head)[1];
        if ($size < 10 || $size > 16_384 || ($data = $this->exactly($socket, $size)) === null) {
            return null;
        }
        ['id' => $id, 'type' => $type] = unpack('Vid/Vtype', $data);

        return [$id === 0xFFFFFFFF ? -1 : $id, $type, substr($data, 8, -2)];
    }

    /** @param  resource  $socket */
    private function exactly($socket, int $length): ?string
    {
        $data = '';
        while (strlen($data) < $length) {
            $part = @fread($socket, $length - strlen($data));
            if ($part === false || $part === '') {
                return null;
            }
            $data .= $part;
        }

        return $data;
    }
}
