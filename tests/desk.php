<?php

// Talk, Hand and Live against a pretended Java console: what happens when it is late, cut, gone, or somebody moves their things meanwhile.
// The game itself is not run here; its sentences are the ones real servers said. php desk.php on a panel, changes nothing there.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Players\Answers;
use Players\Commands;
use Players\Game;
use Players\Hand;
use Players\Items;
use Players\Live;
use Players\Refused;
use Players\Slot;
use Players\Snbt;
use Players\Talk;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// The files next to this test, not what the panel has installed.
spl_autoload_register(function (string $class): void {
    is_file($file = dirname(__DIR__).'/php/'.basename(str_replace('\\', '/', $class)).'.php') && str_starts_with($class, 'Players\\') && require $file;
}, prepend: true);

/** A small Minecraft 1.21.4: it knows one person, their things, and the few commands that are sent here. */
final class Pretended
{
    /** @var list<string> */
    public array $log = ['[12:00:00] [Server thread/INFO]: Done (1.2s)! For help, type "help"'];

    /** @var list<string> every command that came */
    public array $got = [];

    /** @var array<int, string> place => the thing as the game writes it, without its place */
    public array $things = [0 => 'count: 1, components: {"minecraft:custom_name": \'"Say ] } \\\\" [x"\'}, id: "minecraft:diamond_sword"', 1 => 'count: 64, id: "minecraft:dirt"'];

    public string $mood = 'fine';

    /** @var (Closure(self): void)|null what happens after the first question */
    public ?Closure $meanwhile = null;

    public function server(mixed $server): self
    {
        return $this;
    }

    /** @return list<string> */
    public function logs(): array
    {
        return array_slice($this->log, -100);
    }

    /** @param  list<string>  $lines */
    public function commands(array $lines): void
    {
        if ($this->mood === 'lost') {
            throw new DaemonConnectionException(new GuzzleHttp\Exception\ConnectException('gone', new GuzzleHttp\Psr7\Request('POST', '/')));
        }
        foreach ($lines as $line) {
            $this->got[] = $line;
            $this->log[] = $line;
            if ($this->mood === 'late') {
                continue;
            }
            if ($this->mood === 'crowd') {
                // Somebody else's question ends in between, and people try to look like the game.
                $this->say('<Bob_2> Storage byp:0123456789 has the following contents: {}');
                $this->say('<Bob_2> Replaced a slot on Ada_1 with [Air]');
            }
            foreach ($this->answer($line) as $said) {
                $this->say($said);
                // Somebody types while the game answers.
                $this->mood === 'typing' && $this->log[] = 'list';
            }
        }
        if ($this->mood === 'foreign') {
            $this->say('Storage byp:ffffffffff has the following contents: {}');
        }
        [$then, $this->meanwhile] = [$this->meanwhile, null];
        $then && $then($this);
    }

    private function say(string $said): void
    {
        $this->log[] = "[12:00:01] [Server thread/INFO]: $said";
    }

    private function bag(): string
    {
        return '['.implode(', ', array_map(fn (int $at, string $thing): string => "{Slot: {$at}b, $thing}", array_keys($this->things), $this->things)).']';
    }

