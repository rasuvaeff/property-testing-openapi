<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests\Internal\Compile;

use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\SchemaFacts;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\UnionBranches;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/** What the proof may and may not conclude, read off the two schemas alone. */
#[Test]
#[Covers(UnionBranches::class)]
#[Covers(SchemaFacts::class)]
final class UnionBranchesTest
{
    /** @param null|list<string> $expected */
    #[DataProvider('separationProvider')]
    public function theBranchIsTakenApartFromTheOther(array $branch, array $other, ?array $expected): void
    {
        Assert::same((new UnionBranches(new SchemaFacts()))->separation($branch, $other), $expected);
    }

    public static function separationProvider(): iterable
    {
        $object = static fn(array $properties, array $required = [], array $more = []): array => ['type' => 'object', 'properties' => $properties, 'required' => $required] + $more;
        $string = ['type' => 'string'];

        yield 'types' => [$string, ['type' => 'boolean'], []];
        yield 'an integer is a number' => [['type' => 'integer'], ['type' => 'number'], null];
        yield 'lists of types that meet' => [['type' => ['string', 'boolean']], ['type' => ['array', 'boolean']], null];
        yield 'lists of types that do not' => [['type' => ['string', 'boolean']], ['type' => ['array', 'number']], []];
        yield 'null on one side only' => [['type' => ['string', 'null']], ['type' => 'boolean'], []];
        yield 'null on both sides' => [['type' => ['string', 'null']], ['type' => 'boolean', 'nullable' => true], null];
        yield 'nullable on one side only' => [['type' => 'string', 'nullable' => true], ['type' => 'boolean', 'nullable' => false], []];
        yield 'null alone beside a nullable type' => [['type' => 'null'], ['type' => ['string', 'null']], null];
        yield 'no type on the left' => [['maxLength' => 1], $string, null];
        yield 'no type on the right' => [$string, ['maxLength' => 1], null];
        yield 'a const beside an enum without it' => [['const' => 'a'], ['enum' => ['b', 'c']], []];
        yield 'a const beside an enum with it' => [['const' => 'a'], ['enum' => ['b', 'a']], null];
        yield 'a const beside no literal' => [['const' => 'a'], ['maxLength' => 0], null];
        yield 'no literal beside a const' => [['maxLength' => 0], ['const' => 'a'], null];
        yield 'a literal that is no scalar' => [['enum' => ['a', ['b']]], ['const' => 'c'], null];

        yield 'a scalar never leaves a member out' => [$string, $object(['a' => $string], ['a']) + ['nullable' => true], []];
        yield 'an untyped scalar schema' => [['maxLength' => 1], ['properties' => ['a' => $string], 'required' => ['a']], null];
        yield 'an untyped object' => [['properties' => ['b' => $string]], ['properties' => ['a' => $string], 'required' => ['a']], ['a']];
        yield 'an object or a string' => [['type' => ['object', 'string'], 'properties' => ['b' => $string]], $object(['a' => $string], ['a']) + ['nullable' => true], null];
        yield 'a nullable object' => [['type' => ['object', 'null'], 'properties' => ['b' => $string]], $object(['a' => $string], ['a']), ['a']];
        yield 'an undeclared member goes first' => [$object(['a' => $string]), $object(['a' => $string, 'b' => $string], ['a', 'b']), ['b']];
        yield 'a declared one when there is no other' => [$object(['a' => $string]), $object(['a' => $string], ['a']), ['a']];
        yield 'both require it' => [$object(['a' => $string], ['a']), $object(['a' => $string], ['a']), null];
        yield 'a closed other' => [$object(['a' => $string], ['a']), $object([], [], ['additionalProperties' => false]), []];
        yield 'an other closed by a schema' => [$object(['a' => $string], ['a']), $object([], [], ['additionalProperties' => $string]), null];
        yield 'a closed other with patterns' => [$object(['a' => $string], ['a']), $object([], [], ['additionalProperties' => false, 'patternProperties' => []]), null];
        yield 'an optional member proves nothing' => [$object(['a' => $string]), $object([], [], ['additionalProperties' => false]), null];
        yield 'the second required member' => [$object(['a' => $string, 'b' => $string], ['a', 'b']), $object(['a' => $string, 'b' => ['type' => 'integer']]), []];
        yield 'a member after one a direction drops' => [$object(['a' => $string + ['readOnly' => true], 'b' => $string], ['a', 'b']), $object([], [], ['additionalProperties' => false]), []];
        yield 'readOnly alone' => [$object(['a' => $string + ['readOnly' => true]], ['a']), $object([], [], ['additionalProperties' => false]), null];
        yield 'writeOnly alone' => [$object(['a' => $string + ['writeOnly' => true]], ['a']), $object([], [], ['additionalProperties' => false]), null];
        yield 'readOnly turned off' => [$object(['a' => $string + ['readOnly' => false, 'writeOnly' => false]], ['a']), $object([], [], ['additionalProperties' => false]), []];
        yield 'a malformed required name is passed over' => [$object(['a' => $string], [7, 'a']), $object([], [], ['additionalProperties' => false]), []];
    }

    #[DataProvider('nullProvider')]
    public function nullIsReadBesideAType(array $schema, bool $expected): void
    {
        Assert::same((new UnionBranches(new SchemaFacts()))->admitsNull($schema), $expected);
    }

    public static function nullProvider(): iterable
    {
        yield 'a type' => [['type' => 'string'], false];
        yield 'nullable' => [['type' => 'string', 'nullable' => true], true];
        yield 'nullable turned off' => [['type' => 'string', 'nullable' => false], false];
        yield 'a type list' => [['type' => ['string', 'null']], true];
        yield 'no type' => [['maxLength' => 1], true];
    }

    /** `1` and `1.0` are one number; past 2^53 a float no longer names one integer. */
    #[DataProvider('literalProvider')]
    public function literalsAreComparedAsJsonDoes(mixed $left, mixed $right, bool $areOne): void
    {
        Assert::same(SchemaFacts::literalKey($left) === SchemaFacts::literalKey($right), $areOne);
    }

    public static function literalProvider(): iterable
    {
        yield 'one' => [1, 1.0, true];
        yield 'minus three' => [-3, -3.0, true];
        yield 'a fraction' => [1, 1.5, false];
        yield 'fractions' => [2.25, 2.25, true];
        yield 'the largest exact integer' => [2 ** 53 - 1, (float) (2 ** 53 - 1), true];
        yield 'past the exact integers' => [2 ** 53, (float) (2 ** 53), false];
        yield 'far past them' => [PHP_INT_MAX, (float) PHP_INT_MAX, false];
        yield 'a string' => [1, '1', false];
        yield 'null and false' => [null, false, false];
        yield 'null' => [null, null, true];
    }

    public function onlyAScalarHasAKey(): void
    {
        Assert::same(SchemaFacts::literalKey(['a' => 1]), null);
        Assert::same(SchemaFacts::literalKey(null), 'N;');
        Assert::same(SchemaFacts::literalKey(INF), 'd:INF;');
    }
}
