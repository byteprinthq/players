<?php

// Every address with every single right alone, with other people's servers, and with names, texts, numbers, items and worlds that try to be a second command.
// The console is pretended and writes down whatever reaches it. The files are real, on a server of its own that is deleted again. Runs in a test panel like panel.php.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Players\Game;
use Players\People;
use Players\Rights;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
foreach ([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, Illuminate\Routing\Middleware\ThrottleRequests::class, Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class] as $layer) {
    $app->bind($layer, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });
}

/** A Java console that knows nothing but the question at the end, and writes down every line that came. */
final class Listening
{
    /** @var list<string> */
    public array $got = [];

    /** @var list<string> */
    private array $log = ['[12:00:00] [Server thread/INFO]: Done'];

    public function __construct(private readonly object $real, private readonly ?object $server = null, private readonly ?self $first = null) {}

    public function server(mixed $server): self
    {
        return new self($this->real, $server, $this->first ?? $this);
    }

    public function details(): array
    {
        return ['state' => 'running'];
    }

    public function logs(): array
    {
        return array_slice($this->first->log, -100);
    }

    public function commands(array|string $lines): void
    {
        foreach ((array) $lines as $line) {
            $this->first->got[] = $line;
            if (preg_match('/^(?:minecraft:)?data get entity \S+ (\S+)$/', $line, $path) === 1) {
                $this->first->log[] = "[12:00:01] [Server thread/INFO]: Found no elements matching $path[1]";
            }
            if (preg_match('/byp[:_]([0-9a-f]{10})/', $line, $word) === 1) {
                $this->first->log[] = "[12:00:01] [Server thread/INFO]: Storage byp:$word[1] has the following contents: {}";
            }
        }
    }

    public function __call(string $name, array $with): mixed
    {
        return $this->real->server($this->server)->$name(...$with);
    }
}

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), "\n";
    }
};
$last = null;
$ask = function (?User $user, string $uuid, string $method, string $path, array|string $body = []) use ($app, $kernel, &$last): int {
    $app->forgetScopedInstances();
    $request = Request::create("/api/client/servers/$uuid/extensions/players$path", $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
        content: $method === 'GET' ? null : (is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR)));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    $user && $app['auth']->guard('web')->setUser($user->fresh());
    $last = $kernel->handle($request);
    if ($last->getStatusCode() >= 500) {
        echo $last->getStatusCode(), " $method $path ", substr(is_string($body) ? $body : (string) json_encode($body), 0, 200), ': ', substr((string) $last->getContent(), 0, 300), "\n";
    }

    return $last->getStatusCode();
};

