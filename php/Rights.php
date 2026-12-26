<?php

declare(strict_types=1);

namespace Players;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Who may do what. Unless the owner of the panel says otherwise, a right of ours only counts together with the panel's right for the same thing. */
final class Rights
{
    public const array ACTIONS = [
        'message' => 'moderate', 'kick' => 'moderate', 'ban' => 'moderate', 'unban' => 'moderate', 'allow' => 'moderate', 'disallow' => 'moderate', 'whitelist' => 'moderate',
        'mode' => 'moderate', 'spawn' => 'moderate', 'to' => 'moderate', 'heal' => 'moderate', 'feed' => 'moderate',
        'op' => 'operator', 'deop' => 'operator',
        'give' => 'inventory', 'clear' => 'inventory',
        'place' => 'moderate', 'damage' => 'moderate', 'starve' => 'moderate', 'kill' => 'moderate', 'xp' => 'moderate', 'protect' => 'moderate', 'fly' => 'moderate', 'save' => 'moderate',
        'take' => 'inventory', 'amount' => 'inventory', 'put' => 'inventory',
    ];

    /** The choices of Plans, and what each of them stands for. Taking a ban or a rank back belongs to giving it. */
    public const array GROUPS = [
        'message' => ['message'], 'kick' => ['kick'], 'ban' => ['ban', 'unban'], 'whitelist' => ['allow', 'disallow', 'whitelist'], 'operator' => ['op', 'deop'],
        'gamemode' => ['mode'], 'teleport' => ['to', 'spawn', 'place'], 'care' => ['heal', 'feed'], 'give' => ['give'], 'clear' => ['clear'],
        'harm' => ['damage', 'starve', 'kill'], 'experience' => ['xp'], 'protect' => ['protect', 'fly'], 'items' => ['take', 'amount', 'put'], 'save' => ['save'],
    ];

    /** @return list<string> the actions Plans leaves open on this server; without Plans all of them */
    public static function open(Server $server): array
    {
        $groups = (array) Allowed::limit($server, 'actions', array_keys(self::GROUPS));

        return array_merge([], ...array_values(array_intersect_key(self::GROUPS, array_flip($groups))));
    }

    public static function may(User $user, Server $server, string $right, ?string $panel = null): bool
    {
        return $user->can("ext.players.$right", $server) && ($panel === null || ! Rules::get('strict') || $user->can($panel, $server));
    }

    public static function sees(User $user, Server $server): bool
    {
        return self::may($user, $server, 'view', 'file.read-content');
    }

    /** @return array<string, bool|list<string>> what the page offers now */
    public static function of(User $user, Server $server, string $state): array
    {
        $can = ['items' => self::sees($user, $server) && self::may($user, $server, 'inventory')];
        foreach (['moderate', 'operator', 'inventory'] as $right) {
            $can[$right] = self::sees($user, $server) && self::may($user, $server, $right, $state === 'offline' ? 'file.update' : 'control.console');
        }

        // A button is there only for what this person may do and the plan of this server has.
        $open = self::open($server);
        $can['actions'] = array_values(array_filter($open, fn (string $action): bool => $can[self::ACTIONS[$action]]));
        $can['closed'] = array_values(array_filter(array_keys(self::ACTIONS), fn (string $action): bool => $can[self::ACTIONS[$action]] && ! in_array($action, $open, true)));
        foreach (['moderate', 'operator', 'inventory'] as $right) {
            $can[$right] = array_any($can['actions'], fn (string $action): bool => self::ACTIONS[$action] === $right);
        }

        return $can;
    }
}
