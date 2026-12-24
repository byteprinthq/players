<?php

declare(strict_types=1);

namespace Players\Others;

/** A way to say something to a running game and to hear what it says. */
interface Way
{
    /**
     * @param  callable(list<string>): bool  $done  whether the answer is complete
     * @return list<string> the lines of the answer
     */
    public function ask(string $command, callable $done): array;
}
