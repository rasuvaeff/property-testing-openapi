<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ItemLists;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(ItemLists::class)]
final class ItemListsTest
{
    /**
     * @param array<string, mixed> $schema
     * @param list<string> $longest what every position of the longest list was built from
     */
    #[DataProvider('listProvider')]
    public function buildsEveryPositionOfEveryLength(array $schema, int $floor, int $special, int $shortest, array $longest): void
    {
        $list = ItemLists::arbitrary('a body', $schema, $floor, $special, static fn(int $position, mixed $item): ArbitraryInterface => Gen::constant($position . json_encode($item, JSON_THROW_ON_ERROR)));
        $random = new Random(1);
        $lengths = [];
        for ($draw = 0; $draw < 200; ++$draw) {
            $drawn = $list->generate($random)->value;
            Assert::true(array_is_list($drawn));
            Assert::same($drawn, array_slice($longest, 0, count($drawn)));
            $lengths[count($drawn)] = true;
        }
        ksort($lengths);

        Assert::same(array_keys($lengths), range($shortest, count($longest)));
    }

    public static function listProvider(): iterable
    {
        $any = static fn(int $count, int $special = 0): array => array_map(static fn(int $position): string => min($position, $special) . 'true', range(0, $count - 1));

        yield 'no bounds' => [[], 0, 0, 0, $any(6)];
        yield 'a floor' => [[], 1, 0, 1, $any(6)];
        yield 'bounds of the schema' => [['minItems' => 2, 'maxItems' => 3, 'items' => ['x' => 1]], 1, 0, 2, ['0{"x":1}', '0{"x":1}', '0{"x":1}']];
        yield 'one length' => [['minItems' => 2, 'maxItems' => 2], 0, 0, 2, $any(2)];
        yield 'more than the budget' => [['minItems' => 8], 0, 0, 8, $any(8)];
        yield 'a prefix' => [['prefixItems' => [['a' => 1], ['b' => 2]], 'maxItems' => 4, 'items' => []], 0, 0, 0, ['0{"a":1}', '1{"b":2}', '2[]', '2[]']];
        yield 'a prefix cut short' => [['prefixItems' => [['a' => 1], ['b' => 2]], 'maxItems' => 1], 0, 0, 0, ['0{"a":1}']];
        yield 'a closed prefix' => [['prefixItems' => [['a' => 1], ['b' => 2]], 'items' => false], 1, 3, 1, ['0{"a":1}', '1{"b":2}']];
        yield 'special positions past the prefix' => [['prefixItems' => [['a' => 1]], 'maxItems' => 4, 'items' => ['x' => 1]], 0, 2, 0, ['0{"a":1}', '1{"x":1}', '2{"x":1}', '2{"x":1}']];
        yield 'a prefix past the budget' => [['prefixItems' => array_fill(0, 7, value: true)], 0, 0, 0, $any(8, 7)];
        yield 'annotations' => [['$defs' => [], '$schema' => 'x', '$comment' => 'x', 'type' => 'array', 'title' => 'x', 'description' => 'x', 'example' => [], 'examples' => [], 'default' => [], 'deprecated' => true, 'maxItems' => 1], 0, 0, 0, $any(1)];
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('refusedProvider')]
    public function refusesAListItCannotBuild(array $schema, string $message): void
    {
        $refusal = null;

        try {
            ItemLists::arbitrary('a body', $schema, 1, 0, static fn(): ArbitraryInterface => Gen::constant(1));
        } catch (UnsupportedGeneration $refusal) {
        }

        Assert::same($refusal?->getMessage(), 'Unsupported OpenAPI schema generation: ' . $message);
    }

    public static function refusedProvider(): iterable
    {
        yield 'a keyword' => [['contains' => []], '"contains" of a body is not supported'];
        yield 'no room for the floor' => [['maxItems' => 0], 'a body has at least 1 item(s), and its schema admits no list that long'];
        yield 'crossed bounds' => [['minItems' => 3, 'maxItems' => 2], 'a body has at least 3 item(s), and its schema admits no list that long'];
        yield 'a closed list' => [['items' => false], 'a body has at least 1 item(s), and its schema admits no list that long'];
        yield 'a fractional bound' => [['maxItems' => 4.0], 'maxItems must be an integer'];
    }
}
