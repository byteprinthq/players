<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Asks the nodes for the bans that are over, in the queue: a node that is slow or away must not hold up the panel's minute. One for all servers. */
final class Lift implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    /** Above everything Timed::run() can need, below the time after which the queue would hand it out again (90). */
    public int $timeout = 80;

    public string $queue = 'standard';

    /** When a worker dies with it, the next one may come after this time. */
    public int $uniqueFor = 120;

    public function handle(): void
    {
        gc_collect_cycles(); // What the jobs before left lying: one worker serves the whole panel.
        // Shorter than for somebody who waits at a page: an answer that takes longer comes the next time.
        $usual = config('pterodactyl.guzzle');
        config(['pterodactyl.guzzle' => ['timeout' => 5, 'connect_timeout' => 3] + (array) $usual]);
        try {
            Timed::run();
        } finally {
            config(['pterodactyl.guzzle' => $usual]);
        }
    }
}
