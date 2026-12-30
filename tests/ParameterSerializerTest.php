<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ParameterSerializer::class)]
final class ParameterSerializerTest
{
    /**
     * A numeric member name is a name, not a malformed key: PHP normalizes the
     * array key `"2020"` to an integer, and refusing it made a legal document
     * impossible to serialize.
     *
     * @param string|list<string>|array<string, string> $value
     */
    #[DataProvider('numericNameCases')]
    public function serializesNumericMemberNames(string|array $value, string $style, bool $explode, string $expected): void
    {
        Assert::same((new ParameterSerializer())->serialize('p', $value, $style, $explode), $expected);
    }

    /** @return iterable<string, array{string|list<string>|array<string, string>, string, bool, string}> */
    public static function numericNameCases(): iterable
    {
        yield 'simple object exploded' => [['2020' => 'a'], 'simple', true, '2020=a'];
        yield 'simple object compact' => [['2020' => 'a'], 'simple', false, '2020,a'];
        yield 'form object exploded' => [['2020' => 'a', 'x' => 'b'], 'form', true, '2020=a&x=b'];
        yield 'matrix object exploded' => [['2020' => 'a'], 'matrix', true, ';2020=a'];
        yield 'deep object' => [['2020' => 'a'], 'deepObject', true, 'p%5B2020%5D=a'];
        // Out-of-order numeric names keep their own positions: `array_merge`
        // would have renumbered them into 0, 1.
        yield 'out-of-order numeric names' => [['5' => 'a', '3' => 'b'], 'form', true, '5=a&3=b'];
    }

    /**
     * `allowReserved` widens what may travel raw, but it may not hand back a
     * character the chosen style uses as a separator: the wire would then say
     * something the value never did, and the contract would read one item as
     * two. The reserved set is style-aware, not global.
     *
     * @param string|list<string>|array<string, string> $value
     */
    #[DataProvider('reservedSeparatorCases')]
    public function keepsStyleSeparatorsEncodedUnderAllowReserved(
        string|array $value,
        string $style,
        bool $explode,
        string $expected,
    ): void {
        Assert::same((new ParameterSerializer())->serialize('p', $value, $style, $explode, allowReserved: true), $expected);
    }

    /** @return iterable<string, array{string|list<string>|array<string, string>, string, bool, string}> */
    public static function reservedSeparatorCases(): iterable
    {
        yield 'form list joined with a comma' => [['a,b'], 'form', false, 'p=a%2Cb'];
        yield 'form object joined with a comma' => [['k' => 'a,b'], 'form', false, 'p=k,a%2Cb'];
        yield 'simple list joined with a comma' => [['a,b'], 'simple', false, 'a%2Cb'];
        yield 'label list joined with a comma' => [['a,b'], 'label', false, '.a%2Cb'];
        yield 'matrix scalar carrying a semicolon' => ['a;b', 'matrix', false, ';p=a%3Bb'];
        yield 'matrix list joined with a comma' => [['a,b'], 'matrix', false, ';p=a%2Cb'];
        // Everything else reserved still travels raw.
        yield 'other reserved characters are untouched' => ['a/b?c@d', 'form', true, 'p=a/b?c@d'];
    }

    /** @param string|list<string>|array<string, string> $value */
    #[DataProvider('serializationCases')]
    public function serializesEverySupportedShape(
        string $name,
        string|array $value,
        string $style,
        bool $explode,
        bool $allowReserved,
        string $expected,
    ): void {
        Assert::same((new ParameterSerializer())->serialize($name, $value, $style, $explode, $allowReserved), $expected);
    }

