<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Console\Scheduling\Schedule;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class PlayersProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        // Another extension may have put its own loader around it, which hands this on.
        if (is_callable([$loader, 'addPath'])) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), Rules::form()));
        $this->registerPermissions((string) trans('ext-players::settings.rights'), [
            'view' => (string) trans('ext-players::settings.right_view'),
            'inventory' => (string) trans('ext-players::settings.right_inventory'),
            'moderate' => (string) trans('ext-players::settings.right_moderate'),
            'operator' => (string) trans('ext-players::settings.right_operator'),
        ]);
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), PlayersController::known(...));
        // One short question a minute to our own tables, and nothing more while no ban is over. The nodes are asked in the queue.
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->call(function (): void {
                Lift::dispatch();
            })->everyMinute()->when(Timed::waits(...))->name('players:lift');
        });
    }
}
