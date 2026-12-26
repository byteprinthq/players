<?php

// The other games, without a panel: profiles, reading answers, building commands, the two remote protocols. php tests/others.php
declare(strict_types=1);

use Players\Others\Answers;
use Players\Others\BattlEyeWay;
use Players\Others\Line;
use Players\Others\Profiles;
use Players\Others\RconWay;
use Players\Others\Setup;
use Players\Refused;

spl_autoload_register(static fn (string $c) => str_starts_with($c, 'Players\\') && is_file($f = dirname(__DIR__).'/php/'.str_replace('\\', '/', substr($c, 8)).'.php') ? require $f : null);

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$stop = function (callable $run): ?string {
    try {
        $run();
    } catch (Refused $refused) {
        return $refused->getMessage();
    }

    return null;
};

// Every file in resources/games is a profile that passes the check, and each has words for what it lacks.
$all = Profiles::all();
$files = glob(dirname(__DIR__).'/resources/games/*.json');
$is('every profile passes', count($files), count($all));
$words = require dirname(__DIR__).'/resources/lang/en/ui.php';
foreach ($all as $id => $profile) {
    $is("$id checked", null, Profiles::wrong($profile));
    foreach ($profile['missing'] ?? [] as $what => $why) {
        $is("$id words for $what", [true, true], [isset($words['o']["m_$what"]), isset($words['o']["miss_$why"])]);
    }
    foreach ($profile['notes'] ?? [] as $note) {
        $is("$id words for note $note", true, isset($words['o']["note_$note"]));
    }
}

// Which game a server is.
$find = fn (string $egg, array $variables = []): ?string => Profiles::find($all, $egg, $variables)['id'] ?? null;
foreach (['Rust' => 'rust', 'Project Zomboid' => 'zomboid', 'ARK: Survival Evolved' => 'ark-se', 'ARK: Survival Ascended' => 'ark-sa', 'Palworld' => 'palworld', '7 Days to Die' => '7dtd',
    'Counter-Strike 2' => 'cs2', "Garry's Mod" => 'gmod', 'Team Fortress 2' => 'tf2', 'Factorio' => 'factorio', 'Unturned' => 'unturned', 'Valheim Vanilla' => 'valheim', "Don't Starve Together" => 'dst',
    'TShock' => 'terraria', 'Conan Exiles' => 'conan', 'DayZ' => 'dayz', 'Arma Reforger' => 'reforger', 'Squad' => 'squad', 'FiveM' => 'fivem', 'Vanilla Minecraft' => null, 'Paper' => null, 'Rusty Bot' => null,
    'Node.js generic' => null, 'Terraria' => null, 'Squadron' => null] as $egg => $want) {
    $is("egg $egg", $want, $find($egg));
}
$is('the id at Steam wins over the name', 'gmod', $find('My Rust server', ['SRCDS_APPID' => '4020']));
$is('an unknown id falls back to the name', 'rust', $find('Rust', ['SRCDS_APPID' => '999']));

