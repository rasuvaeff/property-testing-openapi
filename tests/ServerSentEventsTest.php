<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\PropertyTesting\OpenApi\Internal\ServerSentEvents;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(ServerSentEvents::class)]
final class ServerSentEventsTest
{
    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $expected
     */
    #[DataProvider('schemaProvider')]
    public function narrowsTheSchemaToAnEvent(array $schema, array $expected): void
    {
        Assert::same(ServerSentEvents::writable($schema), $expected);
    }

    public static function schemaProvider(): iterable
    {
        $data = ['data' => ['type' => 'string']];
        $retry = static fn(array $written): array => ['type' => 'object', 'properties' => ['retry' => $written] + $data, 'required' => ['data']];

        yield 'any value' => [[], ['type' => 'object', 'properties' => $data, 'required' => ['data']]];
        yield 'data required twice' => [['required' => ['data', 'event']], ['required' => ['data', 'event'], 'type' => 'object', 'properties' => ['event' => ['type' => 'string']] + $data]];
        yield 'unknown members' => [['type' => ['object', 'null'], 'properties' => ['x' => [], 'data' => true]], ['type' => 'object', 'properties' => $data, 'required' => ['data']]];
        yield 'a member that never comes' => [['properties' => ['id' => false]], ['properties' => ['id' => false] + $data, 'type' => 'object', 'required' => ['data']]];
        yield 'an additional schema' => [
            ['properties' => ['id' => ['type' => 'string', 'maxLength' => 9]], 'additionalProperties' => ['type' => 'string', 'maxLength' => 1]],
            ['properties' => ['event' => ['type' => 'string', 'maxLength' => 1], 'id' => ['type' => 'string', 'maxLength' => 9], 'data' => ['type' => 'string', 'maxLength' => 1]], 'additionalProperties' => false, 'type' => 'object', 'required' => ['data']],
        ];
        yield 'any retry' => [['properties' => ['retry' => []]], ['properties' => $retry(['type' => 'integer', 'minimum' => 0])['properties'], 'type' => 'object', 'required' => ['data']]];
        foreach ([
            'a negative minimum' => [['type' => 'number', 'minimum' => -3], ['type' => 'integer', 'minimum' => 0]],
            'a minimum of zero' => [['type' => 'integer', 'minimum' => 0], ['type' => 'integer', 'minimum' => 0]],
            'a minimum' => [['type' => 'integer', 'minimum' => 4], ['type' => 'integer', 'minimum' => 4]],
            'an exclusive minimum' => [['type' => 'integer', 'exclusiveMinimum' => 0], ['type' => 'integer', 'exclusiveMinimum' => 0]],
            'a negative exclusive minimum' => [['type' => 'integer', 'exclusiveMinimum' => -1], ['type' => 'integer', 'minimum' => 0]],
        ] as $name => [$declared, $written]) {
            yield $name => [['type' => 'object', 'properties' => ['retry' => $declared]], $retry($written)];
        }
        $base = ['type' => 'object', 'properties' => $data, 'required' => ['data']];
        yield 'a union' => [
            ['oneOf' => [['properties' => ['event' => ['const' => 'a'], 'x' => []]], false, true]],
            ['anyOf' => [['allOf' => [$base, ['properties' => ['event' => ['const' => 'a', 'type' => 'string']]]]], ['allOf' => [$base, []]]]],
        ];
        yield 'an anyOf' => [['anyOf' => [['required' => ['id']]]], ['anyOf' => [['allOf' => [$base, ['required' => ['id']]]]]]];
        yield 'a conjunction' => [['type' => 'object', 'allOf' => [['properties' => ['x' => []]], true]], ['type' => 'object', 'allOf' => [['properties' => []], true], 'properties' => $data, 'required' => ['data']]];
        foreach (['oneOf', 'anyOf'] as $keyword) {
            yield $keyword . ' of a conjunction' => [
                ['type' => 'object', 'allOf' => [['required' => ['id']], ['required' => ['event'], $keyword => [['properties' => ['id' => false]]]]]],
                ['anyOf' => [['allOf' => [['type' => 'object', 'allOf' => [['required' => ['id']], ['required' => ['event']]], 'properties' => ['event' => ['type' => 'string'], 'id' => ['type' => 'string']] + $data, 'required' => ['data']], ['properties' => ['id' => false]]]]]],
            ];
        }
        yield 'two unions' => [['anyOf' => [[]], 'oneOf' => [[]]], ['anyOf' => [[]], 'oneOf' => [[]], 'type' => 'object', 'properties' => $data, 'required' => ['data']]];
    }

    #[DataProvider('eventProvider')]
    public function judgesAnEventByTheWire(mixed $event, bool $expected): void
    {
        Assert::same(ServerSentEvents::isWritable($event), $expected);
    }

    public static function eventProvider(): iterable
    {
        yield 'data' => [['data' => "a\n\nb"], true];
        yield 'every field' => [['data' => '', 'event' => ' x ', 'id' => '', 'retry' => 0], true];
        yield 'no array' => ['data', false];
        yield 'no data' => [[], false];
        yield 'null data' => [['data' => null], false];
        yield 'an unknown field' => [['data' => '', 'x' => ''], false];
        yield 'a negative retry' => [['data' => '', 'retry' => -1], false];
        yield 'a fractional retry' => [['data' => '', 'retry' => 1.5], false];
        yield 'a CR in data' => [['data' => "\r"], false];
        yield 'a CR in the name' => [['data' => '', 'event' => "\r"], false];
        yield 'an LF in the id' => [['data' => '', 'id' => "\n"], false];
        yield 'a NUL in the id' => [['data' => '', 'id' => "\0"], false];
        yield 'a numeric name' => [['data' => '', 'event' => 1], false];
    }
}
