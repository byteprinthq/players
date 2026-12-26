<?php

// Everything that reads, builds or calculates, without a panel: php tests/units.php (needs the PHP extensions zlib, mbstring and gd)
declare(strict_types=1);

use Players\Answers;
use Players\Body;
use Players\Commands;
use Players\Console;
use Players\Game;
use Players\History;
use Players\Items;
use Players\Lists;
use Players\Live;
use Players\Mojang;
use Players\Names;
use Players\Nbt;
use Players\Ping;
use Players\PlayersController;
use Players\Refused;
use Players\Slot;
use Players\Snbt;
use Players\Talk;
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
$is('sword', ['id' => 'minecraft:netherite_sword', 'name' => 'Netherite sword', 'count' => 1, 'called' => 'Dawn', 'enchantments' => [['name' => 'Sharpness', 'level' => 5, 'id' => 'minecraft:sharpness'], ['name' => 'Looting', 'level' => 3, 'id' => 'minecraft:looting'], ['name' => 'Mending', 'level' => 1, 'id' => 'minecraft:mending']], 'damage' => 214, 'slot' => 0], array_diff_key($new['hotbar'][0], ['at' => 1, 'mark' => 1]));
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
// As a real Paper 26.1.2 wrote it.
$paper = ">....\r\e[K[15:52:23 INFO]: \e[91mFound no elements matching equipment\e[0m\r";
$is('the prompt of Paper', [true, 'Found no elements matching equipment'], [Visits::stamped(Visits::bare($paper)), Visits::message($paper)]);
$is('the prompt of Paper stays in front', 'Ada_1 has the following entity data: 20', Visits::message(">....\e[?1h\e=\e[?2004h>....[17:36:40 INFO]: Ada_1 has the following entity data: \e[33m20\e[0m\r"));
$is('one more of it', 'Ada_1 has the following entity data: 0', Visits::message(">....[17:36:40 INFO]: Ada_1 has the following entity data: \e[33m0\e[0m\r"));
$is('a prompt alone is nothing said', false, Visits::stamped(Visits::bare(">....\e[?1h\e=\e[?2004h>....say >....[hello]")));
$is('the prompt of Paper twice', 'Applied 6.0 damage to Ada_1', Visits::message(">....\e[?1h\e=\e[?2004h>....\r\e[K[15:38:43 INFO]: Applied 6.0 damage to Ada_1\r"));
$is('the end on Paper', ['Saved the game'], Players\Talk::between([">....\r\e[K[15:52:23 INFO]: Saved the game\r", ">....\r\e[K[15:52:23 INFO]: Storage byp:9049c77daf has the following contents: {}\r"], ['save-all'], '9049c77daf'));
// EssentialsX has commands of these names that do less or say something else.
$beside = new Commands(false, true, 4325, true);
foreach (['mode' => ['mode' => 'survival'], 'to' => ['other' => 'Ben'], 'give' => ['item' => 'bread', 'count' => 2], 'clear' => [], 'spawn' => ['spawn' => ['world' => 'minecraft:overworld', 'pos' => [1, 2, 3]]]] as $what => $with) {
    $is("$what is the game's own beside plugins", true, str_starts_with($beside->line($what, 'Ada_1', $with), 'minecraft:'));
}
$is('to the spawn beside plugins', 'minecraft:execute in minecraft:overworld run minecraft:tp Ada_1 1 2 3', $beside->line('spawn', 'Ada_1', ['spawn' => ['world' => 'minecraft:overworld', 'pos' => [1, 2, 3]]]));
// What a real Paper 26.1.2 with EssentialsX wrote about the commands that are its own.
foreach (['kick' => "\e[33mPlayer\e[91m Console \e[33mkicked\e[91m Ada_1\e[33m for\e[91m Off you go; stop\e[33m.\e[0m", 'ban' => "\e[33mPlayer\e[91m Console \e[33mbanned\e[91m Ada_1 \e[33mfor: \e[91m\\<secondary>You have been banned:", 'unban' => "\e[33mPlayer\e[91m Console \e[33munbanned\e[91m Ada_1\e[0m"] as $what => $line) {
    $line = Visits::message(">....\r\e[K[05:51:42 INFO]: [Essentials] $line\r");
    $is("EssentialsX, $what", [true, null], [Answers::judge($what, 'Ada_1', ["[Essentials] CONSOLE issued server command: /$what Ada_1", $line])['ok'], Answers::judge($what, 'Benno', [$line])['ok']]);
}
$is('EssentialsX finds nobody', [false, 'left'], [Answers::judge('kick', 'Nobody', [$line = Visits::message(">....\r\e[K[05:51:37 INFO]: \e[91mError:\e[31m Player not found.\e[0m\r")])['ok'], Answers::judge('kick', 'Nobody', [$line])['why']]);
// What Bedrock Dedicated Server 1.26.10.4 said to these commands while a client saw each of them arrive.
foreach (['damage' => 'Applied damage to Ada 1', 'heal' => 'Gave Instant Health * 10 to Ada 1 for 0 seconds', 'starve' => 'Gave Hunger * 255 to Ada 1 for 8 seconds', 'feed' => 'Gave Saturation * 19 to Ada 1 for 0 seconds',
    'xp' => 'Taken 3 levels from Ada 1', 'protect' => 'Took Resistance from Ada 1', 'place' => 'Teleported Ada 1 to 100.50, 90.00, -39.50', 'give' => 'Gave Bread * 3 to Ada 1', 'clear' => 'Cleared the inventory of Ada 1, removing 8 items',
    'mode' => 'Set Ada 1\'s game mode to Creative', 'kill' => 'Killed Ada 1', 'allow' => 'Added Ada 1 to the allowlist', 'disallow' => 'Removed Ada 1 from the allowlist', 'op' => 'Opped: Ada 1', 'deop' => 'De-opped: Ada 1'] as $what => $line) {
    $is("Bedrock says $what was done", true, Answers::judge($what, 'Ada 1', [$line])['ok']);
}
$is('Bedrock, an operator already', 'already', Answers::judge('op', 'Ada 1', ['Could not op (already op or higher): Ada 1'])['why']);
$is('Bedrock, on the list already', false, Answers::judge('allow', 'Ada 1', ['Could not add Ada 1 to the allowlist'])['ok']);
$is('Bedrock could not hurt', 'invulnerable', Answers::judge('damage', 'Ada 1', ['Could not apply damage to Ada 1'])['why']);
$is('Bedrock does not find anybody', 'away', Answers::judge('heal', 'Ada 1', ['No targets matched selector'])['why']);
$is('nothing to empty', 'bare', Answers::judge('clear', 'Ada_1', ['No items were found on player Ada_1'])['why']);
$is('nothing to empty, 1.12', 'bare', Answers::judge('clear', 'Ada_1', ['Could not clear the inventory of Ada_1, no items to remove'])['why']);
$is('save', 'save-all', $java->line('save'));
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

