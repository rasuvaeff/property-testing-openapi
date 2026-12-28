<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(ListBodies::class)]
final class ListBodiesTest
{
    /** @param array<string, mixed> $definition */
    #[DataProvider('kindProvider')]
    public function tellsHowABodyIsRead(string $mediaType, array $definition, ?string $expected): void
    {
        $kinds = static fn(SchemaDialect $dialect): array => array_keys(array_filter([
            'sequence' => ListBodies::isSequence($mediaType, $definition, $dialect),
            'text' => ListBodies::isSequenceText($mediaType, $definition, $dialect),
            'positional' => ListBodies::isPositional($mediaType, $definition, $dialect),
        ]));

        Assert::same($kinds(SchemaDialect::OpenApi32), $expected === null ? [] : [$expected]);
        Assert::same($kinds(SchemaDialect::OpenApi31), []);
    }

    public static function kindProvider(): iterable
    {
        yield 'lines' => ['application/jsonl', [], 'sequence'];
        yield 'events' => ['Text/Event-Stream; charset=utf-8', ['schema' => ['type' => 'array']], 'sequence'];
        yield 'the text of lines' => ['application/x-ndjson', ['schema' => ['type' => 'string']], 'text'];
        yield 'a string item' => ['application/ndjson', ['schema' => ['type' => 'string'], 'itemSchema' => []], 'sequence'];
        yield 'JSON' => ['application/json', ['schema' => ['type' => 'string']], null];
        yield 'text' => ['text/plain', ['schema' => ['type' => 'string']], null];
        yield 'parts by an item schema' => ['multipart/mixed', ['itemSchema' => []], 'positional'];
        yield 'parts by a prefix encoding' => ['multipart/mixed', ['prefixEncoding' => []], 'positional'];
        yield 'parts by an item encoding' => ['multipart/mixed', ['schema' => [], 'itemEncoding' => []], 'positional'];
        yield 'parts by an array' => ['multipart/related', ['schema' => ['type' => ['array', 'null']]], 'positional'];
        yield 'parts by items' => ['multipart/mixed', ['schema' => ['items' => []]], 'positional'];
        yield 'parts by prefix items' => ['multipart/mixed', ['schema' => ['prefixItems' => []]], 'positional'];
        yield 'parts by name' => ['multipart/mixed', ['schema' => ['type' => 'object', 'items' => []]], null];
        yield 'parts without a description' => ['multipart/mixed', [], null];
        yield 'an object without a type' => ['multipart/mixed', ['schema' => ['properties' => []]], null];
        yield 'a form' => ['multipart/form-data', ['itemSchema' => []], null];
        yield 'a range' => ['multipart/*', ['itemSchema' => []], null];
        yield 'an array of another type' => ['application/xml', ['itemSchema' => []], null];
    }

    /**
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $expected
     */
    #[DataProvider('schemaProvider')]
    public function joinsBothSchemas(array $definition, array $expected): void
    {
        Assert::same(ListBodies::schema($definition), $expected);
    }

    public static function schemaProvider(): iterable
    {
        yield 'none' => [[], ['type' => 'array', 'items' => []]];
        yield 'an item' => [['itemSchema' => ['a' => 1]], ['type' => 'array', 'items' => ['a' => 1]]];
        yield 'no item' => [['itemSchema' => false], ['type' => 'array', 'items' => false]];
        yield 'a list' => [['schema' => ['type' => ['array', 'null'], 'items' => ['a' => 1]], 'itemSchema' => []], ['type' => 'array', 'items' => ['a' => 1]]];
        yield 'a closed list' => [['schema' => ['items' => false], 'itemSchema' => ['a' => 1]], ['items' => false, 'type' => 'array']];
        yield 'both' => [
            ['schema' => ['prefixItems' => [['b' => 1], true, [], false], 'items' => ['c' => 1]], 'itemSchema' => ['a' => 1]],
            ['prefixItems' => [['allOf' => [['b' => 1], ['a' => 1]]], ['a' => 1], ['a' => 1], false], 'items' => ['allOf' => [['c' => 1], ['a' => 1]]], 'type' => 'array'],
        ];
        yield 'definitions of both' => [
            ['schema' => ['$defs' => ['X' => ['a' => 1], 'Y' => ['b' => 1]]], 'itemSchema' => ['$schema' => 's', '$defs' => ['Z' => ['c' => 1], 'X' => ['a' => 1]], '$ref' => '#/$defs/Z']],
            ['$defs' => ['X' => ['a' => 1], 'Y' => ['b' => 1], 'Z' => ['c' => 1]], 'type' => 'array', 'items' => ['$ref' => '#/$defs/Z']],
        ];
    }

    /** @param array<string, mixed> $definition */
    #[DataProvider('refusedProvider')]
    public function refusesSchemasOfNoList(array $definition, string $message): void
    {
        $refusal = null;

        try {
            ListBodies::schema($definition);
        } catch (UnsupportedGeneration $refusal) {
        }

        Assert::same($refusal?->getMessage(), 'Unsupported OpenAPI schema generation: ' . $message);
    }

    public static function refusedProvider(): iterable
    {
        yield 'false' => [['schema' => false, 'itemSchema' => []], 'the false schema admits no value'];
        yield 'another type' => [['schema' => ['type' => 'object']], 'a body read item by item is a list, which its schema does not admit'];
        yield 'definitions that differ' => [['schema' => ['$defs' => ['X' => ['a' => 1]]], 'itemSchema' => ['$defs' => ['X' => ['a' => 2]]]], '"schema" and "itemSchema" define "X" differently'];
    }
}
