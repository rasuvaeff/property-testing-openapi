<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\JsonBodyEncoder;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * Which schema an empty PHP map is read under: it is `{}` on the wire only
 * where some applicable schema says `object`, and `[]` everywhere else.
 */
#[Test]
#[Covers(JsonBodyEncoder::class)]
#[Covers(CaseMaps::class)]
final class JsonBodyEncoderTest
{
    #[DataProvider('encodingProvider')]
    public function anEmptyMapIsAnObjectWhereASchemaSaysSo(mixed $value, array $schema, string $expected): void
    {
        Assert::same((new JsonBodyEncoder())->encode($value, $schema), $expected);
    }

    public static function encodingProvider(): iterable
    {
        // A union beside a type adds the members of the branch the value fits.
        $member = static fn(string $name, array $schema): array => ['type' => 'object', 'required' => [$name], 'properties' => [$name => $schema]];
        yield 'a member of an anyOf branch beside a type' => [
            ['m' => []],
            ['type' => 'object', 'anyOf' => [$member('n', ['type' => 'integer']), $member('m', ['type' => 'object'])]],
            '{"m":{}}',
        ];
        yield 'a member of a oneOf branch beside properties' => [
            ['a' => [], 'm' => []],
            ['properties' => ['a' => ['type' => 'array']], 'oneOf' => [$member('n', ['type' => 'integer']), $member('m', ['type' => 'object'])]],
            '{"a":[],"m":{}}',
        ];
        yield 'an item of a branch beside a type' => [
            [[]],
            ['type' => 'array', 'anyOf' => [['type' => 'array', 'items' => ['type' => 'object']]]],
            '[{}]',
        ];
        yield 'an extra member of a branch beside a type' => [
            ['x' => []],
            ['type' => 'object', 'anyOf' => [['type' => 'object', 'additionalProperties' => ['type' => 'object']]]],
            '{"x":{}}',
        ];
        yield 'a union inside a union' => [
            ['m' => []],
            ['anyOf' => [['type' => 'string'], ['oneOf' => [$member('n', ['type' => 'integer']), $member('m', ['type' => 'object'])]]]],
            '{"m":{}}',
        ];
        yield 'what a conjunction requires tells its branch' => [
            ['a' => 'x', 'b' => 'y', 'm' => []],
            ['anyOf' => [
                ['required' => ['a'], 'allOf' => [$member('z', ['type' => 'string']), ['type' => 'object', 'properties' => ['m' => ['type' => 'array']]]]],
                ['required' => ['z'], 'allOf' => [$member('a', ['type' => 'string']), ['type' => 'object', 'properties' => ['m' => ['type' => 'array']]]]],
                ['required' => ['a'], 'allOf' => [['type' => 'object', 'required' => ['b', 'z'], 'properties' => ['m' => ['type' => 'array']]]]],
                ['required' => ['a'], 'allOf' => [$member('b', ['type' => 'string']), ['type' => 'object', 'properties' => ['m' => ['type' => 'object']]]]],
            ]],
            '{"a":"x","b":"y","m":{}}',
        ];
        // A union or a conditional gives the value its shape when the schema
        // itself declares none (#154).
        yield 'empty value under anyOf of an object and null' => [
            [],
            ['anyOf' => [['type' => 'object', 'properties' => ['k' => ['type' => 'string']]], ['type' => 'null']]],
            '{}',
        ];
        yield 'empty value under oneOf of an object and null' => [
            [],
            ['oneOf' => [['type' => 'null'], ['type' => 'object']]],
            '{}',
        ];
        yield 'empty value under then' => [
            [],
            ['if' => ['const' => 1], 'then' => ['type' => 'object'], 'else' => ['type' => 'null']],
            '{}',
        ];
        yield 'empty value under else' => [
            [],
            ['if' => ['const' => 1], 'then' => true, 'else' => ['properties' => []]],
            '{}',
        ];
        yield 'empty value under a union of an array only' => [
            [],
            ['anyOf' => [['type' => 'array'], ['type' => 'null']]],
            '[]',
        ];
        yield 'empty value under a union of both shapes stays as it was' => [
            [],
            ['anyOf' => [['type' => 'array'], ['type' => 'object']]],
            '[]',
        ];
        yield 'a map takes the object branch, and its empty member stays an object' => [
            ['o' => []],
            ['anyOf' => [['type' => 'array', 'items' => ['type' => 'string']], ['type' => 'object', 'properties' => ['o' => ['type' => 'object']]]]],
            '{"o":{}}',
        ];
        yield 'a list takes the array branch, and its empty item stays an object' => [
            [[]],
            ['anyOf' => [['type' => 'object'], ['type' => 'array', 'items' => ['type' => 'object']]]],
            '[{}]',
        ];
        yield 'a referenced branch is read through $defs' => [
            [],
            ['$defs' => ['O' => ['type' => 'object']], 'anyOf' => [['$ref' => '#/$defs/O'], ['type' => 'null'], 'malformed']],
            '{}',
        ];
        // `contains` adds to `items`; it does not replace it.
        yield 'items keep their own type beside contains' => [
            [[]],
            ['type' => 'array', 'items' => ['type' => 'object'], 'contains' => ['minimum' => 0]],
            '[{}]',
        ];
        yield 'contains supplies the type an untyped items schema lacks' => [
            [[]],
            ['type' => 'array', 'items' => [], 'contains' => ['type' => 'object']],
            '[{}]',
        ];
        // Without `items`, `contains` is what an item is read under before
        // `unevaluatedItems`.
        yield 'contains comes before unevaluatedItems' => [
            [[]],
            ['type' => 'array', 'contains' => ['type' => 'object'], 'unevaluatedItems' => ['type' => 'string']],
            '[{}]',
        ];
        // An `allOf` branch lends the root its type and keeps every keyword
        // the root already declares.
        yield 'a branch type joins the root keywords' => [
            ['a' => []],
            ['allOf' => [['type' => 'object']], 'properties' => ['a' => ['type' => 'object']]],
            '{"a":{}}',
        ];
        // A boolean branch carries no shape and is passed over, not the end of
        // the branches.
        yield 'a boolean allOf branch does not hide the next one' => [
            [],
            ['allOf' => [true, ['type' => 'object']]],
            '{}',
        ];
        yield 'boolean items carry no shape' => [
            [[]],
            ['type' => 'array', 'items' => true],
            '[[]]',
        ];
        // Which branch of a union a map or a list came from is told by its
        // member names and its literal members.
        $first = ['type' => 'object', 'required' => ['kind'], 'additionalProperties' => false, 'properties' => ['kind' => ['enum' => ['a']]]];
        $second = ['type' => 'object', 'required' => ['kind', 'list'], 'properties' => ['kind' => ['const' => 'b'], 'list' => ['type' => 'array', 'items' => ['type' => 'object']], 'o' => ['type' => 'object']]];
        yield 'the branch a map fits, not the first one' => [
            ['kind' => 'b', 'list' => [[]]],
            ['oneOf' => [$first, $second]],
            '{"kind":"b","list":[{}]}',
        ];
        yield 'an undeclared member rules a closed branch out' => [
            ['kind' => 'a', 'o' => []],
            ['oneOf' => [$first, ['type' => 'object', 'properties' => ['o' => ['type' => 'object']]]]],
            '{"kind":"a","o":{}}',
        ];
        yield 'a missing required member rules a branch out' => [
            ['o' => []],
            ['anyOf' => [['type' => 'object', 'required' => ['x']], ['type' => 'object', 'properties' => ['o' => ['type' => 'object']]]]],
            '{"o":{}}',
        ];
        yield 'a literal of another branch rules it out' => [
            ['kind' => 'b', 'o' => []],
            ['anyOf' => [['type' => 'object', 'properties' => ['kind' => ['enum' => ['a']]]], ['type' => 'object', 'properties' => ['kind' => ['const' => 'b'], 'o' => ['type' => 'object']]]]],
            '{"kind":"b","o":{}}',
        ];
        yield 'the first branch when none fits' => [
            ['kind' => 'c', 'o' => []],
            ['oneOf' => [['properties' => ['kind' => ['const' => 'a'], 'o' => ['type' => 'object']]], ['properties' => ['kind' => ['const' => 'b']]]]],
            '{"kind":"c","o":{}}',
        ];
        yield 'the list whose items the maps fit' => [
            [['repo' => []]],
            ['anyOf' => [['type' => 'array', 'items' => ['type' => 'object', 'required' => ['at']]], ['type' => 'array', 'items' => ['$ref' => '#/$defs/Repo']]], '$defs' => ['Repo' => ['type' => 'object', 'properties' => ['repo' => ['type' => 'object']]]]],
            '[{"repo":{}}]',
        ];
        yield 'the first list when none fits' => [
            [['repo' => []]],
            ['anyOf' => [['type' => 'array', 'items' => ['type' => 'object', 'required' => ['at'], 'properties' => ['repo' => ['type' => 'object']]]], ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['x']]]]],
            '[{"repo":{}}]',
        ];
        yield 'a list of scalars is not told apart by its items' => [
            ['a'],
            ['anyOf' => [['type' => 'array', 'items' => ['type' => 'object', 'required' => ['at']]], ['type' => 'array']]],
            '["a"]',
        ];
        yield 'a reference in allOf' => [
            ['o' => []],
            ['allOf' => [['$ref' => '#/$defs/Base'], ['type' => 'object']], '$defs' => ['Base' => ['properties' => ['o' => ['type' => 'object']]]]],
            '{"o":{}}',
        ];
        yield 'a boolean prefix item carries no shape' => [
            [[], []],
            ['type' => 'array', 'prefixItems' => [true], 'items' => ['type' => 'object']],
            '[[],{}]',
        ];
    }
}