$refused = function (callable $do): string {
    try {
        $do();

        return 'done';
    } catch (Refused $problem) {
        return $problem->getMessage();
    }
};
// What the console says about a person, as real servers wrote it (1.21.4, 26.1, 1.12.2).
$sword = '{count: 1, Slot: 0b, components: {"minecraft:enchantments": {levels: {"minecraft:looting": 3, "minecraft:sharpness": 5}}, "minecraft:damage": 7, "minecraft:custom_name": \'"King\\\'s \\\\"blade\\\\""\'}, id: "minecraft:diamond_sword"}';
$read = Snbt::read($sword);
$is('snbt', [1, 0, 7, 5, 'minecraft:diamond_sword'], [$read['count'], $read['Slot'], $read['components']['minecraft:damage'], $read['components']['minecraft:enchantments']['levels']['minecraft:sharpness'], $read['id']]);
$is('snbt, a name with quotes', 'King\'s "blade"', Items::one($read)['called']);
$is('snbt numbers', [-9.5, 20.0, 1.0E-5, -106, 5, [1, -2], 1, []], Snbt::read('[-9.5d, 20.0f, 1.0E-5d, -106b, 5L, [I; 1, -2], true, {}]'));
$is('snbt text', ["a\nb", 'ü', "it's"], Snbt::read('["a\nb", "\u00fc", \'it\\\'s\']'));
foreach (['{count: 1, Slot', '[{id: "minecraft:di', '', '{a: 1} {b: 2}', '[1, 2', '"open', '{a 1}', '[1 2]', '{a: <...>', str_repeat('[', 500)] as $cut) {
    $is("snbt cut: $cut", 'no', (function () use ($cut): string {
        try {
            Snbt::read($cut);

            return 'yes';
        } catch (RuntimeException) {
            return 'no';
        }
    })());
}
$is('the same thing has the same mark', Items::mark(['id' => 'a:b', 'count' => 1, 'components' => ['x' => 1, 'y' => 2]]), Items::mark(['Slot' => 5, 'components' => ['y' => 2, 'x' => 1], 'count' => 1, 'id' => 'a:b']));
$is('another number has another mark', false, Items::mark(['id' => 'a:b', 'count' => 1]) === Items::mark(['id' => 'a:b', 'count' => 2]));
$is('another name has another mark', false, Items::mark($read) === Items::mark(['components' => ['minecraft:damage' => 7]] + $read));

