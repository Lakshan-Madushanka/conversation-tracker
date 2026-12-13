<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What one ai:sync-pricing run did, so the command and the tests read the
 * result instead of scraping log output.
 *
 * @param  list<string>  $applied  one label per inserted rate row
 * @param  list<string>  $blocked  one label per change held for admin review
 */
final readonly class PricingSyncOutcome
{
    /**
     * @param  list<string>  $applied  one label per inserted rate row
     * @param  list<string>  $blocked  one label per change held for admin review
     */
    public function __construct(
        public bool $failed = false,
        public ?string $failure = null,
        public array $applied = [],
        public array $blocked = [],
        public ?string $version = null,
    ) {}
}