// Reading who is on, with the answer as documented.
$read = fn (string $game, string $text): array => Answers::people($all[$game]['list'], Answers::plain(explode("\n", $text), $all[$game]['strip'] ?? null));
$names = fn (array $found): array => [$found['how'], array_column($found['people'], 'name'), array_column($found['people'], 'id'), array_column($found['people'], 'slot')];
$is('rust', ['ok', ['Ada'], ['76561198000000001'], [null]], $names($read('rust', "[12:00] saved\n[\n  {\n    \"SteamID\": \"76561198000000001\",\n    \"DisplayName\": \"Ada\",\n    \"Ping\": 20,\n    \"ConnectedSeconds\": 60,\n    \"VoiationLevel\": 0.0\n  }\n]")));
$is('rust nobody', ['ok', [], [], []], $names($read('rust', "[\n]")));
$is('rust nonsense', ['raw', [], [], []], $names($read('rust', 'Command playerlist not found')));
$is('rust nothing', 'silent', $read('rust', '')['how']);
$is('zomboid', ['ok', ['Ada Lovelace', 'Benno'], [null, null], [null, null]], $names($read('zomboid', "Players connected (2): \n-Ada Lovelace\n-Benno")));
$is('zomboid nobody', ['ok', [], [], []], $names($read('zomboid', 'Players connected (0): ')));
$is('zomboid asked twice', ['Benno'], array_column($read('zomboid', "Players connected (1): \n-Old\nPlayers connected (1): \n-Benno")['people'], 'name'));
$is('ark', ['ok', ['Ada, the Bold', 'Benno'], ['76561198000000001', '76561198000000002'], ['0', '1']], $names($read('ark-se', "0. Ada, the Bold, 76561198000000001 \n1. Benno, 76561198000000002")));
$is('ark nobody', ['ok', [], [], []], $names($read('ark-se', 'No Players Connected ')));
$is('ark ascended', ['ok', ['Ada'], ['0002a10186d9424436bf2f1c65c8da1c'], ['0']], $names($read('ark-sa', '0. Ada, 0002a10186d9424436bf2f1c65c8da1c')));
$is('palworld', ['ok', ['Ada, Countess'], ['76561198000000000'], [null]], $names($read('palworld', "name,playeruid,steamid\nAda, Countess,1234567890,76561198000000000")));
$is('palworld nobody', ['ok', [], [], []], $names($read('palworld', 'name,playeruid,steamid')));
$seven = "2026-12-23T10:00:00 12.3 INF Time: 1.00m FPS: 40\n0. id=171, Lost, pos=(342.4, 49.0, -541.9), rot=(0.0, 194.1, 0.0), remote=True, health=112, deaths=10, zombies=225, players=3, score=175, level=12, pltfmid=Steam_76561198025499751, crossid=EOS_00020abc, ip=203.0.113.4, ping=13\nTotal of 1 in the game";
$is('7 days', ['ok', ['Lost'], ['Steam_76561198025499751'], ['171']], $names($read('7dtd', $seven)));
$is('7 days ping', 13, $read('7dtd', $seven)['people'][0]['ping']);
$cs = "---------players--------\n  id     time ping loss      state   rate adr name\n       2    01:08   26    0     active 786432 192.168.1.10:27005 'Sune'\n       1      BOT    0    0     active      0 'Bot Albert'\n 65535 [NoChan]    0    0     challenging  0unknown ''\n#end";
$is('cs2', ['ok', ['Sune'], [null], ['2']], $names($read('cs2', $cs)));
$status = "hostname: x\n# userid name                uniqueid            connected ping loss state  adr\n#      2 \"Ada \"the\" 1st\"      [U:1:22202]         05:12       40    0 active 203.0.113.7:27005\n#      3 \"Benno\"             STEAM_0:1:123       1:05:12     50    0 active 203.0.113.8:27005";
foreach (['gmod', 'tf2'] as $game) {
    $is($game, ['ok', ['Ada "the" 1st', 'Benno'], ['[U:1:22202]', 'STEAM_0:1:123'], ['2', '3']], $names($read($game, $status)));
}
$is('factorio', ['ok', ['Zed', 'Ada'], [null, null], [null, null]], $names($read('factorio', "Online players (2):\n  Zed (online)\n  Ada (online)")));
$is('factorio nobody', ['ok', [], [], []], $names($read('factorio', 'Online players (0):')));
$is('dst', ['ok', ['Wilson P'], ['KU_abc123XY'], [null]], $names($read('dst', "[00:12:01]: [1] (KU_abc123XY) Wilson P <wilson>")));
$is('dst silent', 'silent', $read('dst', '')['how']);
$is('unturned is shown as it came', 'raw', $read('unturned', 'Ada, Benno')['how']);
$is('a changed format is shown as it came', ['raw', []], [$read('ark-se', 'PlayerName=Ada;Id=1')['how'], $read('ark-se', 'PlayerName=Ada;Id=1')['people']]);
$is('addresses are taken out', ['Ada from (address) and (address)'], Answers::shown(['Ada from 203.0.113.4:27015 and 2001:db8:0:0:0:0:0:1', 'password=hunter2', 'sv_licenseKey x', '  ']));
$is('colours are taken out', ['Ada'], Answers::plain(["\e[32mAda\e[0m\r"]));
$is('a list file', [['76561198000000001', 'Ada', 'cheating']], array_map(fn (array $one): array => [$one['id'], $one['name'], $one['reason']], Answers::entries($all['rust']['lists']['bans']['line'], ['banid 76561198000000001 "Ada" "cheating"', 'echo hi'])));
$is('squad bans', [['76561198000000001', '0', 'tk']], array_map(fn (array $one): array => [$one['id'], $one['until'], $one['reason']], Answers::entries($all['squad']['lists']['bans']['line'], ['Admin [SteamID 1] Banned:76561198000000001:0 //tk'])));
$is('dayz bans', [['0', '331e64806b30277076963283eea16438', 'perm']], array_map(fn (array $one): array => [$one['num'], $one['id'], $one['until']], Answers::entries($all['dayz']['lists']['bans']['line'], ['0  331e64806b30277076963283eea16438 perm destruction', 'IP Bans:'])));