$log = fn (string ...$lines): array => array_map(fn (string $line): string => "[12:19:15] [Server thread/INFO]: $line", $lines);
$end = fn (string $word): string => "Storage byp:$word has the following contents: {}";
$is('talk', ['Killed Ada'], Talk::between(['kill Ada', "data get storage byp:aaaaaaaaaa", ...$log('Killed Ada', $end('aaaaaaaaaa'), 'Ben joined the game')], ['kill Ada', 'data get storage byp:aaaaaaaaaa'], 'aaaaaaaaaa'));
$is('talk, not there yet', null, Talk::between(['kill Ada', ...$log('Killed Ada')], ['kill Ada'], 'aaaaaaaaaa'));
$is('talk, a late answer belongs to the question before', ['No entity was found'], Talk::between($log('Killed Ada', $end('bbbbbbbbbb'), 'No entity was found', $end('aaaaaaaaaa')), ['kill Ada'], 'aaaaaaaaaa'));
$is('talk, nobody ends it by writing in the chat', null, Talk::between($log('<Eve> '.$end('aaaaaaaaaa')), [], 'aaaaaaaaaa'));
$is('talk, a page of a book with a new line', ["Ada has the following entity data: \"a\nb\""], Talk::between(['[12:19:15 INFO]: Ada has the following entity data: "a', 'b"', '[12:19:15 INFO]: '.$end('aaaaaaaaaa')], [], 'aaaaaaaaaa'));
$is('talk before 1.13', ['Found Ada'], Talk::between($log('Found Ada', "Entity 'byp_aaaaaaaaaa' cannot be found"), [], 'aaaaaaaaaa'));

$judge = fn (string $action, string ...$lines): array => array_values(array_intersect_key(Answers::judge($action, 'Ada_1', $lines), ['ok' => 1, 'why' => 1]));
foreach ([['place', 'Teleported Ada_1 to 10.500000, 100.000000, -20.500000'], ['place', 'Teleported [Red] Ada_1 to 1, 2, 3'], ['damage', 'Dealt 5.0 damage to Ada_1'], ['kill', 'Killed Ada_1'], ['xp', 'Gave 5 experience levels to Ada_1'], ['xp', 'Gave -10 experience points to Ada_1'],
    ['protect', 'Applied effect Resistance to Ada_1'], ['protect', 'Removed effect Resistance from Ada_1'], ['starve', 'Applied effect Hunger to Ada_1'], ['fly', 'Set fly mode enabled for Ada_1.'], ['save', 'Saved the game'], ['give', 'Gave 70 [Dirt] to Ada_1'], ['clear', 'Removed 3 item(s) from player Ada_1'], ['mode', "Set Ada_1's game mode to Creative Mode"]] as [$action, $line]) {
    $is("done: $line", [true, null], $judge($action, $line));
}
foreach ([['damage', 'Target is invulnerable to the given damage type', 'invulnerable'], ['kill', 'No entity was found', 'left'], ['xp', 'No player was found', 'left'], ['place', "Unknown dimension 'minecraft:nope'", 'world'], ['place', 'Invalid position for teleport', 'position'],
    ['damage', 'Unknown or incomplete command, see below for error', 'version'], ['protect', 'Unable to apply this effect (target is either immune to effects, or has something stronger)', 'same']] as [$action, $line, $why]) {
    $is("not done: $line", [false, $why], $judge($action, $line));
}
foreach ([['kick', 'Kicked Ada_1: Kicked by an operator'], ['kick', "Kicked Ada_1 from the game: 'x'"], ['kick', 'Player Console kicked Ada_1 for x.'], ['ban', 'Banned Ada_1: x'], ['ban', 'Banned player Ada_1'], ['ban', 'Player Console banned Ada_1 for: x.'],
    ['unban', 'Unbanned Ada_1'], ['unban', 'Unbanned player Ada_1'], ['allow', 'Added Ada_1 to the whitelist'], ['disallow', 'Removed Ada_1 from the whitelist'], ['op', 'Made Ada_1 a server operator'], ['op', 'Opped Ada_1'],
    ['deop', 'Made Ada_1 no longer a server operator'], ['deop', 'De-opped Ada_1'], ['whitelist', 'Whitelist is now turned on'], ['whitelist', 'Turned off the whitelist']] as [$action, $line]) {
    $is("done: $line", [true, null], $judge($action, $line));
}
foreach ([['ban', 'Nothing changed. The player is already banned', 'already'], ['allow', 'Player is already whitelisted', 'already'], ['disallow', 'Player is not whitelisted', 'already'], ['op', 'Nothing changed. The player already is an operator', 'already'],
    ['ban', 'That player does not exist', 'nobody'], ['kick', 'No player was found', 'left'], ['allow', 'Could not add Ada_1 to the whitelist', null], ['unban', 'Could not unban player Ada_1', null]] as [$action, $line, $why]) {
    $is("not done: $line", [false, $why], $judge($action, $line));
}
// Good news about something or somebody else, in the same moment.
foreach ([['kick', 'Saved the game'], ['kick', 'Kicked Benno: x'], ['ban', 'Gave 1 [Dirt] to Ada_1'], ['op', 'Made Ada_1 no longer a server operator'], ['allow', 'Added Benno to the whitelist'], ['ban', 'Could not pass event PlayerCommandEvent to Shop v1.2']] as [$action, $line]) {
    $is("no answer to $action: $line", [null, null], $judge($action, $line));
}
$is('somebody else was killed', [null, null], $judge('kill', 'Killed Benno'));
$is('another command was done', [null, null], $judge('heal', 'Applied effect Resistance to Ada_1'));
$is('levels are not a gift', [null, null], $judge('give', 'Gave 5 experience levels to Ada_1'));
$is('the chat says nothing', [null, null], $judge('kill', '<Eve> Killed Ada_1'));