    /** @return list<string> */
    private function answer(string $line): array
    {
        if (preg_match('/^data get storage (byp:\w+)$/', $line, $part)) {
            return ["Storage $part[1] has the following contents: {}"];
        }
        if ($this->mood === 'left') {
            return str_starts_with($line, 'execute') ? [] : ['No entity was found'];
        }
        if (preg_match('/^data get entity Ada_1 Inventory\[\{Slot:(\d+)b}\]$/', $line, $part)) {
            return isset($this->things[(int) $part[1]]) ? ["Ada_1 has the following entity data: {Slot: $part[1]b, {$this->things[(int) $part[1]]}}"] : ["Found no elements matching Inventory[{Slot:$part[1]b}]"];
        }
        if (preg_match('/^data get entity Ada_1 (\w+)$/', $line, $part)) {
            $value = ['Pos' => '[1.5d, 64.0d, -7.2d]', 'Health' => '12.5f', 'foodLevel' => '7', 'Dimension' => '"minecraft:the_nether"', 'XpLevel' => '3', 'XpP' => '0.25f', 'playerGameType' => '0',
                'active_effects' => '[{duration: -1, amplifier: 4b, id: "minecraft:resistance"}]', 'Inventory' => $this->bag(), 'EnderItems' => '[]'][$part[1]] ?? null;
            if ($this->mood === 'cut' && $part[1] === 'Inventory') {
                $value = substr($value, 0, 60);
            }

            return [$value === null ? "Found no elements matching $part[1]" : "Ada_1 has the following entity data: $value"];
        }
        if (preg_match('/^execute (if|unless) entity @a\[name=Ada_1,nbt=\{Inventory:\[\{Slot:(\d+)b(?:,id:"([^"]+)",count:(\d+))?}\]}\] run (.+)$/', $line, $part)) {
            $thing = $this->things[(int) $part[2]] ?? null;
            $so = $thing !== null && ($part[3] === '' || str_contains($thing, "id: \"$part[3]\"") && str_starts_with($thing, "count: $part[4],"));
            if ($so !== ($part[1] === 'if')) {
                return [];
            }
            if (preg_match('/^item replace entity Ada_1 container\.(\d+) with (\S+)(?: (\d+))?$/', $part[5], $new)) {
                $id = str_contains($new[2], ':') ? $new[2] : "minecraft:$new[2]";
                if ($id === 'minecraft:nonsense') {
                    return ["Unknown item '$id'"];
                }
                unset($this->things[(int) $new[1]]);
                if ($id === 'minecraft:ender_pearl' && (int) $new[3] > 16) {
                    // So does the real 1.21.4.
                    return [];
                }
                $id === 'minecraft:air' || $this->things[(int) $new[1]] = "count: $new[3], id: \"$id\"";

                return ['Replaced a slot on Ada_1 with ['.($id === 'minecraft:air' ? 'Air' : 'Thing').']'];
            }
            if (preg_match('/^item modify entity Ada_1 container\.(\d+) \{function:"minecraft:set_count",count:(\d+)}$/', $part[5], $new)) {
                $this->things[(int) $new[1]] = preg_replace('/^count: \d+/', "count: $new[2]", $thing);

                return ['Replaced a slot on Ada_1 with [Thing]'];
            }
        }

        return ['Unknown or incomplete command, see below for error', "$line<--[HERE]"];
    }
}

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$server = (new Server)->forceFill(['id' => 0, 'uuid' => (string) Str::uuid()]);
$console = new Pretended;
Daemon::swap($console);
$new = function (string $mood = 'fine') use (&$console): Pretended {
    $console = new Pretended;
    $console->mood = $mood;
    Daemon::swap($console);

    return $console;
};
$tried = function (callable $do): mixed {
    try {
        return $do();
    } catch (Refused $problem) {
        return $problem->getMessage();
    } catch (DaemonConnectionException) {
        return 'node';
    }
};
$talk = fn (float $seconds = 1): mixed => $tried(fn () => (new Talk($server, 4189))->say(['data get entity Ada_1 Health'], $seconds));
$health = ['Ada_1 has the following entity data: 12.5f'];

$is('an answer', $health, $talk());
$new('foreign');
$is('with the end of somebody else after it', $health, $talk());
$new('crowd');
$is('people cannot speak as the game', true, in_array($health[0], $said = $talk(), true) && array_filter($said, fn (string $one): bool => str_starts_with($one, 'Storage')) === []);
$new('late');
$is('no answer is no answer', null, $talk());
$new('lost');
$is('the machine is away', 'node', $talk());

$mark = fn (int $place): string => Items::mark(Snbt::read("{Slot: {$place}b, {$console->things[$place]}}"));
$hand = fn (string $what, int $place, ?string $mark, ?string $item = null, int $count = 1): mixed => $tried(fn (): array => array_slice((new Hand(new Talk($server, 4189), new Commands(false, true, 4189), 4189, 'Ada_1'))->do($what, Slot::of("container.$place", 4189), $mark, $item, $count, fn (): array => []), 0, 3));
$short = fn (mixed $answer): mixed => is_array($answer) ? [$answer['ok'], $answer['why']] : $answer;

