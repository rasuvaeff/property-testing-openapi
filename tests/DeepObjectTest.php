<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\DocumentExamples;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\DeepObjects;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaBranches;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

/**
 * `style: deepObject` past an object of scalars. The contract judges every
 * request, and what a PHP server reads from it has to be the value the case
 * recorded.
 */
#[Test]
#[Covers(DeepObjects::class)]
#[Covers(SchemaBranches::class)]
#[Covers(FormBodies::class)]
#[Covers(QueryStrings::class)]
#[Covers(ParameterSerializer::class)]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(DocumentExamples::class)]
final class DeepObjectTest
{
    private const int DRAWS = 60;

    private const string FORM = 'application/x-www-form-urlencoded';

    private const array SCHEMAS = ['Node' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer'], 'next' => ['$ref' => '#/components/schemas/Node']]],
        'Code' => ['type' => 'string', 'enum' => ['7', 'x']], 'Alias' => ['$ref' => '#/components/schemas/Code'],
        'Codes' => ['anyOf' => [['type' => 'string', 'enum' => ['7', '8', 'x']], ['type' => 'string', 'enum' => ['y']]]]];

    /** @param array<string, mixed> $schema */
    #[DataProvider('schemaProvider')]
    public function aQueryParameterReachesTheServerAsRecorded(array $schema): void
    {
        $contract = $this->contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => $schema]], 'responses' => ['204' => []]]]);
        $random = new Random(5);
        $cases = (new RequestCaseArbitrary())->forOperation($contract->operation('GET /x'));

        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $case = $cases->generate($random)->value;

            Assert::same($this->received($contract, 'GET /x', $case)->getQueryParams(), $case['query']);
        }
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('schemaProvider')]
    public function aFormPropertyReachesTheServerAsRecorded(array $schema): void
    {
        $contract = $this->contract(['post' => ['requestBody' => ['required' => true, 'content' => [self::FORM => [
            'schema' => ['type' => 'object', 'required' => ['q', 'n'], 'additionalProperties' => false, 'properties' => ['q' => $schema, 'n' => ['type' => 'integer'], 'o' => ['type' => 'boolean']]],
            'encoding' => ['q' => ['style' => 'deepObject', 'explode' => true]],
        ]]], 'responses' => ['204' => []]]]);
        $random = new Random(6);
        $cases = (new RequestCaseArbitrary())->forOperation($contract->operation('POST /x'));

        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $case = $cases->generate($random)->value;

            Assert::same($this->received($contract, 'POST /x', $case)->getParsedBody(), DeepObjects::wireValue($case['body']['value']));
        }
    }

    public static function schemaProvider(): iterable
    {
        $string = ['type' => 'string', 'maxLength' => 3];
        $integer = ['type' => 'integer', 'minimum' => 3];
        yield 'a list' => [['type' => 'array', 'items' => $string]];
        yield 'a list with a floor of its own' => [['type' => 'array', 'minItems' => 2, 'items' => $integer]];
        yield 'a list of objects' => [['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'object', 'properties' => ['a' => $string, 'b' => $integer]]]];
        yield 'a tuple holding a list' => [['type' => 'array', 'minItems' => 2, 'maxItems' => 2, 'prefixItems' => [$integer, ['type' => 'array', 'items' => $integer]]]];
        yield 'an optional list inside an object' => [['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => $string], 'b' => $integer]]];
        yield 'a map of lists' => [['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => $integer]]];
        yield 'members by a pattern' => [['type' => 'object', 'additionalProperties' => false, 'patternProperties' => ['^k[0-9]$' => ['type' => 'object', 'required' => ['v'], 'properties' => ['v' => $string]]]]];
        yield 'a numeric member name' => [['type' => 'object', 'required' => ['2020'], 'properties' => ['2020' => ['type' => 'object', 'required' => ['7'], 'properties' => ['7' => $string]]]]];
        yield 'an object or a bare value' => [['anyOf' => [['type' => 'object', 'properties' => ['gt' => $integer]], $integer]]];
        yield 'a list or the empty string' => [['anyOf' => [['type' => 'array', 'items' => $string], ['type' => 'string', 'enum' => ['']]]]];
        yield 'conjoined objects' => [['allOf' => [['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'array', 'items' => $string]]], ['type' => 'object', 'properties' => ['b' => $integer]]]]];
        yield 'a recursive definition' => [['$ref' => '#/components/schemas/Node']];
        yield 'an object of anything' => [['type' => 'object', 'properties' => ['a' => ['type' => 'object']]]];
        yield 'a nullable member' => [['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => ['array', 'null'], 'items' => ['type' => ['integer', 'null']]]]]];
        // Each of these strings would be read as the other type.
        yield 'a number that is not that string' => [['type' => 'array', 'items' => ['anyOf' => [$integer, ['type' => 'string', 'enum' => ['0', '-1.5', '2e3', 'x', '01']]]]]];
        yield 'a boolean that is not that string' => [['type' => 'array', 'items' => ['oneOf' => [['type' => 'boolean', 'const' => true], ['type' => 'string', 'enum' => ['false', 'x']]]]]];
    }

    /**
     * A string that spells a number is ambiguous only where a number may
     * stand: a date or a numeric enum beside such a union is left alone.
     */
    public function aNumericStringIsKeptWhereNoNumberMayStand(): void
    {
        $schema = ['type' => 'object', 'required' => ['code', 'any', 'one'], 'additionalProperties' => false, 'properties' => [
            'code' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string', 'enum' => ['1', '22']]],
            'any' => ['anyOf' => [['type' => 'integer', 'enum' => [7]], ['type' => 'string', 'enum' => ['7', 'x']]]],
            'one' => ['anyOf' => [['type' => 'object', 'required' => ['n'], 'properties' => ['n' => ['type' => 'integer', 'enum' => [1]]]], ['type' => 'string', 'enum' => ['5']]]],
        ]];
        $deep = new DeepObjects();
        $wire = $deep->wireSchema($schema);

        Assert::true($deep->isCarried(['code' => ['1'], 'any' => 'x', 'one' => '5'], $wire, $wire));
        Assert::true($deep->isCarried(['code' => ['22'], 'any' => 7, 'one' => ['n' => 1]], $wire, $wire));
        Assert::false($deep->isCarried(['code' => ['1'], 'any' => '7', 'one' => '5'], $wire, $wire));
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('uncarriedProvider')]
    public function aValueWithNoPairsOfItsOwnIsNotCarried(mixed $value, array $schema): void
    {
        Assert::false((new DeepObjects())->isCarried($value, $schema, $schema));
    }

    public static function uncarriedProvider(): iterable
    {
        yield 'an empty container' => [[], []];
        yield 'an empty member' => [['a' => 'x', 'b' => []], []];
        yield 'an empty name' => [['' => 'x'], []];
        yield 'an opening bracket in a name' => [['a[' => 'x'], []];
        yield 'a closing bracket in a name' => [['a' => ['b]' => 'x']], []];
        yield 'null where a type is declared' => [null, ['type' => 'integer']];
        yield 'a number through a reference' => ['1', ['$ref' => '#/$defs/a~1b', '$defs' => ['a/b' => ['anyOf' => [['type' => 'number'], ['type' => 'string']]]]]];
        yield 'a number through references to itself' => ['1', ['$ref' => '#/$defs/a', '$defs' => ['a' => ['allOf' => [['$ref' => '#/$defs/a'], ['type' => ['integer', 'string']]]]]]];
        yield 'a number by a pattern' => [['k' => '1'], ['patternProperties' => ['^k' => ['type' => ['integer', 'string']]]]];
        yield 'a number at a position' => [['x', '1'], ['prefixItems' => [['type' => 'string'], ['type' => ['integer', 'string']]]]];
        yield 'a number of an extra member' => [['k' => '1'], ['additionalProperties' => ['type' => ['integer', 'string']]]];
        yield 'null where text is declared' => [null, ['type' => 'string']];
        yield 'a number by the first of two schemas' => [['k' => '1'], ['allOf' => [['properties' => ['k' => ['type' => 'integer']]], ['properties' => ['k' => ['type' => 'string']]]]]];
        yield 'a number by the last of two schemas' => [['k' => '1'], ['allOf' => [['properties' => ['k' => ['type' => 'string']]], ['properties' => ['k' => ['type' => 'integer']]]]]];
        yield 'a number by the second pattern' => [['k' => '1'], ['patternProperties' => ['^k' => ['type' => 'string'], '^.' => ['type' => 'integer']]]];
        yield 'a number beside a reference' => ['1', ['allOf' => [['$ref' => '#/$defs/a'], ['type' => 'integer']], '$defs' => ['a' => ['type' => 'string']]]];
        yield 'a boolean' => [['true'], ['items' => ['type' => ['boolean', 'string']]]];
    }

    public function aBooleanWordIsTextWhereNoBooleanMayStand(): void
    {
        Assert::true((new DeepObjects())->isCarried(['true', 'x'], ['items' => ['type' => 'string']], []));
    }

    public function anUntypedPlaceReadsNullAsText(): void
    {
        Assert::true((new DeepObjects())->isCarried(['a' => null], ['type' => 'object'], []));
        Assert::same(DeepObjects::wireValue(['a' => [null, true, 1.5]]), ['a' => ['null', 'true', '1.5']]);
    }

    public function aValueWithNoTextIsAnInvalidCase(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('A deepObject value holds only scalars, lists and objects');

        DeepObjects::wireValue(['a' => new \stdClass()]);
    }

    /** An object keeps to the members it declares, but not where a sibling schema adds others. */
    public function closesAnObjectOnlyWhereNothingAddsToIt(): void
    {
        $object = ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]];
        $closed = $object + ['minProperties' => 1, 'additionalProperties' => false];
        $open = $object + ['minProperties' => 1];
        $deep = new DeepObjects();

        Assert::equals($deep->wireSchema($object), $closed);
        Assert::equals($deep->wireSchema(['anyOf' => [$object]]), ['anyOf' => [$closed]]);
        Assert::equals($deep->wireSchema(['allOf' => [$object]]), ['allOf' => [$open]]);
        Assert::equals($deep->wireSchema(['$ref' => '#/$defs/a', '$defs' => ['a' => $object]]), ['$ref' => '#/$defs/a', '$defs' => ['a' => $open]]);
        Assert::equals($deep->wireSchema($object + ['allOf' => [[]]]), $open + ['allOf' => [[]]]);
        Assert::equals($deep->wireSchema($object + ['$ref' => '#/$defs/a']), $open + ['$ref' => '#/$defs/a']);
        Assert::equals($deep->wireSchema(['type' => 'array', 'items' => $object]), ['type' => 'array', 'minItems' => 1, 'items' => $closed]);
        Assert::equals($deep->wireSchema(['type' => 'object', 'additionalProperties' => $object]), ['type' => 'object', 'minProperties' => 1, 'additionalProperties' => $closed]);
        Assert::equals($deep->wireSchema(['type' => 'object', 'properties' => ['a' => $object]]), ['type' => 'object', 'minProperties' => 1, 'additionalProperties' => false, 'properties' => ['a' => $closed]]);
        Assert::equals($deep->wireSchema(['type' => 'array', 'minItems' => 1]), ['type' => 'array', 'minItems' => 1]);
        Assert::equals($deep->wireSchema(['type' => 'array', 'minItems' => 0]), ['type' => 'array', 'minItems' => 1]);
        Assert::equals($deep->wireSchema($object + ['minProperties' => 2]), $object + ['minProperties' => 2]);
        Assert::equals($deep->wireSchema($object + ['additionalProperties' => true]), $object + ['minProperties' => 1, 'additionalProperties' => true]);
        Assert::equals($deep->wireSchema($object + ['patternProperties' => ['^b' => []]]), $object + ['minProperties' => 1, 'patternProperties' => ['^b' => []]]);
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('spelledProvider')]
    public function aLiteralThatSpellsAnotherTypeIsLeftOutOfTheSchema(array $schema, array $narrowed): void
    {
        $definitions = [
            'n' => ['type' => 'number'], 'code' => ['type' => 'string', 'enum' => ['5', 'x']], 'alias' => ['$ref' => '#/$defs/code'],
            'loop' => ['$ref' => '#/$defs/loop'], 'self' => ['anyOf' => [['type' => 'string'], ['$ref' => '#/$defs/self']]],
            'list' => ['type' => 'array'], 'map' => ['type' => 'object'],
        ];

        Assert::equals((new DeepObjects())->wireSchema($schema, ['$defs' => $definitions]), $narrowed);
    }

    public static function spelledProvider(): iterable
    {
        $integer = ['type' => 'integer'];
        $boolean = ['type' => 'boolean'];
        yield 'of one schema' => [['type' => ['integer', 'string'], 'enum' => ['5', 7, 'x']], ['type' => ['integer', 'string'], 'enum' => [7, 'x']]];
        yield 'of a branch' => [['anyOf' => [$boolean, ['type' => 'string', 'enum' => ['true', '1', 'auto']]]], ['anyOf' => [$boolean, ['type' => 'string', 'enum' => ['1', 'auto']]]]];
        yield 'a branch of nothing else' => [['anyOf' => [['type' => 'string', 'enum' => ['true', 'false']], $boolean]], ['anyOf' => [$boolean]]];
        yield 'a branch that is a const' => [['oneOf' => [['const' => '5'], ['const' => 'x'], $integer]], ['oneOf' => [['const' => 'x'], $integer]]];
        yield 'beside a definition' => [['anyOf' => [['type' => 'string', 'enum' => ['1.5', 'x']], ['$ref' => '#/$defs/n']]], ['anyOf' => [['type' => 'string', 'enum' => ['x']], ['type' => 'number']]]];
        yield 'in a definition' => [['anyOf' => [$integer, ['$ref' => '#/$defs/code']]], ['anyOf' => [$integer, ['type' => 'string', 'enum' => ['x']]]]];
        yield 'in a definition of a definition' => [['oneOf' => [$integer, ['$ref' => '#/$defs/alias']]], ['oneOf' => [$integer, ['type' => 'string', 'enum' => ['x']]]]];
        yield 'in a definition whose type is repeated' => [['anyOf' => [$integer, ['$ref' => '#/$defs/alias', 'type' => 'string']]], ['anyOf' => [$integer, ['type' => 'string', 'enum' => ['x']]]]];
        foreach ([['type' => ['string', 'integer']], ['maxLength' => 1]] as $sibling) {
            $kept = ['oneOf' => [$integer, ['$ref' => '#/$defs/code'] + $sibling]];
            yield 'not a reference beside ' . array_key_first($sibling) => [$kept, $kept];
        }
        foreach (['loop', 'self', 'list', 'map'] as $name) {
            $kept = ['anyOf' => [$integer, ['$ref' => '#/$defs/' . $name]]];
            yield 'not a reference to ' . $name => [$kept, $kept];
        }
        yield 'in a branch of a branch' => [['anyOf' => [$integer, ['anyOf' => [['type' => 'string', 'enum' => ['5', 'x']]]]]], ['anyOf' => [$integer, ['anyOf' => [['type' => 'string', 'enum' => ['x']]]]]]];
        yield 'not of a member beside it' => [['type' => 'object', 'additionalProperties' => false, 'properties' => ['a' => $integer, 'b' => ['type' => 'string', 'enum' => ['5']]]], ['type' => 'object', 'minProperties' => 1, 'additionalProperties' => false, 'properties' => ['a' => $integer, 'b' => ['type' => 'string', 'enum' => ['5']]]]];
        yield 'kept where nothing else is left' => [['type' => ['integer', 'string'], 'enum' => ['5']], ['type' => ['integer', 'string'], 'enum' => ['5']]];
    }

    /** An optional value is left out or sent with something in it, never sent as nothing. */
    public function anOptionalParameterIsEitherAbsentOrNotEmpty(): void
    {
        $contract = $this->contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'array', 'items' => ['type' => 'integer']]]], 'responses' => ['204' => []]]]);
        $random = new Random(1);
        $cases = (new RequestCaseArbitrary())->forOperation($contract->operation('GET /x'));
        $seen = [];
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $query = $cases->generate($random)->value['query'];
            $seen[isset($query['q']) ? 'sent' : 'left out'] = true;
            Assert::true(!isset($query['q']) || $query['q'] !== []);
        }

        Assert::same(count($seen), 2);
    }

    /** A union is drawn by each of its branches, the bare value included. */
    public function everyBranchOfAUnionIsDrawn(): void
    {
        $schema = ['anyOf' => [['type' => 'object', 'properties' => ['gt' => ['type' => 'integer']]], ['type' => 'array', 'items' => ['type' => 'boolean']], ['type' => 'integer']]];
        $contract = $this->contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => $schema]], 'responses' => ['204' => []]]]);
        $random = new Random(1);
        $cases = (new RequestCaseArbitrary())->forOperation($contract->operation('GET /x'));
        $seen = [];
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $value = $cases->generate($random)->value['query']['q'];
            $seen[match (true) {
                is_string($value) => 'bare',
                array_is_list($value) => 'list',
                default => 'object',
            }] = true;
        }

        Assert::same(count($seen), 3);
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('refusedProvider')]
    public function aSchemaWithNoPairsIsRefusedBeforeADraw(array $schema): void
    {
        $prefix = 'Unsupported OpenAPI schema generation for operation "GET /x", query parameter "q": ';
        Expect::exception(UnsupportedGeneration::class)->withMessage($prefix . 'no value of the schema can be written as deepObject pairs');

        (new RequestCaseArbitrary())->forOperation($this->contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => $schema]], 'responses' => ['204' => []]]])->operation('GET /x'));
    }

    public static function refusedProvider(): iterable
    {
        yield 'a name with brackets' => [['type' => 'object', 'required' => ['a[b]'], 'properties' => ['a[b]' => ['type' => 'array', 'items' => ['type' => 'string']]]]];
        yield 'only a string that is a number' => [['type' => 'array', 'items' => ['type' => ['integer', 'string'], 'enum' => ['5']]]];
    }

    public function aFormWithNoPairsIsRefusedBeforeADraw(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation for operation "POST /x", request body "application/x-www-form-urlencoded": no value of the form can be written as deepObject pairs');

        (new RequestCaseArbitrary())->forOperation($this->contract(['post' => ['requestBody' => ['required' => true, 'content' => [self::FORM => [
            'schema' => ['type' => 'object', 'required' => ['q'], 'properties' => ['q' => ['type' => 'object', 'required' => ['a]'], 'properties' => ['a]' => ['type' => 'string']]]]],
            'encoding' => ['q' => ['style' => 'deepObject']],
        ]]], 'responses' => ['204' => []]]])->operation('POST /x'));
    }

    /**
     * A long list of such unions leaves no whole-value filter a chance.
     *
     * @param array<string, mixed> $literals
     */
    #[DataProvider('literalsProvider')]
    public function everyDeepPropertyOfAFormIsNarrowed(array $literals): void
    {
        $union = ['type' => 'array', 'minItems' => 12, 'maxItems' => 16, 'items' => ['anyOf' => [['type' => 'integer', 'enum' => [7]], $literals]]];
        $style = ['style' => 'deepObject'];
        $contract = $this->contract(['post' => ['requestBody' => ['required' => true, 'content' => [self::FORM => [
            'schema' => ['type' => 'object', 'required' => ['p', 'q'], 'additionalProperties' => false, 'properties' => ['p' => $union, 'q' => $union]],
            'encoding' => ['p' => $style, 'q' => $style],
        ]]], 'responses' => ['204' => []]]]);
        $random = new Random(8);
        $cases = (new RequestCaseArbitrary())->forOperation($contract->operation('POST /x'));

        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $value = $cases->generate($random)->value['body']['value'];

            Assert::false(in_array('7', [...$value['p'], ...$value['q']], strict: true));
        }
    }

    /** @param array<string, mixed> $literals */
    #[DataProvider('literalsProvider')]
    public function aLongListInTheQueryIsNarrowed(array $literals): void
    {
        $schema = ['type' => 'array', 'minItems' => 12, 'maxItems' => 16, 'items' => ['anyOf' => [['type' => 'integer', 'minimum' => 3], $literals]]];
        $contract = $this->contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => $schema]], 'responses' => ['204' => []]]]);
        $random = new Random(8);
        $cases = (new RequestCaseArbitrary())->forOperation($contract->operation('GET /x'));

        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $case = $cases->generate($random)->value;

            Assert::same($this->received($contract, 'GET /x', $case)->getQueryParams(), $case['query']);
        }
    }

    public static function literalsProvider(): iterable
    {
        yield 'inline' => [['type' => 'string', 'enum' => ['7', 'x']]];
        yield 'by reference' => [['$ref' => '#/components/schemas/Code']];
        yield 'by a reference to a reference' => [['$ref' => '#/components/schemas/Alias']];
        yield 'in a union of a definition' => [['$ref' => '#/components/schemas/Codes']];
    }

    /** The style belongs to one property; its neighbours keep the form style. */
    public function aFormMixesItsStyles(): void
    {
        $object = ['type' => 'object', 'required' => ['x'], 'properties' => ['x' => ['type' => 'integer']]];
        $contract = $this->contract(['post' => ['requestBody' => ['required' => true, 'content' => [self::FORM => [
            'schema' => ['type' => 'object', 'required' => ['deep', 'flat', 'ids'], 'properties' => ['deep' => $object, 'flat' => $object, 'ids' => ['type' => 'array', 'items' => ['type' => 'integer']]]],
            'encoding' => ['deep' => ['style' => 'deepObject'], 'ids' => ['explode' => false]],
        ]]], 'responses' => ['204' => []]]]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('POST /x'), [
            'operationKey' => 'POST /x', 'path' => [], 'query' => [], 'headers' => [], 'cookies' => [], 'misuse' => null,
            'body' => ['mediaType' => self::FORM, 'encoding' => 'form', 'value' => ['deep' => ['x' => 1], 'flat' => ['x' => 2], 'ids' => [3, 4]]],
        ]);

        Assert::same((string) $request->getBody(), 'deep%5Bx%5D=1&x=2&ids=3,4');
        Assert::true($contract->validateRequest($request)->isValid());
    }

    public function emptyContainersLeaveNoTraceInTheQuery(): void
    {
        $parameter = static fn(string $name): array => ['name' => $name, 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object']];
        $operation = $this->contract(['get' => ['parameters' => [$parameter('p'), $parameter('q')], 'responses' => ['204' => []]]])->operation('GET /x');
        $factory = new Psr17Factory();
        $case = ['operationKey' => 'GET /x', 'path' => [], 'headers' => [], 'cookies' => [], 'misuse' => null, 'body' => null];
        $materializer = new RequestMaterializer($factory, $factory);

        Assert::same($materializer->materialize($operation, ['query' => ['p' => ['a' => []], 'q' => 'x']] + $case)->getUri()->getQuery(), 'q=x');
        Assert::same((string) $materializer->materialize($operation, ['query' => ['p' => ['a' => [[]]]]] + $case)->getUri(), '/x');
    }

    public function anExampleOfANestedParameterIsSent(): void
    {
        $contract = $this->contract(['get' => ['parameters' => [
            ['name' => 'q', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object', 'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer']]]], 'example' => ['ids' => [3, 4]]],
            ['name' => 'p', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer'], 'example' => 5],
        ], 'responses' => ['204' => []]]]);
        $cases = (new DocumentExamples())->forOperation($contract->operation('GET /x'));
        $case = array_values($cases)[0];

        Assert::same($case['query'], ['q' => ['ids' => ['3', '4']], 'p' => '5']);
        Assert::same($this->received($contract, 'GET /x', $case)->getQueryParams(), $case['query']);
    }

    /** A bare value is what a union of scalars and containers can be broken by. */
    public function everyMisuseIsRefusedByTheContract(): void
    {
        $contract = $this->contract(['get' => ['parameters' => [
            ['name' => 'u', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => ['integer', 'array'], 'minimum' => 3, 'items' => ['type' => 'integer']]],
            ['name' => 'l', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'array', 'items' => ['type' => 'string']]],
        ], 'responses' => ['204' => []]]]);
        $operation = $contract->operation('GET /x');
        $factory = new Psr17Factory();
        $random = new Random(2);
        $categories = (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation);

        Assert::true(isset($categories['missing-required']));
        foreach ($categories as $category => $cases) {
            for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                $case = $cases->generate($random)->value;
                $result = $contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $case));
                Assert::false($result->isValid(), $category);
            }
        }
    }

    /** @param array<string, mixed> $pathItem */
    private function contract(array $pathItem): Contract
    {
        return Contract::fromArray(['openapi' => '3.1.0', 'paths' => ['/x' => $pathItem], 'components' => ['schemas' => self::SCHEMAS]]);
    }

    /** @param array<string, mixed> $case */
    private function received(Contract $contract, string $key, array $case): ServerRequestInterface
    {
        $factory = new Psr17Factory();
        $operation = $contract->operation($key);
        Assert::instanceOf($operation, Operation::class);
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);
        $result = $contract->validateRequest($request);
        Assert::true($result->isValid(), rawurldecode($request->getUri() . ' ' . $request->getBody()) . ' ' . ($result->violations[0]->message ?? ''));
        $handler = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;

                return new Response(204);
            }
        };
        (new Psr15Transport($handler, $factory, streams: $factory))->send($request);
        Assert::instanceOf($handler->request, ServerRequestInterface::class);

        return $handler->request;
    }
}