$own = strtolower(Str::random(6));
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "players-$own-$name", 'email' => "players-$own-$name@example.test", 'name_first' => 'Players', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$owner, $stranger] = [$person('owner'), $person('stranger')];
$make = fn (User $user, string $name) => app(CreatesServers::class)->create(['name' => "Players attack $own $name", 'description' => '', 'owner_id' => $user->id, 'egg_id' => Egg::query()->where('name', 'Test game')->value('id'), 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 128, 'swap' => 0, 'disk' => 100, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => Allocation::query()->whereNull('server_id')->where('port', '>', 59000)->orderByDesc('id')->value('id')]);
$server = $make($owner, 'one');
$foreign = $make($stranger, 'two');
$real = Daemon::getFacadeRoot();
try {
    foreach ([$server, $foreign] as $one) {
        for ($wait = 0; $wait < 60 && $one->fresh()->status !== null; $wait++) {
            sleep(1);
        }
    }
    [$server, $foreign] = [$server->fresh(), $foreign->fresh()];
    $files = $real->server($server)->files();
    $files->putContent('/server.properties', "server-port=25565\nonline-mode=false\nlevel-name=world\n");
    $files->putContent('/ops.json', '[]');
    // The same person on both servers, without a name. What one owner writes into its files is no name on the other server.
    $same = (string) Str::uuid();
    foreach ([$server, $foreign] as $one) {
        $real->server($one)->files()->putContent('/whitelist.json', json_encode([['uuid' => $same]]));
    }
    People::learn($foreign, $same, 'Benno');
    $files->createDirectory('playerdata', '/world');
    // A file whose name is only a number: PHP makes a number of it.
    $files->putContent('/world/playerdata/123', 'x');
    $real->server($foreign)->files()->putContent('/server.properties', "server-port=25565\nonline-mode=false\n");
    $console = new Listening($real);
    Daemon::swap($console);
    $uuid = $server->uuid;
    $good = ['name' => 'Ada_1', 'text' => 'x', 'on' => true, 'mode' => 'survival', 'other' => 'Benno', 'item' => 'dirt', 'world' => 'minecraft:the_end', 'x' => 1, 'y' => 70, 'z' => 1, 'amount' => 6, 'unit' => 'levels', 'slot' => 'container.0', 'mark' => str_repeat('0', 16), 'count' => 1];
    $actions = array_keys(Rights::ACTIONS);
    $is('a file with a number for a name', 200, $ask($owner, $uuid, 'GET', ''));
    $named = fn (Server $one): ?string => array_find(People::of($one, Game::of($one))['people'], fn (array $person): bool => $person['id'] === $same)['name'] ?? null;
    $is('a name learnt on another server', [null, 'Benno'], [$named($server), $named($foreign)]);

    // Each single right, and each of them missing.
    $rights = ['file.read-content', 'ext.players.view', 'ext.players.moderate', 'ext.players.operator', 'ext.players.inventory', 'control.console', 'file.update'];
    $sub = $person('sub');
    $row = Subuser::query()->forceCreate(['user_id' => $sub->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect']]);
    $reads = ['' => [], '/person' => ['who' => 'Ada_1'], '/live' => ['who' => 'Ada_1'], '/history' => [], '/faces' => ['ids' => [(string) Str::uuid()]], '/record' => ['who' => 'n:ada_1']];
    $sets = [[], ...array_map(fn (string $one): array => [$one], $rights), ...array_map(fn (string $one): array => array_values(array_diff($rights, [$one])), $rights), ['file.read-content', 'ext.players.view'], $rights];
    foreach ($sets as $set) {
        $row->forceFill(['permissions' => ['websocket.connect', ...$set]])->save();
        $has = fn (string ...$all): bool => array_diff($all, $set) === [];
        $sees = $has('file.read-content', 'ext.players.view');
        $called = $set === [] ? 'nothing' : implode(' ', $set);
        foreach ($reads as $path => $with) {
            $code = $ask($sub, $uuid, 'GET', $path, $with);
            $is("[$called] reads $path", $sees, $code !== 403);
        }
        $console->got = [];
        $is("[$called] writes a note", $sees && $has('ext.players.moderate') ? 201 : 403, $ask($sub, $uuid, 'POST', '/note', ['who' => 'n:ada_1', 'name' => 'Ada_1', 'text' => 'x']));
        $note = DB::table('plrs_log')->where('server_id', $server->id)->where('action', 'note')->value('id');
        $sees && $has('ext.players.moderate') || $is("[$called] removes no note", 403, $ask($sub, $uuid, 'DELETE', '/note', ['number' => $note ?? 1]));
        foreach ($actions as $action) {
            $may = $sees && $has('control.console', 'ext.players.'.Rights::ACTIONS[$action]);
            if ($may && $set !== $rights) {
                continue;
            }
            $console->got = [];
            $code = $ask($sub, $uuid, 'POST', '/do', ['action' => $action] + $good);
            $is("[$called] $action", [$may, $may || $console->got === []], [$code !== 403, $may || $console->got === []]);
        }
    }

    // A server of somebody else, and none at all.
    foreach ([[$owner, $foreign->uuid], [$sub, $foreign->uuid], [$stranger, $uuid], [$owner, (string) Str::uuid()], [$owner, '1'], [$owner, "$uuid'"]] as [$user, $other]) {
        foreach ($reads as $path => $with) {
            $is("foreign $other $path", 404, $ask($user, $other, 'GET', $path, $with));
        }
        $console->got = [];
        $is("foreign $other does", [404, []], [$ask($user, $other, 'POST', '/do', ['action' => 'kick', 'name' => 'Ada_1']), $console->got]);
    }
    $is('the note of another server', 404, $ask($stranger, $foreign->uuid, 'DELETE', '/note', ['number' => DB::table('plrs_log')->where('server_id', $server->id)->where('action', 'note')->value('id')]));

    // Names. None of these is one, so nothing at all may go out. (What stands around a name, the panel itself cuts off.)
    $names = ['@a', '@e', '@p', '@s', '@r', '@a[limit=1]', '*', 'Ada 1', 'Ada_1 Benno', "Ada_1\nstop", "Ada_1\r\nstop", '"Ada_1"', "Ada'1", 'Ada;stop', 'Ada_1 run stop', '/stop', '-1', '..Ada', '.', '', ' ', "A\0da", "A\u{202E}da", 'Адa', str_repeat('a', 17), str_repeat('a', 200), '00000000-0000-0000-0000-000000000000'];
    foreach ($names as $name) {
        foreach (array_diff($actions, ['whitelist', 'save']) as $action) {
            $console->got = [];
            $code = $ask($owner, $uuid, 'POST', '/do', ['action' => $action, 'name' => $name] + $good);
            $is("$action ".json_encode($name), [true, []], [$code === 422 || $code === 409, $console->got]);
        }
        $console->got = [];
        $is('to '.json_encode($name), [422, []], [$ask($owner, $uuid, 'POST', '/do', ['action' => 'to', 'other' => $name] + $good), $console->got]);
        $is('looks at '.json_encode($name), true, $ask($owner, $uuid, 'GET', '/live', ['who' => $name]) < 500 && $console->got === []);
        $is('opens '.json_encode($name), true, in_array($ask($owner, $uuid, 'GET', '/person', ['who' => $name]), [404, 422], true));
    }
    // Wrong kinds.
    foreach ([['x'], ['a' => ['b' => 1]], null, true, 5, 1.5] as $odd) {
        foreach (['action', 'name', 'text', 'other', 'item', 'world', 'slot', 'mark', 'id', 'mode', 'unit', 'level', 'hours', 'count', 'amount', 'on', 'x'] as $field) {
            foreach (['kick', 'ban', 'place', 'xp', 'put', 'give', 'protect'] as $action) {
                $console->got = [];
                $code = $ask($owner, $uuid, 'POST', '/do', [$field => $odd] + ['action' => $action] + $good);
                $is("$action with $field ".json_encode($odd), true, $code < 500 && array_filter($console->got, fn (string $line): bool => preg_match('/Array|[\r\n]/', $line) === 1) === []);
            }
        }
        foreach (['/person' => 'who', '/live' => 'who', '/record' => 'who', '/faces' => 'ids', '/history' => 'day', '' => 'search'] as $path => $field) {
            $is("$path with ".json_encode($odd), true, $ask($owner, $uuid, 'GET', $path, [$field => $odd]) < 500);
        }
    }
    foreach (['', '{', 'null', '[]', '"x"', '{"action":"place","name":"Ada_1","x":NaN,"y":1,"z":1}'] as $text) {
        $console->got = [];
        $is("the body $text", [true, []], [in_array($ask($owner, $uuid, 'POST', '/do', $text), [400, 422], true), $console->got]);
    }

    // Texts. They may go out, on one line, without a sign the game takes for everybody.
    foreach (["hello\nstop", "hello\r\nstop", '@a @e[type=!player] x', '"}],"clickEvent":{"action":"run_command","value":"/stop"}', str_repeat('y', 1000), "a\u{2028}stop", "tab\tstop", '\\', '§kx', "\u{0}stop"] as $text) {
        foreach (['message', 'kick', 'ban'] as $action) {
            $console->got = [];
            $ask($owner, $uuid, 'POST', '/do', ['action' => $action, 'text' => $text] + $good);
            $mine = array_values(array_filter($console->got, fn (string $line): bool => ! str_contains($line, 'byp:')));
            $is("$action ".json_encode($text), true, count($mine) <= 1 && array_filter($console->got, fn (string $line): bool => preg_match('/[\r\n\x00-\x1f\x{2028}]/u', $line) === 1) === []
                && ($mine === [] || str_starts_with($mine[0], $action === 'message' ? 'tellraw Ada_1 {"text":"' : "$action Ada_1")) && ($action === 'message' || ! str_contains($mine[0] ?? '', '@')));
        }
    }

    // Numbers, items, worlds, places.
    $bad = [
        'place' => [['x' => '1e400'], ['x' => 'NaN'], ['x' => 30_000_001], ['x' => -30_000_001], ['y' => 99999], ['y' => -5000], ['x' => '1 run stop'], ['x' => "1\n2"], ['z' => '~'], ['z' => '^5'], ['world' => 'overworld run stop'], ['world' => "minecraft:the_end\nstop"], ['world' => '../x'], ['world' => 'a:'.str_repeat('b', 300)], ['world' => 'minecraft:The_End']],
        'damage' => [['amount' => 0], ['amount' => -1], ['amount' => 1001], ['amount' => '1e9'], ['amount' => '6 @a'], ['amount' => 'NaN'], ['amount' => 1.5]],
        'xp' => [['amount' => 0], ['amount' => 100_001], ['amount' => -100_001], ['unit' => 'points @a'], ['unit' => 'xp'], ['amount' => '٣']],
        'give' => [['item' => '@a'], ['item' => 'dirt 64 stop'], ['item' => "dirt\nstop"], ['item' => 'dirt[custom_name=x]'], ['item' => 'dirt{x:1}'], ['item' => str_repeat('a', 121)], ['item' => 'Dirt'], ['item' => ''], ['count' => 0], ['count' => 6401], ['count' => -1]],
        'put' => [['item' => 'dirt} run stop'], ['item' => "dirt\nstop"], ['count' => 100], ['count' => 0], ['slot' => 'container.36'], ['slot' => 'container.-1'], ['slot' => 'weapon.mainhand'], ['slot' => 'enderchest.27'], ['slot' => 'container.01']],
        'take' => [['slot' => 'container.99'], ['mark' => 'x'], ['mark' => str_repeat('é', 200)], ['slot' => 'container.1 with x']],
        'mode' => [['mode' => 'survival @a'], ['mode' => '0'], ['mode' => "creative\nstop"]],
        'ban' => [['hours' => 0], ['hours' => -5], ['hours' => 8761], ['hours' => '1e3']],
        'op' => [['level' => 0], ['level' => 5], ['level' => 2]],
    ];
    foreach ($bad as $action => $cases) {
        foreach ($cases as $case) {
            $console->got = [];
            $code = $ask($owner, $uuid, 'POST', '/do', $case + ['action' => $action] + $good);
            $is("$action ".json_encode($case), [true, []], [in_array($code, [409, 422], true), $console->got]);
        }
    }
    $console->got = [];
    $ask($owner, $uuid, 'POST', '/do', ['x' => '1.25', 'y' => 1e2, 'z' => -0.001] + ['action' => 'place'] + $good);
    $is('a place as the game reads it', 'execute in minecraft:the_end run tp Ada_1 1.25 100 0', $console->got[0] ?? null);
} finally {
    Daemon::swap($real);
    foreach ([$server, $foreign] as $one) {
        app(DeletesServers::class)->withForce()->delete($one->fresh());
    }
    User::query()->where('username', 'like', "players-$own-%")->delete();
}
echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);
