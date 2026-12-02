<?php

declare(strict_types=1);

namespace DemoApi;

final readonly class Money
{
    /** An amount travels as text with two decimals, "129.90", never as a float. */
    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
