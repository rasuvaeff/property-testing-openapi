<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ItemTargets;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(ItemTargets::class)]
final class ItemTargetsTest
{
    public function findsTheFirstSequenceTheContractReads(): void
    {
        $lines = ['itemSchema' => ['type' => 'integer']];
        $content = ['text/plain' => ['schema' => ['type' => 'string']], 'application/ndjson' => [], 'text/event-stream' => $lines, 'application/jsonl' => $lines, 'application/json-seq' => $lines];
        $targets = new ItemTargets();

        Assert::same($targets->sequence($content, SchemaDialect::OpenApi32, SchemaDirection::Request), ['mediaType' => 'application/jsonl', 'definition' => $lines]);
        Assert::null($targets->sequence($content, SchemaDialect::OpenApi31, SchemaDirection::Request));
        Assert::null($targets->sequence(null, SchemaDialect::OpenApi32, SchemaDirection::Request));
    }

    /**
     * @param array<string, mixed> $definition
     * @param list<string> $expected
     */
    #[DataProvider('targetProvider')]
    public function namesTheMembersOfTheFirstItem(string $mediaType, array $definition, array $expected): void
    {
        $targets = (new ItemTargets())->targets($mediaType, $definition, 'type', SchemaDialect::OpenApi32, SchemaDirection::Request);

        Assert::true(array_is_list($targets));
        Assert::same(array_column($targets, 'name'), $expected);
    }

    public static function targetProvider(): iterable
    {
        $item = ['type' => 'object', 'properties' => ['a' => ['type' => 'integer'], 'r' => ['type' => 'integer', 'readOnly' => true], 'b' => ['type' => 'boolean']]];

        yield 'members' => ['application/jsonl', ['itemSchema' => $item], ['a', 'b']];
        yield 'a scalar' => ['application/jsonl', ['itemSchema' => ['type' => 'integer']], ['$']];
        yield 'anything' => ['application/jsonl', ['itemSchema' => []], []];
        yield 'nothing' => ['application/jsonl', ['itemSchema' => false], []];
        yield 'a prefix' => ['application/jsonl', ['schema' => ['prefixItems' => [[]]], 'itemSchema' => $item], []];
        yield 'an empty list' => ['application/jsonl', ['schema' => ['maxItems' => 0], 'itemSchema' => $item], []];
        yield 'a list of one' => ['application/jsonl', ['schema' => ['maxItems' => 1], 'itemSchema' => $item], ['a', 'b']];
        yield 'a type an event cannot carry' => ['text/event-stream', ['itemSchema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'string'], 'retry' => ['type' => 'integer']]]], []];
    }

    public function keepsTheOrderOfTheTargetsAnEventCanCarry(): void
    {
        $item = ['type' => 'object', 'properties' => ['retry' => ['type' => 'integer', 'enum' => [1]], 'other' => ['type' => 'string', 'enum' => ['x']], 'event' => ['type' => 'string', 'enum' => ['x']]]];
        $targets = (new ItemTargets())->targets('text/event-stream', ['itemSchema' => $item], 'enum', SchemaDialect::OpenApi32, SchemaDirection::Response);

        Assert::true(array_is_list($targets));
        Assert::same(array_column($targets, 'name'), ['retry', 'event']);
    }

    #[DataProvider('bodyProvider')]
    public function wantsAnItemToWriteInto(mixed $body, bool $member, bool $root): void
    {
        Assert::same(ItemTargets::admits($body, 'application/jsonl', 'a'), $member);
        Assert::same(ItemTargets::admits($body, 'application/jsonl', '$'), $root);
    }

    public static function bodyProvider(): iterable
    {
        $body = static fn(mixed $value, string $type = 'application/jsonl', string $encoding = 'sequence'): array => ['mediaType' => $type, 'encoding' => $encoding, 'value' => $value];

        yield 'no body' => [null, false, false];
        yield 'an object' => [$body([['a' => 1], 2]), true, true];
        yield 'an empty object' => [$body([[]]), true, true];
        yield 'a scalar' => [$body([1, ['a' => 1]]), false, true];
        yield 'a list' => [$body([[1]]), false, true];
        yield 'no items' => [$body([]), false, false];
        yield 'text' => [$body('x'), false, false];
        yield 'another type' => [$body([['a' => 1]], 'application/ndjson'), false, false];
        yield 'another encoding' => [$body([['a' => 1]], encoding: 'json'), false, false];
    }

    public function writesOnlyTheFirstItem(): void
    {
        Assert::same(ItemTargets::written([['a' => 1, 'b' => 2], ['a' => 3]], 'a', 'x'), [['a' => 'x', 'b' => 2], ['a' => 3]]);
        Assert::same(ItemTargets::written([['a' => 1], 5], '$', 'x'), ['x', 5]);
        Assert::same(ItemTargets::written([1, 5], '$', 'x'), ['x', 5]);
    }
}
