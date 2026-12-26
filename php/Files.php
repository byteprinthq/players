<?php

declare(strict_types=1);

namespace Players;

use Psr\Http\Message\StreamInterface;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use RuntimeException;

/** The files of one server, through its node, never more than the memory can hold. */
final class Files
{
    /** When whoever works without anybody waiting has to be done: after it nothing more is read. A write that began is brought to its end. */
    public static ?float $until = null;

    /** @var array<string, array<string, array{size: int, changed: int, folder: bool}>|null> folders seen before */
    private array $seen = [];

    public function __construct(private readonly Server $server) {}

    /** @return array<string, array{size: int, changed: int, folder: bool}>|null name => facts; empty when it is not there, null when it is too long to read */
    public function in(string $folder): ?array
    {
        $folder = '/'.trim($folder, '/');
        if (array_key_exists($folder, $this->seen)) {
            return $this->seen[$folder];
        }
        if (! $this->folder($folder)) {
            return [];
        }
        $body = $this->fetch('list-directory', ['directory' => $folder], 8_000_000, $cut);
        if ($cut) {
            return $this->seen[$folder] = null;
        }
        $all = [];
        foreach ((array) json_decode($body ?? '[]', true, 8) as $one) {
            if (is_array($one) && is_string($one['name'] ?? null)) {
                $all[$one['name']] = ['size' => (int) ($one['size'] ?? 0), 'changed' => (int) strtotime((string) ($one['modified'] ?? '')), 'folder' => ($one['file'] ?? true) === false];
            }
        }
        // A write that broke off between its two steps left only the file it had moved away. It goes back.
        foreach (array_keys($all) as $name) {
            $name = (string) $name;
            if (str_ends_with($name, '.byp-old') && ! isset($all[$was = substr($name, 0, -8)])) {
                Daemon::server($this->server)->files()->renameFiles('/', [['from' => ltrim("$folder/$name", '/'), 'to' => ltrim("$folder/$was", '/')]]);
                $all[$was] = $all[$name];
                unset($all[$name]);
            }
        }

        return $this->seen[$folder] = $all;
    }

    /**
     * Whether a folder is there. The node writes an error into its log for each folder it is asked for in vain, so the one above is asked.
     */
    private function folder(string $folder): bool
    {
        if ($folder === '/') {
            return true;
        }
        $beside = $this->in(dirname($folder));

        return $beside === null || ($beside[basename($folder)]['folder'] ?? false);
    }

    /** Null when the file is not there. Too large or not readable is said as a Refused with the name of the file. */
    public function read(string $path, int $most): ?string
    {
        $folder = str_replace('\\', '/', dirname($path));
        if (! $this->folder($folder)) {
            return null;
        }
        // Not for the folders with a file for each person: they can hold thousands.
        if (! in_array(basename($folder), ['data', 'playerdata', 'stats'], true) && ($all = $this->in($folder)) !== null) {
            if (! isset($all[basename($path)])) {
                return null;
            }
            // The node would answer with nonsense.
            if ($all[basename($path)]['folder']) {
                throw new Refused('unread', 502, basename($path));
            }
        }
        $body = $this->fetch('contents', ['file' => $path], $most, $cut);

        return $cut ? throw new Refused('large', 422, basename($path)) : $body;
    }

    /** The first folder that has the file: the new place, then the old one. @param  list<string>  $folders */
    public function newest(array $folders, string $name, int $most): ?string
    {
        foreach ($folders as $folder) {
            if (($file = $this->read("$folder/$name", $most)) !== null && $file !== '') {
                return $file;
            }
        }

        return null;
    }

    /**
     * Hands over the lines of a log, packed or not, until it ends or a limit is reached.
     *
     * @param  callable(string): void  $line
     * @return bool whether all of it was read
     */
    public function lines(string $path, callable $line, int $most, float $until): bool
    {
        $body = $this->open('contents', ['file' => $path])?->toPsrResponse()->getBody();
        $rest = '';
        $read = 0;
        $unpack = null;
        while ($body !== null && ! $body->eof()) {
            $part = self::part($body, 8192);
            if ($part === null) {
                return false;
            }
            if ($read === 0 && str_starts_with($part, "\x1f\x8b")) {
                $unpack = inflate_init(ZLIB_ENCODING_GZIP);
            }
            foreach ($unpack ? str_split($part, 1024) : [$part] as $piece) {
                $text = $unpack ? @inflate_add($unpack, $piece) : $piece;
                if ($text === false) {
                    return false;
                }
                $read += strlen($text) + 1;
                $lines = explode("\n", $rest.$text);
                $rest = array_pop($lines);
                $rest = strlen($rest) > 100_000 ? '' : $rest;
                array_walk($lines, fn (string $one) => $line($one));
                if ($read > $most || microtime(true) > $until) {
                    $body->close();

                    return false;
                }
            }
        }
        if ($rest !== '') {
            $line($rest);
        }

        return true;
    }

    public static function late(): bool
    {
        return self::$until !== null && microtime(true) > self::$until;
    }

