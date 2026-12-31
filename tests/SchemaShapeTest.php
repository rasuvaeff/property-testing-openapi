<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(SchemaShape::class)]
final class SchemaShapeTest
{
    #[DataProvider('payloadProvider')]
    public function aPayloadHasSomethingToSend(array $schema, array $expected): void
    {
        Assert::same(SchemaShape::nonEmptyPayload($schema), $expected);
    }

    public static function payloadProvider(): iterable
    {
        $members = ['properties' => ['a' => ['type' => 'integer']]];
        yield 'declared members are enough' => [['type' => 'object'] + $members, ['type' => 'object'] + $members + ['minProperties' => 1, 'additionalProperties' => false]];
        yield 'no declared member' => [['type' => 'object', 'properties' => []], ['type' => 'object', 'properties' => [], 'minProperties' => 1]];
        yield 'an object without properties' => [['type' => 'object'], ['type' => 'object', 'minProperties' => 1]];
        yield 'a floor of its own' => [['type' => 'object', 'minProperties' => 2] + $members, ['type' => 'object', 'minProperties' => 2] + $members];
        yield 'a floor of one' => [['type' => 'object', 'minProperties' => 1] + $members, ['type' => 'object', 'minProperties' => 1] + $members];
        yield 'a floor of zero' => [['type' => 'object', 'minProperties' => 0] + $members, ['type' => 'object', 'minProperties' => 1] + $members + ['additionalProperties' => false]];
        yield 'nullable' => [['type' => 'object', 'nullable' => true, 'minProperties' => 1], ['type' => 'object', 'minProperties' => 1]];
        yield 'null among the types' => [['type' => ['null', 'object'], 'minProperties' => 1], ['type' => ['object'], 'minProperties' => 1]];
        yield 'a list' => [['type' => 'array'], ['type' => 'array', 'minItems' => 1]];
        yield 'a longer list' => [['type' => 'array', 'minItems' => 3], ['type' => 'array', 'minItems' => 3]];
        yield 'a scalar' => [['type' => 'string'], ['type' => 'string']];
    }

    public function aTypeIsDeclaredAloneOrInAUnion(): void
    {
        Assert::true(SchemaShape::declares(['type' => 'array'], 'array'));
        Assert::true(SchemaShape::declares(['type' => ['array', 'null']], 'null'));
        Assert::false(SchemaShape::declares(['type' => ['array', 'null']], 'object'));
        Assert::false(SchemaShape::declares(['type' => 'array'], 'object'));
        Assert::false(SchemaShape::declares([], 'object'));
    }
}