    /** @return iterable<string, array{string, string|list<string>|array<string, string>, string, bool, bool, string}> */
    public static function serializationCases(): iterable
    {
        yield 'simple scalar encoded' => ['value', 'a/b c', 'simple', false, false, 'a%2Fb%20c'];
        yield 'simple scalar reserved' => ['value', 'a/b?c', 'simple', false, true, 'a/b?c'];
        yield 'simple list' => ['value', ['a/b', 'c d'], 'simple', false, false, 'a%2Fb,c%20d'];
        yield 'simple object compact' => ['value', ['a/b' => 'c d', 'x' => 'y'], 'simple', false, false, 'a%2Fb,c%20d,x,y'];
        yield 'simple object exploded' => ['value', ['a' => 'b', 'x' => 'y'], 'simple', true, false, 'a=b,x=y'];
        yield 'label list' => ['value', ['a', 'b'], 'label', true, false, '.a.b'];
        // RFC 6570 reserves the repeated dot for the exploded form; an
        // unexploded label array is comma-separated.
        yield 'label list without explode' => ['value', ['a', 'b'], 'label', false, false, '.a,b'];
        yield 'label scalar' => ['value', 'a/b c', 'label', false, false, '.a%2Fb%20c'];
        yield 'label object' => ['value', ['a' => 'b', 'x' => 'y'], 'label', true, false, '.a=b.x=y'];
        // The object branch is comma-separated in the unexploded form
        // regardless of the separator the list branch uses.
        yield 'label object without explode' => ['value', ['a' => 'b', 'x' => 'y'], 'label', false, false, '.a,b,x,y'];
        yield 'matrix scalar' => ['a/b', 'c d', 'matrix', false, false, ';a%2Fb=c%20d'];
        yield 'matrix list compact' => ['id', ['a', 'b'], 'matrix', false, false, ';id=a,b'];
        yield 'matrix list compact encoded' => ['id', ['a/b', 'c d'], 'matrix', false, false, ';id=a%2Fb,c%20d'];
        yield 'matrix list exploded' => ['id', ['a', 'b'], 'matrix', true, false, ';id=a;id=b'];
        yield 'matrix object compact' => ['id', ['a' => 'b', 'x' => 'y'], 'matrix', false, false, ';id=a,b,x,y'];
        yield 'matrix object exploded' => ['id', ['a' => 'b', 'x' => 'y'], 'matrix', true, false, ';a=b;x=y'];
        yield 'form scalar' => ['a/b', 'c d', 'form', false, false, 'a%2Fb=c%20d'];
        yield 'form list compact' => ['id', ['a/b', 'c d'], 'form', false, false, 'id=a%2Fb,c%20d'];
        yield 'form list exploded' => ['id', ['a', 'b'], 'form', true, false, 'id=a&id=b'];
        yield 'form object compact' => ['id', ['a' => 'b', 'x' => 'y'], 'form', false, false, 'id=a,b,x,y'];
        yield 'form object exploded' => ['id', ['a' => 'b', 'x' => 'y'], 'form', true, false, 'a=b&x=y'];
        // A raw space is not a legal URI character, so the separator itself
        // travels encoded; the OpenAPI style table spells the pipe raw.
        yield 'space delimited' => ['id', ['a/b', 'cd'], 'spaceDelimited', false, false, 'id=a%2Fb%20cd'];
        yield 'pipe delimited' => ['id', ['a/b', 'c d'], 'pipeDelimited', false, false, 'id=a%2Fb|c%20d'];
        yield 'deep object' => ['filter', ['a/b' => 'c d', 'x' => 'y'], 'deepObject', true, false, 'filter%5Ba%2Fb%5D=c%20d&filter%5Bx%5D=y'];
        yield 'empty deep object' => ['filter', [], 'deepObject', true, false, ''];
    }

    #[DataProvider('invalidShapeCases')]
    public function rejectsInvalidShapes(string|array $value, string $style): void
    {
        Expect::exception(InvalidCase::class);

        (new ParameterSerializer())->serialize('value', $value, $style, explode: true);
    }

