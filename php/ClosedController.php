<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Players\Others\Profiles;
use Pterodactyl\Models\Server;

/** Asked only where Plans has closed Players: is this a server of a game the owner of the panel described themselves? Administrators only. */
final class ClosedController
{
    public function __invoke(Request $request, string $uuid): JsonResponse
    {
        abort_unless((bool) $request->user()->root_admin, 403);
        $profile = Profiles::of(Server::query()->where('uuid', $uuid)->firstOrFail());

        return new JsonResponse(['here' => ! empty($profile['own'])]);
    }
}