// Building commands: a value stays a value.
$line = fn (string $game, string $action, array $values): string => Line::of($all[$game]['actions'][$action]['run'][0], $values, $all[$game]);
$is('rust ban', 'banid 76561198000000001 "Ada Lovelace" "grief, again" 24', $line('rust', 'ban', ['id' => '76561198000000001', 'name' => 'Ada Lovelace', 'reason' => 'grief, again', 'time' => '24']));
$is('rust ban for good', 'banid 76561198000000001 "Ada" ""', $line('rust', 'ban', ['id' => '76561198000000001', 'name' => 'Ada', 'reason' => '', 'time' => '']));
$is('brackets fall away', 'kickuser "Ada"', $line('zomboid', 'kick', ['name' => 'Ada', 'reason' => '']));
$is('unturned splits at slashes', 'Kick John Smith/too loud', $line('unturned', 'kick', ['name' => 'John Smith', 'reason' => 'too loud']));
$is('spaces are underscores for palworld', 'Broadcast back_in_five', $line('palworld', 'message', ['text' => 'back in five']));
$is('a text may have semicolons for factorio', '/shout a; b', $line('factorio', 'message', ['text' => 'a; b']));
foreach ([
    ['zomboid', 'kick', ['name' => 'x" quit "', 'reason' => ''], 'unsafe_name'],
    ['zomboid', 'kick', ['name' => "Ada\nquit", 'reason' => ''], 'unsafe_name'],
    ['zomboid', 'kick', ['name' => "Ada\u{2028}quit", 'reason' => ''], 'unsafe_name'],
    ['zomboid', 'kick', ['name' => 'Ada\\', 'reason' => ''], 'unsafe_name'],
    ['zomboid', 'kick', ['name' => '', 'reason' => ''], 'unsafe_name'],
    ['zomboid', 'kick', ['name' => 'Ada', 'reason' => 'x" -ip'], 'unsafe_text'],
    ['factorio', 'kick', ['name' => 'Ada Lovelace', 'reason' => ''], 'space_name'],
    ['factorio', 'ban', ['name' => "Ada\r/promote eve", 'reason' => ''], 'unsafe_name'],
    ['cs2', 'message', ['text' => 'hi; quit'], 'unsafe_text'],
    ['cs2', 'kick', ['slot' => '2', 'reason' => 'bye;rcon_password x'], 'unsafe_text'],
    ['gmod', 'message', ['text' => "hi\nquit"], 'unsafe_text'],
    ['dst', 'message', ['text' => 'x") c_shutdown() --'], 'unsafe_text'],
    ['dst', 'kick', ['id' => 'KU_x") os.exit() ("'], 'unsafe_name'],
    ['unturned', 'kick', ['name' => 'Ada/Shutdown', 'reason' => ''], 'unsafe_name'],
    ['7dtd', 'message', ['text' => 'a" shutdown "'], 'unsafe_text'],
    ['rust', 'message', ['text' => str_repeat('x', 600)], 'text'],
    ['rust', 'kick', ['id' => '1', 'reason' => "a\x1b[2Jb"], 'unsafe_text'],
] as $n => [$game, $action, $values, $want]) {
    $is("unsafe $n $game $action", $want, $stop(fn () => $line($game, $action, $values)));
}
$is('a placeholder in a value is not filled', 'say {id} {text}', $line('rust', 'message', ['text' => '{id} {text}', 'id' => 'x']));

