<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\SentBody;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\TextWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * `anyOf: [X, {type: "null"}]` is how OAS 3.1 generators spell an optional
 * value. The wire form follows X, wherever the value travels.
 */
#[Test]
#[Covers(SchemaShape::class)]
#[Covers(ParameterSchemas::class)]
#[Covers(FormBodies::class)]
#[Covers(MultipartBodies::class)]
#[Covers(TextWitness::class)]
#[Covers(SentBody::class)]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(ResponseCaseArbitrary::class)]
final class NullableShapesTest
{
    private const array ITEMS = ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 2, 'maxItems' => 4];

    #[DataProvider('listProvider')]
    public function aListThatMayBeNullTravelsAsAList(string $in, array $schema): void
    {
        $contract = $this->contract($in, $schema);
        $operation = $contract->operation('o');
        $factory = new Psr17Factory();
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);

        for ($seed = 1; $seed <= 30; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

            Assert::same($contract->validateRequest($request)->violations, []);

            if ($in === 'multipart') {
                Assert::true(substr_count((string) $request->getBody(), 'name="v"') >= 2);
            } else {
                $value = $in === 'form' ? $case['body']['value']['v'] : $case[['path' => 'path', 'query' => 'query', 'header' => 'headers', 'cookie' => 'cookies'][$in]]['v'];
                Assert::true(is_array($value) && count($value) >= 2);
            }
        }
    }

    public static function listProvider(): iterable
    {
        $spellings = [
            'anyOf' => ['anyOf' => [self::ITEMS, ['type' => 'null']]],
            'oneOf, null first, annotated' => ['title' => 'V', 'default' => null, 'oneOf' => [['type' => ['null']], self::ITEMS]],
            'const null' => ['anyOf' => [self::ITEMS, ['const' => null]]],
            'enum null' => ['anyOf' => [self::ITEMS, ['enum' => [null]]]],
            'nested union' => ['anyOf' => [['anyOf' => [self::ITEMS, ['type' => 'null']]], ['type' => 'null']]],
            'type list' => ['type' => ['array', 'null']] + self::ITEMS,
        ];
        foreach (['path', 'query', 'header', 'cookie', 'form', 'multipart'] as $in) {
            foreach ($spellings as $name => $schema) {
                yield $in . ', ' . $name => [$in, $schema];
            }
        }
    }

    #[DataProvider('scalarProvider')]
    public function aParameterThatMayBeNullIsNeverTheWordNull(array $schema): void
    {
        foreach (['path', 'query', 'header', 'cookie'] as $in) {
            $operation = $this->contract($in, $schema)->operation('o');
            $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
            for ($seed = 1; $seed <= 40; ++$seed) {
                Assert::false(str_contains(json_encode($arbitrary->generate(new Random($seed))->value, JSON_THROW_ON_ERROR), '"null"'));
            }
        }
    }

    public static function scalarProvider(): iterable
    {
        yield 'one branch' => [['anyOf' => [['type' => 'integer'], ['type' => 'null']]]];
        yield 'two branches' => [['anyOf' => [['type' => 'integer'], ['type' => 'boolean'], ['type' => 'null']]]];
        yield 'beside an assertion' => [['enum' => [1, 2, null], 'anyOf' => [['type' => 'integer'], ['type' => 'null']]]];
    }

    #[DataProvider('bodyProvider')]
    public function aUnionInABodyIsWrittenByItsScalarBranches(string $in): void
    {
        $contract = $this->contract($in, ['anyOf' => [['type' => 'integer'], self::ITEMS]]);
        $operation = $contract->operation('o');
        $factory = new Psr17Factory();
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        for ($seed = 1; $seed <= 30; ++$seed) {
            $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $arbitrary->generate(new Random($seed))->value);

            Assert::same($contract->validateRequest($request)->violations, []);
        }
    }

    public static function bodyProvider(): iterable
    {
        yield 'form' => ['form'];
        yield 'multipart' => ['multipart'];
    }

    public function aFormUnionOfListsIsRefusedByName(): void
    {
        $operation = $this->contract('form', ['oneOf' => [self::ITEMS, ['type' => 'array', 'items' => ['type' => 'boolean'], 'minItems' => 1]]])->operation('o');
        $refusal = null;

        try {
            (new RequestCaseArbitrary())->forOperation($operation);
        } catch (UnsupportedGeneration $exception) {
            $refusal = $exception->getMessage();
        }

        Assert::string((string) $refusal)->contains('form property "v" is a union of lists or objects, which no single style writes');
    }

    public function aResponseHeaderListThatMayBeNullIsAList(): void
    {
        $contract = Contract::fromArray(['openapi' => '3.1.0', 'info' => ['title' => 't', 'version' => '1'], 'paths' => ['/a' => ['get' => [
            'operationId' => 'o',
            'responses' => ['200' => ['description' => '', 'headers' => ['X-V' => ['required' => true, 'schema' => ['anyOf' => [self::ITEMS, ['type' => 'null']]]]]]],
        ]]]]);
        $operation = $contract->operation('o');
        $factory = new Psr17Factory();
        $arbitrary = (new ResponseCaseArbitrary())->forOperation($operation, 200);
        for ($seed = 1; $seed <= 30; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $response = (new ResponseMaterializer($factory, $factory))->materialize($operation, $case);

            Assert::true(count($case['headers']['X-V']) >= 2);
            Assert::same($contract->validateResponse('o', $response)->violations, []);
        }
    }

    public function aNullableObjectKeepsItsUnion(): void
    {
        $schema = ['anyOf' => [['type' => 'object', 'properties' => ['a' => ['type' => 'integer']]], ['type' => 'null']]];

        Assert::same(SchemaShape::withoutNullBranch($schema), $schema);
        Assert::same(SchemaShape::container($schema), $schema);
    }

    #[DataProvider('foldingProvider')]
    public function theNullBranchIsFolded(array $schema, array $expected): void
    {
        Assert::same(SchemaShape::withoutNullBranch($schema), $expected);
    }

    public static function foldingProvider(): iterable
    {
        $null = ['type' => 'null'];
        $integer = ['type' => 'integer'];
        $boolean = ['type' => 'boolean'];
        yield 'annotations stay' => [['title' => 'V', 'anyOf' => [self::ITEMS, $null]], ['title' => 'V'] + self::ITEMS];
        yield 'an assertion stays beside the union' => [['minItems' => 1, 'anyOf' => [self::ITEMS, $null]], ['minItems' => 1, 'anyOf' => [self::ITEMS]]];
        yield 'several branches stay a union' => [['anyOf' => [$null, $integer, $boolean]], ['anyOf' => [$integer, $boolean]]];
        yield 'a union without null' => [['anyOf' => [$integer]], ['anyOf' => [$integer]]];
        yield 'nothing but null' => [['anyOf' => [$null]], ['anyOf' => [$null]]];
        yield 'the second union after a plain one' => [['anyOf' => [$integer, $boolean], 'oneOf' => [$integer, $null]], ['anyOf' => [$integer, $boolean], 'oneOf' => [$integer]]];
        yield 'both unions' => [['anyOf' => [$integer, $null], 'oneOf' => [$boolean, $null]], ['anyOf' => [$integer], 'oneOf' => [$boolean]]];
    }

    public function onlyAContainerLosesItsNull(): void
    {
        $scalar = ['nullable' => true, 'anyOf' => [['type' => 'integer'], ['type' => 'null']]];

        Assert::same(SchemaShape::container($scalar), $scalar);
        Assert::same(SchemaShape::container(['type' => ['null', 'object'], 'nullable' => true]), ['type' => ['object']]);
        Assert::same(SchemaShape::container(['type' => 'array', 'nullable' => true]), ['type' => 'array']);
    }

    public function theScalarBranchesAreAListOfTheirOwn(): void
    {
        Assert::same(SchemaShape::scalarBranches(['anyOf' => [self::ITEMS, ['type' => 'integer'], ['type' => 'object']]]), ['anyOf' => [['type' => 'integer']]]);
        Assert::null(SchemaShape::scalarBranches(['oneOf' => [self::ITEMS]]));
    }

    /** A `deepObject` property keeps the object of its union, and the property after it is still a list. */
    public function aDeepObjectPropertyKeepsItsUnion(): void
    {
        $contract = Contract::fromArray(['openapi' => '3.1.0', 'info' => ['title' => 't', 'version' => '1'], 'paths' => ['/a' => ['post' => [
            'operationId' => 'o',
            'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => [
                'schema' => ['type' => 'object', 'required' => ['d', 'v', 'w'], 'additionalProperties' => false, 'properties' => [
                    'd' => ['anyOf' => [['type' => 'object', 'required' => ['a'], 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'integer']]], ['type' => 'integer']]],
                    'v' => ['anyOf' => [self::ITEMS, ['type' => 'null']]],
                    'w' => ['anyOf' => [['type' => 'array', 'minItems' => 2], ['type' => 'array', 'maxItems' => 4]]] + self::ITEMS,
                ]],
                'encoding' => ['d' => ['style' => 'deepObject', 'explode' => true]],
            ]]],
            'responses' => ['200' => ['description' => '']],
        ]]]]);
        $operation = $contract->operation('o');
        $factory = new Psr17Factory();
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        $objects = 0;
        for ($seed = 1; $seed <= 40; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $objects += (int) is_array($case['body']['value']['d']);

            Assert::true(is_array($case['body']['value']['v']));
            Assert::same($contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $case))->violations, []);
        }

        Assert::true($objects > 0 && $objects < 40);
    }

    public function anOptionalBodyKeepsEveryFieldOfItsOperation(): void
    {
        $operation = Contract::fromArray(['openapi' => '3.1.0', 'info' => ['title' => 't', 'version' => '1'], 'paths' => ['/a' => ['post' => [
            'operationId' => 'o', 'summary' => 's', 'description' => 'd', 'tags' => ['t'], 'deprecated' => true, 'x-owner' => 'team',
            'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'integer']]]],
            'responses' => ['200' => ['description' => '']],
        ]]]])->operation('o');
        $sent = SentBody::of($operation);

        Assert::true($sent->requestBody['required']);
        Assert::same(array_replace(get_object_vars($sent), ['requestBody' => $operation->requestBody]), get_object_vars($operation));
        Assert::same($sent->extensions, ['x-owner' => 'team']);
    }

    private function contract(string $in, array $schema): Contract
    {
        $operation = ['operationId' => 'o', 'responses' => ['200' => ['description' => '']]];
        if ($in === 'form' || $in === 'multipart') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                $in === 'form' ? 'application/x-www-form-urlencoded' : 'multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['v'], 'properties' => ['v' => $schema]]],
            ]];
        } else {
            $operation['parameters'] = [['name' => 'v', 'in' => $in, 'required' => true, 'schema' => $schema]];
        }

        return Contract::fromArray(['openapi' => '3.1.0', 'info' => ['title' => 't', 'version' => '1'], 'paths' => [$in === 'path' ? '/a/{v}' : '/a' => ['post' => $operation]]]);
    }
}