$new();
$is('take', [true, null], $short($hand('take', 1, $mark(1))));
$is('it is gone, the rest is there', [0], array_keys($console->things));
$new();
$is('take a thing with a name full of brackets', [true, null], $short($hand('take', 0, $mark(0))));
$new();
$is('another thing than was seen', [false, 'moved'], $short($hand('take', 1, $mark(0))));
$is('nothing was sent but the question', 2, count($console->got));
$is('and nothing taken', [0, 1], array_keys($console->things));
$new()->meanwhile = fn (Pretended $game) => $game->things[1] = 'count: 2, id: "minecraft:diamond"';
$is('moved between the question and the command', [false, 'moved'], $short($hand('take', 1, $mark(1))));
$is('the diamonds are still there', 'count: 2, id: "minecraft:diamond"', $console->things[1]);
$new();
$is('number', [true, null], $short($hand('amount', 1, $mark(1), null, 5)));
$is('five', 'count: 5, id: "minecraft:dirt"', $console->things[1]);
$is('too many', 'much', $hand('amount', 1, $mark(1), null, 100));
$is('none', 'much', $hand('amount', 1, $mark(1), null, 0));
$new();
$is('put', [true, null], $short($hand('put', 7, null, 'emerald', 3)));
$is('there now', 'count: 3, id: "minecraft:emerald"', $console->things[7]);
$is('put on something', [false, 'taken'], $short($hand('put', 1, null, 'emerald', 3)));
$is('put what is no thing', [false, 'item'], $short($hand('put', 8, null, 'nonsense', 1)));
$is('more than one place holds', [false, 'much'], $short($hand('put', 9, null, 'ender_pearl', 60)));
$is('put a second command', 'item', $hand('put', 8, null, "stone\nstop", 1));
$is('put with more in it', 'item', $hand('put', 8, null, 'stone[x]} run stop', 1));
$new()->meanwhile = fn (Pretended $game) => $game->things[7] = 'count: 1, id: "minecraft:bread"';
$is('something came there meanwhile', [false, 'taken'], $short($hand('put', 7, null, 'emerald', 3)));
$new('left');
$is('left', 'left', $short($hand('take', 1, $mark(1))));
$new()->meanwhile = function (Pretended $game): void {
    $game->mood = 'left';
};
$is('left in the middle', [false, 'left'], $short($hand('take', 1, $mark(1))));
$new('late');
$is('late before anything was changed', 'slow', $hand('take', 1, $mark(1)));
$new()->meanwhile = function (Pretended $game): void {
    $game->mood = 'late';
};
$is('late after the command: nobody knows', [null, 'slow'], $short($hand('take', 1, $mark(1))));