// Profiles of the owner.
$own = fn (array $change = []): string => (string) json_encode([array_replace(['id' => 'mygame', 'name' => 'My game', 'way' => 'console', 'match' => ['eggs' => ['my game']], 'list' => ['command' => 'who', 'line' => '^player (?<name>.+)$'], 'actions' => ['kick' => ['run' => ['boot {name}']]]], $change)]);
$is('a good one', null, Profiles::complaint($own()));
$is('it is found', 'mygame', Profiles::find(Profiles::all($own()), 'My Game v2', [])['id'] ?? null);
$is('it may replace one of ours', 'Mine', Profiles::all($own(['id' => 'rust', 'name' => 'Mine']))['rust']['name']);
foreach ([['way' => 'rcon'], ['connect' => ['files' => ['x']]], ['lists' => []], ['id' => 'A B'], ['match' => []], ['match' => ['eggs' => ['(']]], ['actions' => ['shutdown' => ['run' => ['quit']]]],
    ['actions' => ['kick' => ['run' => ["a\nb"]]]], ['actions' => ['kick' => ['run' => ['x {password}']]]], ['actions' => ['kick' => ['run' => ['a', 'b', 'c', 'd']]]], ['actions' => ['kick' => ['edit' => 'bans']]],
    ['list' => ['command' => 'who', 'line' => '(?<name>']], ['list' => ['command' => "who\nstop"]], ['actions' => ['ban' => ['run' => ['b {name}'], 'time' => ['form' => '{hours}; quit']]]]] as $n => $change) {
    $is("bad profile $n", true, Profiles::complaint($own($change)) !== null);
    $is("bad profile $n is not used", false, isset(Profiles::all($own($change))['mygame']));
}
foreach (['{', '{"a":1}', 'x', str_repeat(' ', 2).'[1]'] as $n => $bad) {
    $is("not a list $n", true, Profiles::complaint($bad) !== null);
}

$is('settings files', ['RconEnabled' => '1', 'RconPassword' => 'a b'], Setup::settings("[Other]\nRconPassword=no\n[RconPlugin]\nRconEnabled=1\n;x=y\nRconPassword=\"a b\"\n", 'RconPlugin'));
$is('battleye settings', ['RConPassword' => 'secret', 'RConPort' => '2305'], Setup::settings("// comment\r\nRConPassword secret\r\nRConPort 2305\r\n"));

