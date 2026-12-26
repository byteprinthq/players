<?php

// Bans whose time is over, with a node that is silent, slow or stops in the middle beside the real one. Makes a server and nodes of its own and deletes them again.
// Runs in a test panel with a real node, like panel.php.
declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Players\Lift;
use Players\Timed;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
/** A node that takes every connection and then: says nothing, says something late, or stops in the middle of an answer. */
$node = function (string $kind, int $port): int {
    $child = pcntl_fork();
    if ($child !== 0) {
        return $child;
    }
    $line = stream_socket_server("tcp://127.0.0.1:$port");
    $open = [];
    $begin = time();
    while ($line && time() - $begin < 280) {
        $talk = @stream_socket_accept($line, 1);
        if (! $talk) {
            continue;
        }
        $open[] = $talk;
        if ($kind === 'silent') {
            continue;
        }
        $first = (string) fgets($talk);
        while (! in_array(fgets($talk), ["\r\n", false], true));
        $body = str_contains($first, 'list-directory') ? '[{"name":"banned-players.json","size":2,"modified":"2026-01-01T00:00:00Z","file":true}]' : (str_contains($first, 'contents') ? '[]' : '{"state":"offline"}');
        if ($kind === 'slow') {
            usleep(2_600_000);
            @fwrite($talk, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nConnection: close\r\nContent-Length: ".strlen($body)."\r\n\r\n$body");
            fclose($talk);
        } else {
            @fwrite($talk, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: 9000\r\n\r\n[{\"name\":");
        }
    }
    posix_kill(getmypid(), SIGKILL);
    exit;
};

$own = strtolower(Str::random(6));
$admin = User::query()->where('username', 'admin')->firstOrFail();
$real = app(CreatesServers::class)->create(['name' => "Players lift $own", 'description' => '', 'owner_id' => $admin->id, 'egg_id' => Egg::query()->where('name', 'Test game')->value('id'), 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 128, 'swap' => 0, 'disk' => 100, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => Allocation::query()->whereNull('server_id')->where('port', '>', 59000)->orderByDesc('id')->value('id')]);
$children = $nodes = $servers = [];
try {
    for ($wait = 0; $wait < 60 && $real->fresh()->status !== null; $wait++) {
        sleep(1);
    }
    $real = $real->fresh();
    $files = Daemon::server($real)->files();
    $files->putContent('/server.properties', "server-port=25565\n");
    foreach (['silent' => 39131, 'slow' => 39132, 'broken' => 39133] as $kind => $port) {
        $children[] = $node($kind, $port);
        $other = $real->node->replicate();
        $other->forceFill(['uuid' => (string) Str::uuid(), 'name' => "players-$own-$kind", 'daemon_token_id' => Str::random(16), 'fqdn' => '127.0.0.1', 'scheme' => 'http']);
        foreach (['daemonListen', 'daemon_listen', 'daemon_connect'] as $field) {
            array_key_exists($field, $other->getAttributes()) && $other->setAttribute($field, $port);
        }
        $other->saveQuietly();
        $nodes[] = $other;
        $copy = $real->replicate();
        $copy->forceFill(['uuid' => $uuid = (string) Str::uuid(), 'name' => "Players lift $own $kind", 'node_id' => $other->id, 'status' => null,
            'allocation_id' => Allocation::query()->forceCreate(['node_id' => $other->id, 'ip' => '127.0.0.1', 'port' => $port + 100])->id]);
        foreach (['uuidShort', 'uuid_short'] as $field) {
            array_key_exists($field, $copy->getAttributes()) && $copy->setAttribute($field, substr($uuid, 0, 8));
        }
        $copy->saveQuietly();
        $servers[$kind] = $copy;
    }
    usleep(300_000);
    DB::table('plrs_bans')->delete();
    DB::table('plrs_log')->update(['lift_at' => null]);
    $names = ['Alma', 'Benno', 'Cleo', 'Dora', 'Emil'];
    $ban = function (Server $server, string $name, int $over = 5): void {
        DB::table('plrs_bans')->insert(['server_id' => $server->id, 'uuid' => null, 'name' => strtolower($name), 'created' => '2026-12-20 10:00:00 +0000', 'asked_at' => time() - 3600, 'until' => time() - $over, 'next_at' => time() - $over]);
    };
    $written = fn () => $files->putContent('/banned-players.json', json_encode(array_map(fn (string $name): array => ['uuid' => (string) Str::uuid(), 'name' => $name, 'created' => '2026-12-20 10:00:00 +0000', 'source' => 'Server', 'expires' => 'forever', 'reason' => 'x'], $names)));
    $still = fn (): array => array_column(json_decode($files->getContent('/banned-players.json'), true), 'name');
    $count = fn (Server $server): int => DB::table('plrs_bans')->where('server_id', $server->id)->count();
    $round = function (): float {
        $begin = microtime(true);
        (new Lift)->handle();

        return microtime(true) - $begin;
    };

    // The panel's minute itself: one question to our own tables, one job, and no node is asked.
    $app->make(Kernel::class)->call('schedule:list'); // The panel fills it when its console starts.
    $job = array_values(array_filter($app->make(Schedule::class)->events(), fn ($one): bool => $one->description === 'players:lift'));
    $is('one job', 1, count($job));
    $is('nothing over, nothing runs', false, $job[0]->filtersPass($app));
    $written();
    $ban($real, 'Alma');
    $requests = 0;
    Event::listen(RequestSending::class, function () use (&$requests): void {
        $requests++;
    });
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    cache()->lock('laravel_unique_job:'.Lift::class.':')->forceRelease();
    $is('over, so it runs', true, $job[0]->filtersPass($app));
    $job[0]->run($app);
    $job[0]->run($app);
    $is('one job in the queue, however often the minute comes', 1, count(Queue::pushed(Lift::class)));
    $is('and no node was asked for it', 0, $requests);
    cache()->lock('laravel_unique_job:'.Lift::class.':')->forceRelease();
    Queue::swap($queue);
    $is('one try, an end below that of the queue', [1, true], [(new Lift)->tries, (new Lift)->timeout < (int) config('queue.connections.redis.retry_after')]);

    // A silent node with five bans that are over longer, and the real one with one.
    foreach ($names as $name) {
        $ban($servers['silent'], $name, 60);
    }
    $took = $round();
    $is('lifted beside a silent node', [0, false], [$count($real), in_array('Alma', $still(), true)]);
    $is('the others stay banned', ['Benno', 'Cleo', 'Dora', 'Emil'], $still());
    $is('it waited for the silent node once, not five times', true, $took < 9);
    printf("a silent node with 5 bans beside a healthy one: %.1f s\n", $took);
    $is('its bans are kept, all for later', [5, 5], [$count($servers['silent']), DB::table('plrs_bans')->where('server_id', $servers['silent']->id)->where('tries', 1)->where('next_at', '>', time())->count()]);
    $is('the time of a page is as before', 15, (int) config('pterodactyl.guzzle.timeout'));

    // Whoever failed before stands behind the others, however long it is over.
    DB::table('plrs_bans')->update(['next_at' => time() - 600]);
    $ban($real, 'Benno', 0);
    $done = null;
    ActivityLog::created(function () use (&$done): void {
        $done = microtime(true);
    });
    $begin = microtime(true);
    $round();
    $is('the healthy one first', [0, true], [$count($real), $done !== null && $done - $begin < 3]);
    $is('lifted once, one line in the log', 2, ActivityLog::query()->where('event', 'server:players.lifted')->whereHas('subjects', fn ($query) => $query->where('subject_id', $real->id))->count());

    // A slow node cannot use up the time of all, and an answer that stops in the middle does not hold anything up.
    DB::table('plrs_bans')->delete();
    foreach ($names as $name) {
        $ban($servers['slow'], $name, 90);
        $ban($servers['broken'], $name, 80);
    }
    $ban($real, 'Cleo', 0);
    $took = $round();
    printf("a slow and a broken node with 5 bans each beside a healthy one: %.1f s, left there %d and %d\n", $took, $count($servers['slow']), $count($servers['broken']));
    $is('lifted beside a slow and a broken one', [0, false], [$count($real), in_array('Cleo', $still(), true)]);
    $is('within the time', true, $took < 40);
    for ($n = 0; $n < 4 && $count($servers['slow']) > 0; $n++) {
        DB::table('plrs_bans')->update(['next_at' => time() - 1]);
        $round();
    }
    $is('the slow one gets there as well', 0, $count($servers['slow']));

    // Somebody else took it in the same moment.
    DB::table('plrs_bans')->delete();
    $ban($real, 'Dora');
    DB::listen(function ($query) use ($real): void {
        if (str_starts_with($query->sql, 'select * from `plrs_bans` where `next_at` <=')) {
            DB::table('plrs_bans')->where('server_id', $real->id)->where('tries', 0)->update(['next_at' => time() + 60, 'tries' => 1]);
        }
    });
    $round();
    $is('not a second time', [1, true], [$count($real), in_array('Dora', $still(), true)]);
} finally {
    foreach ($children as $child) {
        posix_kill($child, SIGKILL);
        pcntl_waitpid($child, $status);
    }
    foreach ($servers as $one) {
        DB::table('servers')->where('id', $one->id)->delete();
    }
    foreach ($nodes as $one) {
        DB::table('allocations')->where('node_id', $one->id)->delete();
        DB::table('nodes')->where('id', $one->id)->delete();
    }
    app(DeletesServers::class)->withForce()->delete($real->fresh());
}
echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);
