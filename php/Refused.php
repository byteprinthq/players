<?php

declare(strict_types=1);

namespace Players;

use RuntimeException;

/** Something cannot be done. The message is a word the page has a sentence for (resources/lang, "stop"). */
final class Refused extends RuntimeException
{
    public function __construct(string $word, public readonly int $status = 409, public readonly string $about = '')
    {
        parent::__construct($word);
    }
}