// The two protocols, against pretended servers.
$fake = function (string $kind, int $port, string $secret) {
    @unlink(__DIR__."/fake-$port.log");
    $process = proc_open([PHP_BINARY, __DIR__.'/fake.php', $kind, (string) $port, $secret], [], $pipes);
    // A busy machine needs its time to start it.
    usleep(1_500_000);

    return $process;
};
$running = [$fake('rcon', 45801, 'secret'), $fake('battleye', 45802, 'secret')];
try {
    $done = fn (): bool => true;
    $lines = (new RconWay(['127.0.0.1'], 45801, 'secret'))->ask('listplayers', $done);
    $is('rcon answer', 'Ada the Bold', $read('conan', implode("\n", $lines))['people'][0]['character']);
    $is('squad answer', ['ok', ['Benno'], ['76561198000000001'], ['7']], $names($read('squad', implode("\n", (new RconWay(['127.0.0.1'], 45801, 'secret'))->ask('ListPlayers', $done)))));
    $is('rcon wrong password', 'wrong_password', $stop(fn () => (new RconWay(['127.0.0.1'], 45801, 'nope'))->ask('listplayers', $done)));
    $is('rcon nobody there', 'unreachable', $stop(fn () => (new RconWay(['127.0.0.1'], 45809, 'x'))->ask('x', $done)));
    $lines = (new BattlEyeWay(['127.0.0.1'], 45802, 'secret'))->ask('players', $done);
    $is('battleye, in pieces', ['ok', ['Ada Lovelace', 'Cleo'], ['331e64806b30277076963283eea16438', '0123456789abcdef0123456789abcdef'], ['0', '1']], $names($read('dayz', implode("\n", $lines))));
    $is('battleye wrong password', 'wrong_password', $stop(fn () => (new BattlEyeWay(['127.0.0.1'], 45802, 'nope'))->ask('players', $done)));
    $is('battleye nobody there', 'unreachable', $stop(fn () => (new BattlEyeWay(['127.0.0.1'], 45808, 'x'))->ask('players', $done)));
} finally {
    foreach ($running as $process) {
        proc_terminate($process);
    }
    array_map(unlink(...), glob(__DIR__.'/fake-*.log') ?: []);
}

// A quiet server that printed nothing but the same answer: the console looks unchanged, and still holds the answer.
$round = ['> players', 'Players connected (2): ', '-Ada', '-Benno'];
$full = array_merge(...array_fill(0, 25, $round));
$is('an evenly repeating console still has its answer', ['Ada', 'Benno'], array_column(Players\Others\Answers::people($all['zomboid']['list'], Players\Others\ConsoleWay::repeated($full))['people'], 'name'));
$is('a half full console is not taken for an answer', [], Players\Others\ConsoleWay::repeated(array_slice($full, 0, 60)));
$is('a console with other lines neither', [], Players\Others\ConsoleWay::repeated([...array_slice($full, 0, -1), 'World saved']));