    /**
     * A style the document declares and this package does not serialize is a
     * document limitation, not a malformed case.
     */
    public function refusesAnUnknownStyleAsUnsupportedGeneration(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new ParameterSerializer())->serialize('value', 'value', 'unknown', explode: true);
    }

    public function preservesReservedCharactersInEveryEncodedListForm(): void
    {
        $serializer = new ParameterSerializer();

        Assert::same($serializer->serialize('value', ['a/b', 'c?d'], 'simple', explode: false), 'a%2Fb,c%3Fd');
        Assert::same($serializer->serialize('value', ['a/b', 'c?d'], 'form', explode: false), 'value=a%2Fb,c%3Fd');
        Assert::same($serializer->serialize('value', ['a/b', 'c?d'], 'spaceDelimited', explode: false), 'value=a%2Fb%20c%3Fd');
        Assert::same($serializer->serialize('value', ['a/b', 'c?d'], 'pipeDelimited', explode: false), 'value=a%2Fb|c%3Fd');
        Assert::same($serializer->serialize('value', ['a/b', 'c?d'], 'simple', explode: false, allowReserved: true), 'a/b,c?d');
    }

    /**
     * Only the characters a style separates with stay encoded; the reserved
     * characters after them in the table are still handed back raw.
     */
    public function keepsOnlyTheStyleSeparatorEncodedUnderAllowReserved(): void
    {
        Assert::same((new ParameterSerializer())->serialize('value', 'a,b;c', 'simple', explode: false, allowReserved: true), 'a%2Cb;c');
    }

    public function keepsQueryDelimitersEncodedWhenAllowReservedIsEnabled(): void
    {
        $serializer = new ParameterSerializer();

        Assert::same($serializer->serialize('value', 'a&b=c#fragment', 'form', explode: true, allowReserved: true), 'value=a%26b%3Dc%23fragment');
    }

    public function escapesLabelDotsSoListBoundariesRemainUnambiguous(): void
    {
        $serializer = new ParameterSerializer();

        Assert::same($serializer->serialize('value', ['a.b', 'c'], 'label', explode: false), '.a%2Eb,c');
        Assert::same($serializer->serialize('value', ['a.b' => 'c.d'], 'label', explode: true), '.a%2Eb=c%2Ed');
    }

    /**
     * Neither style can escape its own separator: the separator and an encoded
     * item character are the same octets on the wire, so such a value has no
     * representation and generating one would emit an ambiguous request.
     */
    #[DataProvider('unrepresentableDelimitedCases')]
    public function refusesDelimitedValuesCarryingTheirOwnSeparator(array $value, string $style, string $message): void
    {
        Expect::exception(InvalidCase::class)->withMessage($message);

        (new ParameterSerializer())->serialize('value', $value, $style, explode: false);
    }

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function unrepresentableDelimitedCases(): iterable
    {
        yield 'space inside a space-delimited item' => [['a b', 'c'], 'spaceDelimited', 'Delimited query parameter values cannot contain " "'];
        yield 'pipe inside a pipe-delimited item' => [['a|b', 'c'], 'pipeDelimited', 'Delimited query parameter values cannot contain "|"'];
    }

    public function rejectsDelimitedNonListValuesWithoutTypeCoercion(): void
    {
        $serializer = new ParameterSerializer();

        Expect::exception(InvalidCase::class);
        $serializer->serialize('value', ['key' => 'item'], 'spaceDelimited', explode: false);
    }

    public function rejectsUnknownStyleExplicitly(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        (new ParameterSerializer())->serialize('value', 'item', 'unsupported', explode: false);
    }

    public function rejectsNonStringItemsInListShapes(): void
    {
        Expect::exception(InvalidCase::class);

        (new ParameterSerializer())->serialize('value', ['item', 42], 'simple', explode: false);
    }

    public function keepsEmptyObjectAndListBoundariesObservable(): void
    {
        $serializer = new ParameterSerializer();

        Assert::same($serializer->serialize('value', [], 'deepObject', explode: true), '');
        Assert::same($serializer->serialize('value', ['key' => 'item'], 'deepObject', explode: true), 'value%5Bkey%5D=item');
        Assert::same($serializer->serialize('value', [], 'simple', explode: false), '');
    }

    /** @param string|array<array-key, mixed> $value */
    #[DataProvider('deepObjectProvider')]
    public function writesOnePairPerLeafOfADeepObject(string|array $value, string $wire): void
    {
        Assert::same(rawurldecode((new ParameterSerializer())->serialize('q', $value, 'deepObject', explode: true)), $wire);
    }

    public static function deepObjectProvider(): iterable
    {
        yield 'a bare value' => ['5', 'q=5'];
        yield 'an empty bare value' => ['', 'q='];
        yield 'a list' => [['a', 'b'], 'q[0]=a&q[1]=b'];
        yield 'a list of objects' => [[['x' => '1', 'y' => '2'], ['x' => '3']], 'q[0][x]=1&q[0][y]=2&q[1][x]=3'];
        yield 'nested objects' => [['a' => ['b' => ['c' => 'd']]], 'q[a][b][c]=d'];
        yield 'a numeric member name' => [['2020' => ['7' => 'x']], 'q[2020][7]=x'];
        yield 'empty containers have no pair' => [['a' => [], 'b' => ['c' => []], 'd' => 'e'], 'q[d]=e'];
    }

    /** @return iterable<string, array{string|list<string>|array<string, string>, string}> */
    public static function invalidShapeCases(): iterable
    {
        yield 'space scalar' => ['value', 'spaceDelimited'];
        yield 'space object' => [['key' => 'value'], 'spaceDelimited'];
        yield 'pipe scalar' => ['value', 'pipeDelimited'];
        yield 'pipe object' => [['key' => 'value'], 'pipeDelimited'];
        yield 'deep non-string leaf' => [['a' => ['b' => 5]], 'deepObject'];
        yield 'deep empty name' => [['' => 'x'], 'deepObject'];
        yield 'deep name with a bracket' => [['a]' => 'x'], 'deepObject'];
        yield 'object non-string value' => [['key' => 42], 'simple'];
    }

    public function aNonSimpleStyleCannotBeEmittedVerbatim(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Only the simple style is emitted verbatim, not "form"');

        (new ParameterSerializer())->serialize('p', 'v', 'form', explode: true, percentEncoded: false);
    }
}
