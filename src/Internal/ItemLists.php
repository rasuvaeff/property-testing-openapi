<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Lists whose items are not plain values of their schema: the parts of a
 * multipart body, the events of a stream. The caller builds an item, this
 * keeps the length and the schema of every position.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class ItemLists
{
    /** How many items a list has when the document sets no bound. */
    private const int BUDGET = 6;

    private const array KEYWORDS = [
        '$defs', '$schema', '$comment', 'type', 'items', 'prefixItems', 'minItems', 'maxItems',
        'title', 'description', 'example', 'examples', 'default', 'deprecated',
    ];

    /**
     * @template T
     * @param string $subject the body, as a refusal names it
     * @param Schema $schema the schema of the list
     * @param int<0, 1> $floor the fewest items the wire can carry
     * @param int<0, max> $special how many positions the caller treats on their own, whatever the schema says
     * @param \Closure(int, mixed): ArbitraryInterface<T> $item an item by its position and its schema
     * @return ArbitraryInterface<list<T>>
     */
    public static function arbitrary(string $subject, array $schema, int $floor, int $special, \Closure $item): ArbitraryInterface
    {
        $unsupported = array_key_first(array_diff_key($schema, array_flip(self::KEYWORDS)));
        if ($unsupported !== null) {
            throw UnsupportedGeneration::forSchema(sprintf('"%s" of %s is not supported', $unsupported, $subject));
        }
        $prefix = array_values(CaseMaps::arrayOf($schema['prefixItems'] ?? null));
        /** @var bool|array<array-key, mixed> $items */
        $items = $schema['items'] ?? true;
        $special = max(count($prefix), $special);
        $min = max($floor, self::bound($schema, 'minItems') ?? 0);
        $max = min(self::bound($schema, 'maxItems') ?? PHP_INT_MAX, max($min, $special + 1, self::BUDGET));
        if ($items === false) {
            $max = min($max, count($prefix));
        }
        if ($min > $max) {
            throw UnsupportedGeneration::forSchema(sprintf('%s has at least %d item(s), and its schema admits no list that long', $subject, $min));
        }
        $drawn = [];
        for ($position = 0; $position < min($special, $max); ++$position) {
            $drawn[] = $item($position, $prefix[$position] ?? $items);
        }
        if ($max > $special) {
            $drawn = [...$drawn, ...array_fill(0, $max - $special, $item($special, $items))];
        }

        /** @var ArbitraryInterface<list<T>> $list */
        $list = Gen::flatMap(
            Gen::intBetween($min, $max),
            static fn(int $count): ArbitraryInterface => $count === 0 ? Gen::constant(value: []) : Gen::tuple(...array_slice($drawn, 0, $count)),
        );

        return $list;
    }

    /** @param Schema $schema */
    private static function bound(array $schema, string $keyword): ?int
    {
        /** @var int|float|null $bound */
        $bound = $schema[$keyword] ?? null;

        return $bound === null || is_int($bound) ? $bound : throw UnsupportedGeneration::forSchema(sprintf('%s must be an integer', $keyword));
    }
}
