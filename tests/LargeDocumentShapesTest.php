<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\CallableTransport;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ContainerArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\OperationCoverage;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * Shapes the published documents of GitHub and Stripe use and the document
 * of this suite did not: each one was refused late, refused for a wrong
 * reason or generated as something the contract does not accept.
 */
#[Test]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(NegativeResponseCaseArbitrary::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(ContractSuite::class)]
#[Covers(CaseMaps::class)]
final class LargeDocumentShapesTest
{
    private const int DRAWS = 60;

    /** @param array<string, mixed> $schema */
    #[DataProvider('unionParameterProvider')]
    public function aUnionParameterTravelsAsAScalar(array $schema): void
    {
        $contract = self::contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'required' => true, 'schema' => $schema]], 'responses' => ['204' => []]]]);
        $operation = $contract->operation('GET /x');
        $cases = (new RequestCaseArbitrary())->forOperation($operation);
        $random = new Random(5);
        $factory = new Psr17Factory();

        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $case = $cases->generate($random)->value;
            Assert::true(is_string($case['query']['q']));
            Assert::true($contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $case))->isValid());
        }
    }

    public static function unionParameterProvider(): iterable
    {
        yield 'a string or a list' => [['oneOf' => [['type' => 'string'], ['type' => 'array', 'items' => ['type' => 'string']]]]];
        yield 'an object or a string' => [['anyOf' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']]], ['type' => 'string']]]];
    }

    /** @param array<string, mixed> $parameter */
    #[DataProvider('refusedParameterProvider')]
    public function aParameterWithNoWireFormIsRefusedBeforeADraw(array $parameter, string $reason): void
    {
        $contract = self::contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query'] + $parameter], 'responses' => ['204' => []]]]);
        $message = 'Unsupported OpenAPI schema generation for operation "GET /x", query parameter "q": ' . $reason;
        $factory = new Psr17Factory();
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->allSafeOperations()
            ->coverage(new OperationCoverage())
            ->transport(new CallableTransport(static fn(): Response => new Response(204)));

        Assert::same($suite->generationCoverage(), ['GET /x' => ['supported' => false, 'reason' => $message]]);
        Assert::same($suite->coverageReport()->reasons, ['GET /x' => $message]);
    }

    public static function refusedParameterProvider(): iterable
    {
        $list = ['type' => 'array', 'items' => ['type' => 'string']];
        $deep = 'style "deepObject" carries an object, and the schema declares no object type';
        yield 'deepObject of a list' => [['style' => 'deepObject', 'explode' => true, 'schema' => $list], $deep];
        yield 'deepObject of a union' => [['style' => 'deepObject', 'explode' => true, 'schema' => ['anyOf' => [['type' => 'object', 'properties' => ['gt' => ['type' => 'integer']]], ['type' => 'integer']]]], $deep];
        yield 'a union of containers' => [['schema' => ['anyOf' => [$list, ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string']]]]]], 'Parameter values must be scalar, arrays, or objects with scalar properties'];
    }

    public function aDeepObjectIsStillGenerated(): void
    {
        $contract = self::contract(['get' => ['parameters' => [['name' => 'q', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'integer']]]]], 'responses' => ['204' => []]]]);
        $operation = $contract->operation('GET /x');
        $case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(1))->value;
        $factory = new Psr17Factory();

        Assert::true(isset($case['query']['q']['a']));
        Assert::true($contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $case))->isValid());
    }

    public function aNullableBodyIsBrokenOnlyWhereItHasMembers(): void
    {
        $body = ['content' => ['application/json' => ['schema' => ['type' => 'object', 'nullable' => true, 'additionalProperties' => false, 'required' => ['n'], 'properties' => ['n' => ['type' => 'integer', 'minimum' => 1]]]]]];
        $contract = self::contract(['post' => ['requestBody' => ['required' => true] + $body, 'responses' => ['200' => $body]]], '3.0.3');
        $operation = $contract->operation('POST /x');
        $factory = new Psr17Factory();
        $random = new Random(3);
        $requests = (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation);
        $responses = (new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200);
        Assert::true(isset($requests['additional-properties'], $requests['body-type'], $responses['additional-properties'], $responses['type'], $responses['missing-required']));

        foreach ($requests as $category => $cases) {
            for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                Assert::false($contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $cases->generate($random)->value))->isValid(), $category);
            }
        }
        foreach ($responses as $category => $cases) {
            for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                Assert::false($contract->validateResponse('POST /x', (new ResponseMaterializer($factory, $factory))->materialize($operation, $cases->generate($random)->value))->isValid(), $category);
            }
        }

        $seen = [];
        $valid = (new ResponseCaseArbitrary())->forOperation($operation, 200);
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $seen[get_debug_type($valid->generate($random)->value['body']['value'])] = true;
        }
        Assert::same(count($seen), 2);
    }

    public function anObjectHasAsManyMembersAsItDeclares(): void
    {
        $properties = [];
        for ($index = 0; $index < 40; ++$index) {
            $properties['m' . $index] = ['type' => 'boolean'];
        }
        $names = array_keys($properties);
        $compiler = new SchemaArbitraryCompiler();
        $random = new Random(2);

        Assert::same(array_keys($compiler->compile(['type' => 'object', 'required' => $names, 'properties' => $properties])->generate($random)->value), $names);

        $optional = $compiler->compile(['type' => 'object', 'properties' => $properties]);
        $capped = $compiler->compile(['type' => 'object', 'properties' => $properties, 'maxProperties' => 3]);
        $drawn = [];
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $drawn += $optional->generate($random)->value;
            Assert::true(count($capped->generate($random)->value) <= 3);
        }
        Assert::same(count($drawn), 40);

        $refused = null;

        try {
            $compiler->compile(['type' => 'object', 'required' => $names, 'properties' => $properties, 'maxProperties' => 39]);
        } catch (UnsupportedGeneration $refused) {
        }
        Assert::string($refused?->getMessage() ?? '')->contains('required properties exceed maxProperties');
    }

    /** @param array<string, mixed> $item */
    private static function contract(array $item, string $version = '3.1.0'): Contract
    {
        return Contract::fromArray(['openapi' => $version, 'paths' => ['/x' => $item]]);
    }
}