// Which game a server is: the egg as the games' stock eggs write it, the same egg renamed, and servers of other games.
// [name of the egg, start command, image, variables]; written after the eggs people use, none of them was run.
$stock = [
    'rust' => ['Rust', './RustDedicated -batchmode +server.port {{SERVER_PORT}}', 'ghcr.io/pterodactyl/games:rust', ['SRCDS_APPID' => '258550']],
    'zomboid' => ['Project Zomboid', './start-server.sh -port {{SERVER_PORT}} -servername "{{SERVER_NAME}}"', 'ghcr.io/parkervcp/steamcmd:debian', ['SRCDS_APPID' => '380870']],
    'ark-se' => ['Ark: Survival Evolved', 'cd ShooterGame/Binaries/Linux && ./ShooterGameServer {{SERVER_MAP}}?listen', 'quay.io/parkervcp/pterodactyl-images:debian_source', ['SRCDS_APPID' => '376030']],
    'ark-sa' => ['ARK: Survival Ascended', 'proton run ./ShooterGame/Binaries/Win64/ArkAscendedServer.exe {{SERVER_MAP}}?listen', 'ghcr.io/parkervcp/steamcmd:proton', ['SRCDS_APPID' => '2430930']],
    'palworld' => ['Palworld', './Pal/Binaries/Linux/PalServer-Linux-Shipping Pal -port={{SERVER_PORT}}', 'ghcr.io/parkervcp/steamcmd:debian', ['SRCDS_APPID' => '2394010']],
    '7dtd' => ['7 Days To Die', './7DaysToDieServer.x86_64 -configfile=serverconfig.xml', 'ghcr.io/parkervcp/games:7dtd', ['SRCDS_APPID' => '294420']],
    'cs2' => ['Counter-Strike 2', './game/bin/linuxsteamrt64/cs2 -dedicated +map {{SRCDS_MAP}}', 'registry.gitlab.steamos.cloud/steamrt/sniper', ['SRCDS_APPID' => '730']],
    'gmod' => ['Garrys Mod', './srcds_run -game garrysmod -console -port {{SERVER_PORT}}', 'ghcr.io/pterodactyl/games:source', ['SRCDS_APPID' => '4020']],
    'tf2' => ['Team Fortress 2', './srcds_run -game tf -console -port {{SERVER_PORT}}', 'ghcr.io/pterodactyl/games:source', ['SRCDS_APPID' => '232250']],
    'factorio' => ['Factorio', './bin/x64/factorio --port {{SERVER_PORT}} --start-server saves/{{SAVE_NAME}}.zip', 'ghcr.io/parkervcp/yolks:debian', ['FACTORIO_VERSION' => 'latest']],
    'unturned' => ['Unturned', './Unturned_Headless.x86_64 -batchmode +secureserver/{{SERVER_NAME}}', 'ghcr.io/parkervcp/games:source', ['SRCDS_APPID' => '1110390']],
    'valheim' => ['Valheim', './valheim_server.x86_64 -name "{{SERVER_NAME}}" -port {{SERVER_PORT}}', 'ghcr.io/parkervcp/games:valheim', ['SRCDS_APPID' => '896660']],
    'dst' => ["Don't Starve Together", './bin64/dontstarve_dedicated_server_nullrenderer_x64 -shard Master', 'ghcr.io/parkervcp/steamcmd:debian', ['SRCDS_APPID' => '343050']],
    'terraria' => ['TShock', './TShock.Server -port {{SERVER_PORT}}', 'ghcr.io/parkervcp/yolks:dotnet_6', ['TSHOCK_VERSION' => 'latest']],
    'conan' => ['Conan Exiles', 'xvfb-run wine64 ./ConanSandbox/Binaries/Win64/ConanSandboxServer-Win64-Test.exe', 'ghcr.io/parkervcp/yolks:wine_latest', ['SRCDS_APPID' => '443030']],
    'dayz' => ['DayZ', './DayZServer -port={{SERVER_PORT}} -config=serverDZ.cfg', 'ghcr.io/parkervcp/games:dayz', ['SRCDS_APPID' => '223350']],
    'reforger' => ['Arma Reforger', './ArmaReforgerServer -config ./config.json', 'ghcr.io/parkervcp/steamcmd:debian', ['SRCDS_APPID' => '1874900']],
    'squad' => ['Squad', './SquadGameServer.sh Port={{SERVER_PORT}}', 'ghcr.io/parkervcp/steamcmd:debian', ['SRCDS_APPID' => '403240']],
    'fivem' => ['FiveM', '$(pwd)/alpine/opt/cfx-server/ld-musl-x86_64.so.1 $(pwd)/alpine/opt/cfx-server/FXServer +exec server.cfg', 'ghcr.io/parkervcp/games:fivem', ['FIVEM_LICENSE' => 'x']],
];
$all = Profiles::all();
$is('every profile has its case', array_keys($all), array_values(array_intersect(array_keys($all), array_keys($stock))));
$which = fn (string $name, string $start, string $image, array $variables, array $marks = [], ?string $chosen = null): ?string => Profiles::find($all, $name, $variables, $start, $image, $marks, $chosen)['id'] ?? null;
foreach ($stock as $id => [$name, $start, $image, $variables]) {
    $is("$id as it is", $id, $which($name, $start, $image, $variables));
    $is("$id renamed", $id, $which('My server', $start, $image, $variables));
    $is("$id renamed, only its start command", $id, $which('My server', $start, '', []));
    $is("$id renamed, copied from a Minecraft egg", $id, $which('My server', $start, $image, $variables, ['eula', 'java_version']));
}
// The try-out servers as they stand on the test panel: renamed, copied from a Minecraft egg, started by Python.
$is('try-out FiveM', 'fivem', $which('FiveM try-out', 'python /home/container/fivem.py +set sv_licenseKey {{FIVEM_LICENSE}} +exec server.cfg', '~byteprint-cfxtools-test:1', [], ['eula']));
$is('try-out Zomboid', 'zomboid', $which('Knox', 'python pz.py -servername "{{SERVER_NAME}}" -game ProjectZomboid', '~byteprint-zomboid-test:1', [], ['eula']));
$is('try-out ARK', 'ark-se', $which('The Island', 'python ark.py ShooterGameServer {{SERVER_MAP}}?listen -server', '~byteprint-ark-test:1', [], ['eula']));
$others = [
    'Arma 3' => ['Arma 3', './arma3server_x64 -port={{SERVER_PORT}} -config=server.cfg', 'ghcr.io/parkervcp/games:arma3', ['SRCDS_APPID' => '233780'], []],
    'PixARK' => ['PixARK', 'wine ./ShooterGame/Binaries/Win64/PixARKServer.exe', 'ghcr.io/parkervcp/yolks:wine_latest', ['SRCDS_APPID' => '824360'], []],
    'Paper' => ['Paper', 'java -Xmx{{SERVER_MEMORY}}M -jar {{SERVER_JARFILE}}', 'ghcr.io/pterodactyl/yolks:java_21', [], ['eula']],
    'a Minecraft pack named after a game' => ['Valheim and Conan modpack', 'java -jar server.jar', 'ghcr.io/pterodactyl/yolks:java_17', [], ['eula']],
    'Bedrock' => ['Vanilla Bedrock', './bedrock_server', 'ghcr.io/parkervcp/yolks:debian', [], ['eula']],
    'vanilla Terraria' => ['Terraria Vanilla', './TerrariaServer.bin.x86_64 -config serverconfig.txt', 'ghcr.io/parkervcp/games:terraria', ['TERRARIA_VERSION' => 'latest'], []],
    'another Source game' => ['Left 4 Dead 2', './srcds_run -game left4dead2', 'ghcr.io/pterodactyl/games:source', ['SRCDS_APPID' => '222860'], []],
    'a bot' => ['Node.js bot', 'node {{BOT_JS_FILE}}', 'ghcr.io/parkervcp/yolks:nodejs_20', [], []],
];
foreach ($others as $what => [$name, $start, $image, $variables, $marks]) {
    $is("$what is none of ours", null, $which($name, $start, $image, $variables, $marks));
}
$is("Plans' owner said what it is", 'rust', $which('My server', 'python /game.py', '', [], ['eula'], 'rust'));
$is("Plans' owner said Minecraft", null, $which('Rust', './RustDedicated', '', [], [], 'minecraft-java'));
$is("Plans' word Source stands for no one game", 'gmod', $which('x', './srcds_run -game garrysmod', '', [], [], 'source'));

// Plans recognises games by itself: it has to say the same, renamed or not. Its names differ for Garry's Mod, TF2 and Reforger.
$plans = array_find([dirname(__DIR__, 2).'/plans/php/Game.php', '/app/extensions/plans/php/Game.php'], fn (string $file): bool => is_file($file));
if ($plans !== null) {
    require $plans;
    $named = ['gmod' => ['garrysmod'], 'tf2' => ['source', 'other'], 'reforger' => ['arma']];
    foreach ($stock as $id => [$name, $start, $image]) {
        $said = Plans\Game::guess([], [], $start, $image, 'My server');
        // What Plans does not tell from these signs stays "other" there: closed until opened, never another game.
        in_array($said, ['other', 'bot'], true) || $is("Plans says the same of $id", true, in_array($said, $named[$id] ?? [$id], true));
        $said === 'other' || $said === 'bot' ? print("note: Plans does not recognise a renamed $id by itself\n") : null;
    }
}

echo $wrong === 0 ? "$asked right\n" : "$wrong of $asked wrong\n";
exit($wrong === 0 ? 0 : 1);