$is('slot', ['container.35', 'container.35', 'Inventory[{Slot:35b}]', '{Inventory:[{Slot:35b,id:"minecraft:dirt",count:5}]}'], (fn (Slot $one): array => [$one->name, $one->command(), $one->path(), $one->holds(['id' => 'minecraft:dirt', 'count' => 5])])(Slot::of('container.35', 4189)));
$is('slot, helmet since 1.21.5', ['armor.head', 'equipment.head', '{equipment:{head:{id:"minecraft:dirt",count:5}}}', '{equipment:{head:{}}}'], (fn (Slot $one): array => [$one->command(), $one->path(), $one->holds(['id' => 'minecraft:dirt', 'count' => 5]), $one->holds(null)])(Slot::of('armor.head', 4325)));
$is('slot, before 1.20.5', '{Inventory:[{Slot:-106b,id:"minecraft:dirt",Count:5b}]}', Slot::of('weapon.offhand', 3700)->holds(['id' => 'minecraft:dirt', 'count' => 5]));
$is('slot, before 1.13', ['slot.hotbar.8', 'slot.inventory.0', 'slot.armor.feet', 'slot.enderchest.26'], array_map(fn (string $name): string => Slot::of($name, 1343)->command(), ['container.8', 'container.9', 'armor.feet', 'enderchest.26']));
foreach (['container.36', 'enderchest.27', 'container.-1', "container.1\n", 'armor.head run op Eve', 'x', null, ['a']] as $bad) {
    $is('no slot: '.json_encode($bad), 'input', $refused(fn () => Slot::of($bad, 4189)));
}
$is('live', ['Pos' => [1.5, 64.0, -2.5], 'Health' => 20.0], Live::tags(['Ada_1 has the following entity data: [1.5d, 64.0d, -2.5d]', 'Ada_1 has the following entity data: 20.0f', 'Found no elements matching LastDeathLocation'], 'Ada_1', ['Pos' => 'array', 'Health' => 'double', 'LastDeathLocation' => 'array']));
foreach (['one is missing' => ['Ada_1 has the following entity data: 20.0f'], 'other order' => ['Ada_1 has the following entity data: 20', 'Ada_1 has the following entity data: 20.0f'], 'cut' => ['Ada_1 has the following entity data: 20.0f', 'Ada_1 has the following entity data: [{id: "minec'],
    'somebody else' => ['Ben has the following entity data: 20.0f', 'Ben has the following entity data: []']] as $what => $lines) {
    $is("live, $what", 'no', (function () use ($lines): string {
        try {
            Live::tags($lines, 'Ada_1', ['Health' => 'double', 'Inventory' => 'array']);

            return 'yes';
        } catch (RuntimeException) {
            return 'no';
        }
    })());
}

