<?php

// Everything that reads, builds or calculates, without a panel: php tests/units.php (needs the PHP extensions zlib, mbstring and gd)
declare(strict_types=1);

use Players\Body;
use Players\Commands;
use Players\Console;
use Players\Game;
use Players\History;
use Players\Items;
use Players\Lists;
use Players\Mojang;
use Players\Names;
use Players\Nbt;
use Players\Ping;
use Players\PlayersController;
use Players\Refused;
use Players\Visits;

spl_autoload_register(fn (string $class) => @include __DIR__.'/../php/'.substr($class, 8).'.php');
require __DIR__.'/writer.php';

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$fails = function (callable $do): string {
    try {
        $do();
    } catch (RuntimeException $problem) {
        return $problem->getMessage();
    }

    return 'nothing';
};

// The reader.
$all = ['b' => b(-5), 's' => s(-300), 'i' => i(-70000), 'l' => l(PHP_INT_MIN), 'd' => d(1.5), 'f' => f(0.25), 't' => t("Grüße 🦊\0!"), 'a' => new Tag(7, 'xyz'), 'n' => ints(1, -2), 'g' => new Tag(12, [3, -4]), 'c' => c(['x' => many([many([i(1)]), many([], 0)])]), 'nan' => d(NAN)];
$want = ['b' => -5, 's' => -300, 'i' => -70000, 'l' => PHP_INT_MIN, 'd' => 1.5, 'f' => 0.25, 't' => "Grüße 🦊\0!", 'a' => 'xyz', 'n' => [1, -2], 'g' => [3, -4], 'c' => ['x' => [[1], []]], 'nan' => 0.0];
$is('all kinds', $want, Nbt::read(nbt($all)));
$is('not packed', $want, Nbt::read(nbt($all, false)));
$is('zlib', $want, Nbt::read(gzcompress(nbt($all, false))));
$is('only some', ['i' => -70000, 'c' => []], Nbt::read(nbt($all), ['i' => true, 'c' => ['nothing' => true]]));
$is('bomb', 'The file is too large.', $fails(fn () => Nbt::read(gzencode(str_repeat("\0", 50_000_000)))));
$is('bomb memory', true, memory_get_peak_usage() < 120_000_000);
$is('cut', 'The file is cut off.', $fails(fn () => Nbt::read(substr(nbt($all), 0, 60))));
$is('cut inside', 'The file is cut off.', $fails(fn () => Nbt::read(substr(nbt($all, false), 0, 60))));
$is('empty', 'The file is cut off.', $fails(fn () => Nbt::read('')));
$is('text', 'This is not a file of the game.', $fails(fn () => Nbt::read('hello')));
$is('damaged gzip', true, in_array($fails(fn () => Nbt::read("\x1f\x8b\x08\0\0\0\0\0\0\0\xff\xff\xff\xff")), ['The file is damaged.', 'The file is cut off.'], true));
$is('wrong length', 'The file is damaged.', $fails(fn () => Nbt::read("\x0a\0\0\x0b\0\1a\x7f\xff\xff\xff")));
$is('list of nothing', 'The file is damaged.', $fails(fn () => Nbt::read("\x0a\0\0\x09\0\1a\0\x7f\xff\xff\xff\0")));
$is('list of nothing, skipped', 'The file is damaged.', $fails(fn () => Nbt::read("\x0a\0\0\x09\0\1a\0\x7f\xff\xff\xff\0", [])));
$is('unknown kind', 'The file is damaged.', $fails(fn () => Nbt::read("\x0a\0\0\x0d\0\1a\0")));
$deep = "\x0a\0\0".str_repeat("\x0a\0\1x", 5000).str_repeat("\0", 5001);
$is('deep', 'The file is nested too deep.', $fails(fn () => Nbt::read($deep)));
$is('deep, skipped', 'The file is nested too deep.', $fails(fn () => Nbt::read($deep, [])));
$is('many values', 'The file holds too many values.', $fails(fn () => Nbt::read("\x0a\0\0\x09\0\1a\1".pack('N', 200_000).str_repeat("\1", 200_000)."\0")));
mt_srand(7);
$file = nbt($all, false);
$other = [];
for ($n = 0; $n < 4000; $n++) {
    $broken = $file;
    for ($m = 0; $m < 3; $m++) {
        $broken[mt_rand(0, strlen($broken) - 1)] = chr(mt_rand(0, 255));
    }
    try {
        json_encode(Nbt::read($broken), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (RuntimeException) {
    } catch (Throwable $problem) {
        $other[$problem->getMessage()] = true;
    }
}
$is('4000 damaged files', [], array_keys($other));

// People.
$new = Body::read(newPerson('Alma', 1_760_000_000, 1_766_000_000));
$is('new person', ['Alma', 1_760_000_000, 1_766_000_000, 15.0, 20.0, 17, 31, 'survival'], [$new['name'], $new['first'], $new['last'], $new['health'], $new['health_most'], $new['food'], $new['level'], $new['mode']]);
$is('place', ['world' => 'minecraft:overworld', 'x' => -213, 'y' => 71, 'z' => 388], $new['place']);
$is('died', ['world' => 'minecraft:the_nether', 'x' => 14, 'y' => 63, 'z' => -51], $new['died']);
$is('worn', ['head', 'chest', 'legs', 'feet', 'offhand'], array_column($new['worn'], 'on'));
$is('sword', ['id' => 'minecraft:netherite_sword', 'name' => 'Netherite sword', 'count' => 1, 'called' => 'Dawn', 'enchantments' => [['name' => 'Sharpness', 'level' => 5, 'id' => 'minecraft:sharpness'], ['name' => 'Looting', 'level' => 3, 'id' => 'minecraft:looting'], ['name' => 'Mending', 'level' => 1, 'id' => 'minecraft:mending']], 'damage' => 214, 'slot' => 0], $new['hotbar'][0]);
$is('box', ['Rail', 'Powered rail', 'Redstone lamp'], array_column($new['pack'][6]['inside'], 'name'));
$is('ender chest', 41, $new['ender'][0]['count']);
$old = Body::read(oldPerson());
$is('old person', [null, 20.0, 24.0, 'creative', 'minecraft:the_nether', -4], [$old['name'], $old['health'], $old['health_most'], $old['mode'], $old['place']['world'], $old['place']['y']]);
$is('old worn', ['head' => 'Diamond helmet', 'offhand' => 'Shield'], array_column($old['worn'], 'name', 'on'));
$is('old blade', ['Old blade', [['name' => 'Sharpness', 'level' => 5, 'id' => '16']]], [$old['hotbar'][0]['called'], $old['hotbar'][0]['enchantments']]);
$is('number', 'Diamond sword', $old['hotbar'][1]['name']);
$is('unknown number', ['4000', false], [Items::one(['id' => 4000, 'Count' => 1])['id'], isset(Items::one(['id' => 4000, 'Count' => 1])['name'])]);
$is('old box', 'Apple', $old['pack'][0]['inside'][0]['name']);
$is('1.20.5 enchantments', [['name' => 'Unbreaking', 'level' => 3, 'id' => 'minecraft:unbreaking']], Items::one(['id' => 'minecraft:bow', 'count' => 1, 'components' => ['minecraft:enchantments' => ['levels' => ['minecraft:unbreaking' => 3]]]])['enchantments']);
$is('json name', 'Big one', Items::text('{"text":"Big","extra":[" ",{"text":"one"}]}'));
$is('name in quotes', 'Plain', Items::text('"Plain"'));
$is('mod', 'Ruby gem (gems)', Items::name('gems:ruby_gem'));
$is('odd stacks', [], Items::all([1, 'x', ['id' => []], ['id' => 'minecraft:air'], ['id' => 'minecraft:dirt', 'Count' => 0]]));
$is('json of all', true, json_encode([$new, $old]) !== false);
$numbers = Body::statistics(statistics(120));
$is('statistics', [434_000, 23, 1840, 4, 1_096_503, 'Stone', 5], [$numbers['played'], $numbers['deaths'], $numbers['monsters'], $numbers['people'], $numbers['metres'], $numbers['most_mined'][0]['name'], count($numbers['most_mined'])]);
$before = Body::statistics('{"stat.playOneMinute":72000,"stat.deaths":2,"stat.walkOneCm":500,"stat.walkOnWaterOneCm":100,"stat.mineBlock.minecraft.stone":7,"achievement.openInventory":1}');
$is('old statistics', [3600, 2, 6, 7, 'Stone'], [$before['played'], $before['deaths'], $before['metres'], $before['mined'], $before['most_mined'][0]['name']]);
$is('no statistics', null, Body::statistics('nonsense'));

// Names and commands.
foreach (['Alma' => true, '.Alma_1' => true, 'a' => true, '' => false, '.' => false, '..A' => false, 'A B' => false, "A\nop B" => false, "A\n" => false, '@a' => false, 'Älma' => false, 'abcdefghijklmnopq' => false, 'A;B' => false] as $name => $good) {
    $is('java name '.json_encode($name), $good, Names::java((string) $name));
}
foreach (['Alma B 12' => true, 'مها' => true, 'a"b' => false, 'a\\b' => false, "a\nb" => false, ' a' => false, 'a ' => false, '@a' => false, '' => false, 'Team#1234' => true] as $name => $good) {
    $is('bedrock name '.json_encode($name), $good, Names::bedrock((string) $name));
}
$is('offline id', 'b50ad385-829d-3141-a216-7e7d7539ba7f', Names::offlineId('Notch'));
$is('short id', '069a79f4-44e9-4726-a5be-fca90e38aaf5', Names::id('069a79f444e94726a5befca90e38aaf5'));
$java = new Commands(false);
$is('kick', 'kick Alma Be nice', $java->line('kick', 'Alma', ['text' => " Be \t nice "]));
$is('kick new line', 'kick Alma a op Benno', $java->line('kick', 'Alma', ['text' => "a\nop Benno"]));
$is('everybody', 'ban Alma ＠a out', $java->line('ban', 'Alma', ['text' => '@a out']));
$is('message', 'tellraw .Alma {"text":"Hi \"you\" @a \\\\ مرحبا"}', $java->line('message', '.Alma', ['text' => 'Hi "you" @a \\ مرحبا']));
$is('give', 'give Alma minecraft:diamond 6400', $java->line('give', 'Alma', ['item' => 'minecraft:diamond', 'count' => 99999]));
$is('spawn', 'execute in minecraft:overworld run tp Alma -48 70 112', $java->line('spawn', 'Alma', ['spawn' => ['pos' => [-48, 70, 112], 'world' => 'minecraft:overworld']]));
$is('spawn before 1.13', 'tp Alma 1 2 3', (new Commands(false, false))->line('spawn', 'Alma', ['spawn' => ['pos' => [1, 2, 3]]]));
$is('heal', 'effect give Alma minecraft:instant_health 1 10 true', $java->line('heal', 'Alma'));
$is('heal before 1.13', 'effect Alma instant_health 1 10 true', (new Commands(false, false))->line('heal', 'Alma'));
$bedrock = new Commands(true);
$is('bedrock kick', 'kick "Alma B" Bye', $bedrock->line('kick', 'Alma B', ['text' => 'Bye']));
$is('bedrock list', 'allowlist add "Alma B"', $bedrock->line('allow', 'Alma B'));
foreach (['name' => fn () => $java->line('op', "Alma\nstop"), 'item' => fn () => $java->line('give', 'Alma', ['item' => 'dirt 1\nstop']), 'text' => fn () => $java->line('kick', 'Alma', ['text' => str_repeat('x', 201)]), 'input' => fn () => $java->line('mode', 'Alma', ['mode' => 'god']),
    'bedrock' => fn () => $bedrock->line('ban', 'Alma'), 'spawn' => fn () => $java->line('spawn', 'Alma')] as $word => $do) {
    $is("refused $word", $word, $fails($do));
}
$is('steering sign', 'text', $fails(fn () => $java->line('kick', 'Alma', ['text' => "a\x1b[31mb"])));
foreach (['kick', 'ban', 'message', 'to', 'give'] as $action) {
    foreach (["x\ny", "x\ry", "x\u{2028}y", "x\0y", "x\x85y"] as $bad) {
        try {
            $line = $java->line($action, 'Alma', ['text' => $bad, 'other' => $bad, 'item' => $bad]);
        } catch (Refused) {
            $line = '';
        }
        $is("one line $action", 0, preg_match('/[\r\n\x00\x{2028}]/u', $line));
    }
}

// Logs.
$log = <<<'LOG'
[22:58:01] [Server thread/INFO]: Starting minecraft server version 26.4.1
[22:59:10] [Server thread/INFO]: Alma[/203.0.113.7:51544] logged in with entity id 311 at ([world]1.5, 64.0, 2.5)
[22:59:10] [Server thread/INFO]: Alma joined the game
[23:01:00] [Async Chat Thread - #0/INFO]: <Alma> Benno joined the game
[23:02:00] [Async Chat Thread - #0/INFO]: [Not Secure] <Alma> Cleo joined the game
[23:58:00] [Server thread/INFO]: .Dario joined the game
[00:10:00] [Server thread/INFO]: Alma lost connection: Disconnected
[00:10:00] [Server thread/INFO]: Alma left the game
[00:20:00] [Server thread/INFO]: Efe (formerly known as Eve) joined the game
[00:30:00 INFO]: Stopping the server
LOG;
$visits = new Visits;
array_map($visits->feed(...), explode("\n", $log));
$got = $visits->finish('2026-12-22', 0);
$is('visits', [['Alma', '2026-12-22T22:59:10', '2026-12-23T00:10:00', 'left', true], ['.Dario', '2026-12-22T23:58:00', '2026-12-23T00:30:00', 'stopped', true], ['Efe', '2026-12-23T00:20:00', '2026-12-23T00:30:00', 'stopped', true]], array_map(array_values(...), $got['visits']));
$is('days', ['2026-12-22', '2026-12-23T00:30:00', false], [$got['first'], $got['last'], $got['rolled']]);
$got = $visits->finish(null, (int) strtotime('2026-12-22 22:30:00 UTC'));
$is('day from the end, log two hours ahead', ['2026-12-22', 7200], [$got['first'], $got['ahead']]);
$rolled = function (string $day, string ...$lines): array {
    $visits = new Visits;
    array_map($visits->feed(...), $lines);

    return $visits->finish($day, 0);
};
$start = '[08:00:00] [Server thread/INFO]: Starting minecraft server version 26.4.1';
$first = $rolled('2026-12-20', $start, '[20:00:00] [Server thread/INFO]: Alma joined the game', '[21:00:00] [Server thread/INFO]: Benno joined the game', '[23:00:00] [Server thread/INFO]: Cleo joined the game');
$second = $rolled('2026-12-21', '[00:05:00] [Server thread/INFO]: Saved', '[01:00:00] [Server thread/INFO]: Alma lost connection: Quit', '[01:00:00] [Server thread/INFO]: Alma left the game', '[12:00:00] [Server thread/INFO]: Cleo joined the game', '[13:00:00] [Server thread/INFO]: Saved');
$third = $rolled('2026-12-21', $start, '[14:00:00] [Server thread/INFO]: Dario joined the game');
$short = fn (array $logs): array => array_map(fn (array $one): string => "$one[name] ".substr($one['from'], 8, 5).' '.substr($one['to'], 8, 5)." $one[end]", History::joined($logs));
$is('past midnight', ['Alma 20T20 21T01 left', 'Benno 20T21 21T13 open', 'Cleo 20T23 20T23 cut', 'Cleo 21T12 21T13 open'], $short([$first, $second]));
$is('after a restart', ['Alma 20T20 21T01 left', 'Benno 20T21 21T13 cut', 'Cleo 20T23 20T23 cut', 'Cleo 21T12 21T13 cut', 'Dario 21T14 21T14 open'], $short([$first, $second, $third]));
$is('there since before midnight', ['Alma 21T00 21T01 left', 'Cleo 21T12 21T13 open'], $short([$second]));
$forge = new Visits;
$forge->feed("[23Dec2026 10:11:12.123] [Server thread/INFO] [net.minecraft.server.MinecraftServer/]: Alma joined the game\r");
$is('forge', ['Alma'], $forge->present());
$is('most at once', 2, History::most([['from' => '1', 'to' => '5'], ['from' => '2', 'to' => '3'], ['from' => '3', 'to' => '4']]));
$is('day of a log', ['2026-12-23', '2026-12-23', null, null], array_map(History::dayOf(...), ['2026-12-23-1.log.gz', '2026-12-23-101112.log', 'latest.log', 'debug.log']));

// The answer to "list".
$say = fn (string ...$lines): array => array_map(Visits::message(...), $lines);
$is('list now', ['count' => 2, 'max' => 20, 'names' => ['Alma', '.Benno']], Console::people($say('[10:00:00] [Server thread/INFO]: There are 2 of a max of 20 players online: Alma, .Benno')));
$is('list 1.12', ['count' => 2, 'max' => 20, 'names' => ['Alma', 'Benno']], Console::people($say('[10:00:00] [Server thread/INFO]: There are 2/20 players online:', '[10:00:00] [Server thread/INFO]: Alma, Benno')));
$is('list with groups', ['count' => 3, 'max' => 20, 'names' => ['Alma', 'Benno', 'Cleo']], Console::people($say("\e[0m[10:00:00 INFO]: §6There are §c3§6 out of maximum §c20§6 players online.", '[10:00:00 INFO]: Admins: [AFK]Alma', '[10:00:00 INFO]: default: Benno, Cleo')));
$is('list empty', ['count' => 0, 'max' => 20, 'names' => []], Console::people($say('[10:00:00] [Server thread/INFO]: There are 0 of a max of 20 players online: ', '[10:00:01] [Server thread/INFO]: Alma joined the game')));
$is('list bedrock', ['count' => 1, 'max' => 10, 'names' => ['Alma B']], Console::people($say('[2026-12-23 10:00:00:123 INFO] There are 1/10 players online:', 'Alma B'), true));
// Minecraft 26.4 writes what a command answers, and who came and went, after "System chat: " (seen on Paper 26.4.1).
$modern = new Visits;
array_map($modern->feed(...), ['[23:07:05 INFO]: System chat: ' . "\e[93mAlma joined the game\e[0m", '[23:07:06] [Server thread/INFO]: System chat: Benno joined the game', '[23:07:07] [Server thread/INFO]: System chat: Benno left the game']);
$is('system chat, who is there', ['Alma'], $modern->present());
$is('system chat, list', ['count' => 1, 'max' => 10, 'names' => ['Alma']], Console::people($say('[23:07:51 INFO]: System chat: There are 1 of a max of 10 players online: Alma')));
$is('system chat, message', 'Made Alma a server operator', Visits::message('[23:08:18 INFO]: System chat: Made Alma a server operator'));
$is('system chat in the chat', '<Eve> System chat: Alma joined the game', Visits::message('[23:08:18 INFO]: <Eve> System chat: Alma joined the game'));
// The lines of a real Paper 26.4.1 server, in one piece: chat, /say, /msg, a death and an advancement change nobody's coming and going.
$real = new Visits;
array_map($real->feed(...), ['[23:54:35 INFO]: System chat: Bob_3 joined the game', '[23:54:35 INFO]: Alex_1[/10.231.0.1:40280] logged in with entity id 128 at ([minecraft:overworld]-6.5, 73.0, 10.5)', '[23:54:39 INFO]: [Not Secure] <Alex_1> hello world', '[23:54:45 INFO]: [Not Secure] <Alex_1> System chat: Eve joined the game', '[23:54:42 INFO]: Alex_1 issued server command: /msg Bob_3 secret words', '[23:54:46 INFO]: [Not Secure] [Alex_1] from player', '[23:54:56 INFO]: [Not Secure] [Server] from console', '[23:55:15 INFO]: System chat: Alex_1 has made the advancement [Stone Age]', '[23:55:17 INFO]: Bob_3 lost connection: Disconnected', '[23:55:17 INFO]: System chat: Bob_3 left the game', '[23:55:19 INFO]: System chat: Alex_1 was killed']);
$is('real 26.4.1 lines', ['Alex_1'], $real->present());
$is('list in the chat', null, Console::people($say('[10:00:00] [Server thread/INFO]: <Eve> There are 9 of a max of 20 players online: Alma')));
$is('what is new', ['c', 'd'], Console::after(['a', 'b'], ['b', 'c', 'd']));
$is('ping', ['count' => 2, 'max' => 20, 'people' => [['name' => 'Alma', 'id' => '069a79f4-44e9-4726-a5be-fca90e38aaf5']]], Ping::people('{"players":{"online":2,"max":20,"sample":[{"name":"Alma","id":"069a79f4-44e9-4726-a5be-fca90e38aaf5"},{"name":"§aWelcome!","id":"x"}]}}'));

// Files.
$is('damaged settings', [false, false, false, true, true], array_map(Game::damaged(...), ['', "#only words\n", "a=b\nnonsense", 'nonsense', "a=b\0"]));
$is('settings', ['level-name' => 'my world', 'motd' => 'a: b', 'white-list' => 'true'], Game::settings("#x\nlevel-name=my world\nmotd=a\\: b\r\nwhite-list = true\n"));
$is('set', "#x\nwhite-list=false\r\na=b\n", Game::set("#x\nwhite-list=true\r\na=b\n", 'white-list', 'false'));
$is('set new', "a=b\nwhite-list=true\n", Game::set('a=b', 'white-list', 'true'));
$is('start', ['modern' => true, 'spawn' => ['pos' => [-48, 70, 112], 'world' => 'minecraft:overworld']], Game::startOf(Nbt::read(levelDat())['Data']));
$is('start before', ['modern' => false, 'spawn' => ['pos' => [1, 2, 3], 'world' => 'minecraft:overworld']], Game::startOf(['SpawnX' => 1, 'SpawnY' => 2, 'SpawnZ' => 3]));
$rows = [['uuid' => 'AAAA', 'name' => 'Alma'], ['uuid' => 'bbbb', 'name' => 'Benno']];
$is('find id', 0, Lists::find($rows, ['id' => 'aaaa', 'xuid' => null, 'name' => 'Benno']));
$is('find name', 1, Lists::find($rows, ['id' => null, 'xuid' => null, 'name' => 'benno']));
$is('other id, same name', null, Lists::find($rows, ['id' => 'cccc', 'xuid' => null, 'name' => 'Benno']));
$is('broken list', [null, null, [], []], [Lists::rows('{"a":1}'), Lists::rows('[1'), Lists::rows(''), Lists::rows('[]')]);
$is('together', [true, false, true], array_column(PlayersController::together([['id' => 'x', 'name' => null], ['id' => 'y', 'name' => 'Benno']], [['name' => 'Alma', 'id' => 'x'], ['name' => 'Cleo', 'id' => null]], false), 'online'));

// Faces.
$skin = imagecreatetruecolor(64, 64);
imagesavealpha($skin, true);
imagealphablending($skin, false);
imagefill($skin, 0, 0, imagecolorallocatealpha($skin, 0, 0, 0, 127));
imagefilledrectangle($skin, 8, 8, 15, 15, imagecolorallocate($skin, 200, 150, 100));
imagefilledrectangle($skin, 40, 8, 47, 9, imagecolorallocate($skin, 10, 20, 30));
ob_start();
imagepng($skin);
$face = imagecreatefromstring(base64_decode(explode(',', (string) Mojang::cut((string) ob_get_clean()))[1]));
$is('face', [8, 0x0A141E, 0xC89664], [imagesx($face), imagecolorat($face, 0, 0), imagecolorat($face, 4, 5)]);
$is('no picture', null, Mojang::cut('nonsense'));

echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);
