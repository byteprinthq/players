<?php
// With Plans: what this extension does with a stand-in for \Plans\Plans. Writes nothing, needs no node.
// Run in a panel container, from a copy of this folder: php tests/plans.php
declare(strict_types=1);

require '/app/vendor/autoload.php';
spl_autoload_register(static fn (string $c) => str_starts_with($c, 'Players\\') && is_file($f = dirname(__DIR__).'/php/'.str_replace('\\', '/', substr($c, 8)).'.php') ? require $f : null);
// The stand-in stands before the panel starts, so that an installed Plans is never asked. Without Plans = not enabled.
eval('namespace Plans; class Plans { public static function open($e, $s): bool { return $GLOBALS["open"]; } public static function limit($e, $s, $k): mixed { return $GLOBALS["wire"][$k] ?? null; } }');
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$GLOBALS['enabled'] = [];
$app->instance(Pterodactyl\Services\Extensions\ExtensionRepository::class, new class extends Pterodactyl\Services\Extensions\ExtensionRepository
{
    public function __construct() {}
    public function enabled(): Illuminate\Support\Collection { return collect($GLOBALS['enabled']); }
    // The settings of the owner are not under test: every setting has its default.
    public function settings(string $id): Pterodactyl\Services\Extensions\ExtensionSettings { return new Pterodactyl\Services\Extensions\ExtensionSettings('wire-none'); }
});

$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$server = new Pterodactyl\Models\Server;
$server->forceFill(['id' => 987654321, 'uuid' => '00000000-0000-4000-8000-00000000wire', 'egg_id' => 1]);
/** Plans is installed from here on, saying what is given here. */
$plans = function (array $plan = [], bool $open = true): void {
    $GLOBALS['enabled'] = ['plans' => true];
    $GLOBALS['wire'] = $plan;
    $GLOBALS['open'] = $open;
};
$defaults = json_decode((string) file_get_contents(dirname(__DIR__).'/plans.json'), true)['limits'];
use Players\{Allowed, Rights};

$user = (new Pterodactyl\Models\User)->forceFill(['id' => 1, 'root_admin' => true]);
$all = array_keys(Rights::ACTIONS);
$same = function (array $a): array { sort($a); return $a; };

$is('every action belongs to a choice', $same($all), $same(array_merge([], ...array_values(Rights::GROUPS))));
$is('the choices of plans.json are those', array_keys(Rights::GROUPS), $defaults['actions']['default']);
$is('without Plans: everything', $same($all), $same(Rights::open($server)));
$is('without Plans the default of plans.json', $defaults['actions']['default'], Allowed::limit($server, 'actions', $defaults['actions']['default']));
$plans(['actions' => ['ban', 'whitelist']]);
$is('only what is ticked', ['ban', 'unban', 'allow', 'disallow', 'whitelist'], Rights::open($server));
$can = Rights::of($user, $server, 'running');
$is('the page gets the same list', ['ban', 'unban', 'allow', 'disallow', 'whitelist'], $can['actions']);
$is('nothing of operators', false, $can['operator']);
$is('nothing of the inventory', false, $can['inventory']);
$is('looking at items stays', true, $can['items']);
$plans(['actions' => []]);
$is('nothing ticked', [], Rights::open($server));
$code = (string) file_get_contents(dirname(__DIR__).'/php/DoingController.php');
$is('refused before anything is done', 1, preg_match("/Rights::open\(\\\$server\).*?new Refused\('closed', 403\).*?Game::of/s", $code));

// What the plan has not is named, for Minecraft and the other games alike, and refused.
$GLOBALS['enabled'] = ['plans' => true];
$GLOBALS['open'] = true;
$GLOBALS['wire'] = ['actions' => ['kick']];
$can = Players\Rights::of($user, $server, 'running');
$is('only kick is open', ['kick'], $can['actions']);
$is('the rest is said to be closed', true, in_array('ban', $can['closed'], true) && in_array('give', $can['closed'], true) && ! in_array('kick', $can['closed'], true));
$profile = Players\Others\Profiles::all()['rust'];
$features = (new ReflectionMethod(Players\Others\Games::class, 'features'))->invoke(new Players\Others\Games($server, $profile), $user, 'running', null);
$is('rust kick on, ban closed', ['on', 'closed'], [$features['kick']['state'], $features['ban']['state']]);
$GLOBALS['enabled'] = [];
$features = (new ReflectionMethod(Players\Others\Games::class, 'features'))->invoke(new Players\Others\Games($server, $profile), $user, 'running', null);
$is('without Plans all open', 'on', $features['ban']['state']);

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