$new = new Commands(false, true, 4189);
$paper = new Commands(false, true, 4189, true);
$old = new Commands(false, false, 0);
$rock = new Commands(true);
$there = ['world' => 'minecraft:the_nether', 'x' => 10, 'y' => 64.25, 'z' => -20.0];
$is('place', 'execute in minecraft:the_nether run tp Ada_1 10 64.25 -20', $new->line('place', 'Ada_1', $there));
$is('place, with plugins', 'minecraft:execute in minecraft:the_nether run minecraft:tp Ada_1 10 64.25 -20', $paper->line('place', 'Ada_1', $there));
$is('place, far', 'execute in minecraft:the_nether run tp Ada_1 10000000 64.25 -20', $new->line('place', 'Ada_1', ['x' => 1e7] + $there));
$is('place, old', 'tp Ada_1 10 64.25 -20', $old->line('place', 'Ada_1', ['world' => null] + $there));
$is('place, old with a world', 'world_old', $refused(fn () => $old->line('place', 'Ada_1', $there)));
$is('place, bedrock', 'execute in nether run tp "Ada B" 10 64.25 -20', $rock->line('place', 'Ada B', $there));
foreach ([['world' => "minecraft:x\nop Eve"], ['world' => 'minecraft:x run op Eve'], ['x' => 'NAN'], ['x' => 1e9], ['y' => '1;op'], ['z' => null], ['x' => "1\nop Eve"]] as $bad) {
    $is('no place: '.json_encode($bad), 'place', $refused(fn () => $new->line('place', 'Ada_1', $bad + $there)));
}
$is('damage', ['damage Ada_1 5', 'effect Ada_1 instant_damage 1 1 true', 'effect give Ada_1 minecraft:instant_damage 1 2 true'], [$new->line('damage', 'Ada_1', ['amount' => 5]), $old->line('damage', 'Ada_1', ['amount' => 12]), (new Commands(false, true, 2586))->line('damage', 'Ada_1', ['amount' => 24])]);
$is('damage, old, a step the effect has not', 'input', $refused(fn () => $old->line('damage', 'Ada_1', ['amount' => 5])));
$is('damage, too much', 'input', $refused(fn () => $new->line('damage', 'Ada_1', ['amount' => 1001])));
$is('experience', ['experience add Ada_1 -5 levels', 'minecraft:experience add Ada_1 30 points', 'xp -5L Ada_1', 'xp 30 Ada_1', 'xp -5L "Ada B"'], [$new->line('xp', 'Ada_1', ['amount' => -5, 'unit' => 'levels']), $paper->line('xp', 'Ada_1', ['amount' => 30, 'unit' => 'points']), $old->line('xp', 'Ada_1', ['amount' => -5, 'unit' => 'levels']), $old->line('xp', 'Ada_1', ['amount' => 30, 'unit' => 'points']), $rock->line('xp', 'Ada B', ['amount' => -5, 'unit' => 'levels'])]);
$is('experience, old, points back', 'xp_points', $refused(fn () => $old->line('xp', 'Ada_1', ['amount' => -5, 'unit' => 'points'])));
$is('protect', ['effect give Ada_1 minecraft:resistance infinite 4 true', 'effect clear Ada_1 minecraft:resistance', 'effect Ada_1 resistance 1000000 4 true', 'effect Ada_1 resistance 0', 'effect give Ada_1 minecraft:resistance 1000000 4 true'], [$new->line('protect', 'Ada_1', ['on' => true]), $new->line('protect', 'Ada_1'), $old->line('protect', 'Ada_1', ['on' => true]), $old->line('protect', 'Ada_1'), (new Commands(false, true, 2586))->line('protect', 'Ada_1', ['on' => true])]);
$is('kill', ['kill Ada_1', 'minecraft:kill Ada_1'], [$new->line('kill', 'Ada_1'), $paper->line('kill', 'Ada_1')]);
$is('kill everybody', 'name', $refused(fn () => $new->line('kill', '@a')));
$is('border', ['x' => 0.0, 'z' => 0.0, 'size' => 200.0], Game::border(['BorderSize' => 200.0]));
$is('no border', null, Game::border(['BorderSize' => 59999968.0]));

