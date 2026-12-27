<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;

/**
 * A typed arbitrary as a source of `mixed`, which is all a compiled schema
 * promises. The type parameter of `ArbitraryInterface` is invariant, so the
 * widening has to be said once, and it is said here.
 *
 * @internal
 */
final readonly class AnyValue
{
    /**
     * @template T
     * @param ArbitraryInterface<T> $arbitrary
     * @return ArbitraryInterface<mixed>
     */
    public static function of(ArbitraryInterface $arbitrary): ArbitraryInterface
    {
        /** @var ArbitraryInterface<mixed> $any */
        $any = $arbitrary;

        return $any;
    }
}
