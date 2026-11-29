<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnisense\Contracts\Testing\BareTestCase;

/**
 * omnistate/france with no framework (omnisense/contracts' bare check): every
 * class of the package loaded in a PHP process of its own, and nothing
 * loaded from outside the package but omnisense/omnistate, omnisense/contracts and
 * what composer.json requires - no framework, no HTTP client, no
 * application, even where the tests' dependencies are installed beside it.
 */
final class BareTest extends BareTestCase
{
    protected static function entryClass(): string
    {
        return France::class;
    }

    /** What composer.json's require names: the files of those packages may load, nothing else. */
    protected static function requiredPackages(): array
    {
        $composer = json_decode((string) file_get_contents(\dirname(__DIR__).'/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        $require = \is_array($composer) && \is_array($composer['require'] ?? null) ? $composer['require'] : [];

        return array_values(array_filter(array_map(strval(...), array_keys($require)), static fn (string $package) => str_contains($package, '/')));
    }

    /** The core's folder too, wherever it is installed (a path repository's checkout in a harness). */
    protected static function coreDirs(): array
    {
        return [...parent::coreDirs(), self::dirOf(\Omnistate\Omnistate::class)];
    }
}