$lists = Body::statistics('{"stats":{"minecraft:custom":{"minecraft:walk_one_cm":123456,"minecraft:aviate_one_cm":500000,"minecraft:jump":9},"minecraft:used":{"minecraft:dirt":3,"mod:thing":9},"minecraft:killed":{"minecraft:zombie":2},"minecraft:mined":{"minecraft:stone":4}}}');
$is('lists of the statistics', [[['id' => 'aviate', 'count' => 5000], ['id' => 'walk', 'count' => 1234]], ['Thing (mod)', 'Dirt'], [['id' => 'minecraft:zombie', 'name' => 'Zombie', 'count' => 2]], [4]], [$lists['ways'], array_column($lists['used'], 'name'), $lists['killed'], array_column($lists['broken'], 'count')]);
$lists = Body::statistics('{"stat.walkOneCm":500,"stat.walkUnderWaterOneCm":300,"stat.mineBlock.minecraft.stone":7,"stat.useItem.minecraft.dirt":2,"stat.killEntity.Zombie":1}');
$is('lists before 1.13', [[['id' => 'walk', 'count' => 5], ['id' => 'walk_under_water', 'count' => 3]], ['Dirt'], ['Zombie'], ['Stone']], [$lists['ways'], array_column($lists['used'], 'name'), array_column($lists['killed'], 'name'), array_column($lists['broken'], 'name')]);

// Word for word what real servers said (1.12.2, 1.21.4, 26.1.2), so that a sentence we do not know shows up here and not on somebody's page.
foreach ([
    'damage' => ['Applied 5.0 damage to Ada_1', 'Applied effect Instant Damage to Ada_1', 'Given Instant Damage (ID 7) * 0 to Ada_1 for 1 seconds'],
    'xp' => ['Gave 5 experience levels to Ada_1', 'Gave -2 experience levels to Ada_1', 'Gave 30 experience points to Ada_1', 'Given 5 levels to Ada_1', 'Taken 2 levels from Ada_1', 'Given 30 experience to Ada_1'],
    'protect' => ['Applied effect Resistance to Ada_1', 'Removed effect Resistance from Ada_1', 'Given Resistance (ID 11) * 4 to Ada_1 for 1000000 seconds', 'Took Resistance from Ada_1'],
    'starve' => ['Applied effect Hunger to Ada_1', 'Given Hunger (ID 17) * 255 to Ada_1 for 6 seconds'],
    'place' => ['Teleported Ada_1 to 10.500000, 100.000000, -19.500000', 'Teleported Ada_1 to 10.5, 80.0, -19.5'],
    'kill' => ['Killed Ada_1'], 'save' => ['Saved the game', 'Saved the world'],
    'heal' => ['Applied effect Instant Health to Ada_1'], 'feed' => ['Applied effect Saturation to Ada_1'],
] as $action => $sentences) {
    foreach ($sentences as $sentence) {
        $is("$action: $sentence", [true, null], $judge($action, $sentence));
        $action === 'save' || $is("$action, about somebody else", [null, null], $judge($action, str_replace('Ada_1', 'Bob', $sentence)));
    }
}
foreach ([
    'left' => ['No entity was found', 'No player was found', "Entity 'Ada_1' cannot be found", "Player 'Ada_1' cannot be found"],
    'world' => ["Unknown dimension 'minecraft:nope'"], 'position' => ['Invalid position for teleport', 'The number you have entered (40000000.50) is too big, it must be at most 30000000'], 'invulnerable' => ['Target is invulnerable to the given damage type'],
    'without' => ["Target doesn't have the requested effect", "Couldn't take Resistance from Ada_1 as they do not have the effect"],
    'same' => ['Unable to apply this effect (target is either immune to effects, or has something stronger)'],
    'item' => ["Unknown item 'minecraft:nonsense'", 'There is no such item with name minecraft:nonsense'], 'much' => ['minecraft:ender_pearl can only stack up to 16', 'The number you have entered (500) is too big, it must be at most 64'],
    'version' => ['Unknown command. Try /help for a list of commands', 'Unknown or incomplete command, see below for error', 'Incorrect argument for command', 'Expected integer'],
] as $why => $sentences) {
    foreach ($sentences as $sentence) {
        $is($sentence, $why, Answers::why($sentence));
    }
}

echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);