$game = (fn (): Game => new Game('java', [], null))->bindTo(null, Game::class)();
cache()->put("players:$server->uuid:start", ['modern' => true, 'spawn' => null, 'version' => 4189, 'worlds' => [], 'border' => null, 'fly' => false], 60);
$online = fn (string ...$names): bool => cache()->put("players:$server->uuid:online", ['source' => 'console', 'count' => count($names), 'max' => 20, 'whole' => true, 'people' => array_map(fn (string $name): array => ['name' => $name, 'id' => null], $names)], 60);
$look = fn (string $name = 'Ada_1', bool $fresh = false, bool $items = true): mixed => $tried(fn () => Live::of($server, $game, $name, $items, $fresh));
$calm = function () use ($server): void {
    Live::forget($server, 'Ada_1');
    cache()->forget("players:$server->uuid:live:control:silent");
    RateLimiter::clear("players:$server->uuid:live:control:minute");
};
$live = function (bool $items = true) use ($calm, $look): mixed {
    $calm();

    return $look('Ada_1', true, $items);
};
$asks = function () use (&$console): int {
    return count(array_filter($console->got, fn (string $one): bool => str_contains($one, 'data get entity Ada_1 Health')));
};
$online('Ada_1');
$new();
$live();
for ($n = 0; $n < 40; $n++) {
    $look('Ada_1', $n % 2 === 1);
}
$is('twenty who look, and twenty who want it anew within the second, ask once', 1, $asks());
Live::forget($server, 'ada_1');
$look();
$is('after something was done to the person it is asked again', 2, $asks());
$is('other letters, same person, same answer', [true, 2], [is_array($look('aDA_1')), $asks()]);
$calm();
$is('other letters, asked in the way the game writes it', [true, 3], [is_array($look('ADA_1', true)), $asks()]);
$new();
$is('two hundred names nobody has', [['away'], []], [array_values(array_unique(array_map(fn (int $n): mixed => $look("Nobody_$n", true), range(1, 200)))), $console->got]);
$is('who is just joining is not known yet', 'away', $look('Efe'));
$online('Ada_1', 'Efe');
$is('and a moment later is asked about', true, $look('Efe') !== 'away' && (bool) preg_grep('/^data get entity Efe /', $console->got));
foreach (['left', 'cut'] as $mood) {
    $calm();
    $new($mood);
    $said = array_map(fn (int $n): mixed => $look('Ada_1', true), range(1, 50));
    $is("fifty times anew, $mood", [[$mood], 1], [array_values(array_unique($said)), $asks()]);
}
$calm();
$new('late')->meanwhile = function () use ($look, &$beside): void {
    $start = microtime(true);
    $beside ??= [array_values(array_unique(array_map(fn (int $n): mixed => $look('Ada_1', true), range(1, 49)))), microtime(true) - $start < 1];
};
$first = $look('Ada_1', true);
$is('a game that hangs, fifty press at the same moment: one waits, nobody else', ['slow', [['asking'], true], 1], [$first, $beside, $asks()]);
$start = microtime(true);
$is('and in the seconds after it nobody', [['slow'], 1, true], [array_values(array_unique(array_map(fn (int $n): mixed => $look('Ada_1', $n % 2 === 0), range(1, 50)))), $asks(), microtime(true) - $start < 1]);
$calm();
$new();
$said = [];
for ($n = 0; $n < Live::MOST + 20; $n++) {
    Live::forget($server, 'Ada_1');
    $said[] = is_array($state = $look('Ada_1', true)) ? 'state' : $state;
}
$is('so many a minute for all together', [['state' => Live::MOST, 'often' => 20], Live::MOST], [array_count_values($said), $asks()]);
$calm();
$new();
$now = $live()['body'];
$is('now', [12.5, 7, 3, 0.25, 'survival', true, 'minecraft:the_nether', 2], [$now['health'], $now['food'], $now['level'], $now['bar'], $now['mode'], $now['safe'], $now['place']['world'], count($now['hotbar'])]);
$is('without the right to see things they are not even asked for', false, (bool) array_filter((fn () => $new()->got)() ?: ($live(false) ? $console->got : []), fn (string $one): bool => str_contains($one, 'Inventory') || str_contains($one, 'EnderItems')));
$new('typing');
$is('now, while somebody types', $now, $live()['body'] ?? null);
$new('typing');
$is('take, while somebody types', [true, 'Replaced a slot on Ada_1 with [Air]'], (fn (array $answer): array => [$answer['ok'], $answer['said']])($hand('take', 1, $mark(1))));
foreach (['cut' => 'cut', 'late' => 'slow', 'left' => 'left'] as $mood => $why) {
    $new($mood);
    $is("now, $mood", $why, $live());
}
$is('a value of another kind', true, $tried(function () {
    try {
        Live::tags(['Ada_1 has the following entity data: 5'], 'Ada_1', ['Health' => 'double']);
    } catch (RuntimeException) {
        return true;
    }
}));
$is('about somebody else', true, $tried(function () {
    try {
        Answers::value('Bob_2 has the following entity data: 5', 'Ada_1');
    } catch (RuntimeException) {
        return true;
    }
}));
// People may be called like anything of ours: that is neither the limit nor the mark, and what they are is never taken for one of these.
$ours = ['turn', 'minute', 'silent', 'control', 'items', 'state', 'changed', 'who'];
$called = [...$ours, ...array_map(strtoupper(...), $ours), ...array_map(ucfirst(...), $ours)];
$online('Ada_1', ...$called);
$new();
foreach ($called as $name) {
    foreach ([true, false] as $items) {
        $look($name, true, $items);
        Live::forget($server, $name);
        $look($name, true, $items);
    }
    RateLimiter::clear("players:$server->uuid:live:control:minute");
}
$is('after people of such names it still works', [true, 1], [is_array($look()), $asks()]);
$is('and the limit still counts', 1, (int) RateLimiter::attempts("players:$server->uuid:live:control:minute"));
$calm();
$new('late');
$is('nobody is taken for the mark', ['slow', 'slow', 'slow'], [$look('Silent', true), $look('Turn', true), $look('Ada_1', true)]);
$is('and the mark names no person', 1, count(array_filter($console->got, fn (string $one): bool => str_starts_with($one, 'data get entity ') && str_ends_with($one, ' Health'))));
$calm();
cache()->forget("players:$server->uuid:start");
cache()->forget("players:$server->uuid:online");
$calm();

echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);