    /** Forgets which files were seen, before something is decided for good. */
    public function forget(): void
    {
        $this->seen = [];
    }

    /**
     * Writes beside the file, looks whether it arrived whole, and only then puts it in its place. The old one stays otherwise.
     *
     * @param  callable(): void  $last  asked right before the old one is moved away, and may still refuse
     */
    public function replace(string $path, string $new, ?string $old, callable $last): void
    {
        $files = Daemon::server($this->server)->files();
        // Beside it first: on a full disk the node leaves a cut file, and that must not be the list itself.
        $beside = "$path.byp-new";
        $aside = "$path.byp-old";
        try {
            $files->putContent($beside, $new);
        } catch (DaemonConnectionException) {
            // A full disk answers like any other fault. Whether the node still answers is seen by reading.
        }
        $this->forget();
        try {
            $there = $this->read($beside, strlen($new) + 1024);
        } catch (Refused) {
            $there = null;
        }
        if ($there !== $new) {
            rescue(fn () => $files->deleteFiles('/', [ltrim($beside, '/')]), report: false);
            $this->forget();
            throw new Refused('not_written', 502, basename($path));
        }
        // Several questions to the node have passed since the file was read. In that time somebody may have changed it.
        try {
            $last();
            $this->forget();
            if ($this->read($path, strlen((string) $old) + 1024) !== $old) {
                throw new Refused('list_changed', 409);
            }
        } catch (Refused $problem) {
            rescue(fn () => $files->deleteFiles('/', [ltrim($beside, '/')]), report: false);
            throw $problem->getMessage() === 'large' ? new Refused('list_changed', 409) : $problem;
        }
        if ($old !== null) {
            rescue(fn () => $files->deleteFiles('/', [ltrim($aside, '/')]), report: false);
            $files->renameFiles('/', [['from' => ltrim($path, '/'), 'to' => ltrim($aside, '/')]]);
        }
        try {
            $files->renameFiles('/', [['from' => ltrim($beside, '/'), 'to' => ltrim($path, '/')]]);
        } catch (DaemonConnectionException $problem) {
            if ($old !== null) {
                $files->renameFiles('/', [['from' => ltrim($aside, '/'), 'to' => ltrim($path, '/')]]);
            }
            throw $problem;
        }
        if ($old !== null) {
            rescue(fn () => $files->deleteFiles('/', [ltrim($aside, '/')]), report: false);
        }
        $this->forget();
    }

    /** @param  array<string, string>  $query */
    private function fetch(string $what, array $query, int $most, ?bool &$cut = false): ?string
    {
        $cut = false;
        $answer = $this->open($what, $query)?->toPsrResponse();
        if ($answer === null) {
            return null;
        }
        $body = $answer->getBody();
        $all = '';
        while (! $body->eof()) {
            $all .= self::part($body, 65_536) ?? throw new Refused('unread', 502, basename((string) reset($query)));
            if (strlen($all) > $most) {
                $body->close();
                $cut = true;

                return null;
            }
        }
        // When the disk fails in the middle, the node has said the size already and sends less. Half a file must not be taken for a whole one.
        $size = $answer->hasHeader('Content-Encoding') ? '' : $answer->getHeaderLine('Content-Length');
        if ($what === 'contents' && ctype_digit($size) && (int) $size !== strlen($all)) {
            throw new Refused('unread', 502, basename((string) reset($query)));
        }

        return $all;
    }

    /** The next piece of an answer. Null when nothing came for seconds and it is not the end either: the node stopped in the middle. */
    private static function part(StreamInterface $body, int $most): ?string
    {
        try {
            $part = $body->read($most);
        } catch (RuntimeException) {
            $part = '';
        }
        if ($part === '' && ! $body->eof()) {
            $body->close();

            return null;
        }

        return $part;
    }

    /** @param  array<string, string>  $query */
    private function open(string $what, array $query): ?\Illuminate\Http\Client\Response
    {
        self::late() && throw new Refused('slow', 504);
        try {
            // As a stream, so that a huge file is not taken into the memory before its size is known.
            return DaemonConnection::forNode($this->server->node)->request('GET', "/api/servers/{$this->server->uuid}/files/$what", ['query' => $query, 'stream' => true, 'read_timeout' => self::$until === null ? 10 : 3]);
        } catch (DaemonConnectionException $problem) {
            $path = (string) reset($query);
            $about = in_array($problem->getStatusCode(), [400, 403, 404, 500], true);
            if ($about && ($path === '/' ? $problem->getStatusCode() === 404 : $this->missing($path))) {
                return null;
            }
            // The node answers, only this one cannot be read.
            throw $about && $path !== '/' ? new Refused('unread', 502, basename($path)) : $problem;
        }
    }

    /** The node says 500 instead of 404 when something in a folder is not there. The folder above knows. */
    private function missing(string $path): bool
    {
        $path = trim($path, '/');
        if ($path === '') {
            return false;
        }
        $beside = $this->in('/'.ltrim(dirname("/$path"), '/\\'));

        return $beside !== null && ! isset($beside[basename($path)]);
    }
}
