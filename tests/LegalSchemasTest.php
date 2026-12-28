<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\ValidationResultFormatter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\CompositionArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ContainerArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ScalarArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\SchemaFacts;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PartHeaders;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

/**
 * Legal schemas the review of 2026-12-20 found refused or generated invalid
 * (#185): every case drawn here must pass the contract it was drawn from.
 */
#[Test]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(ResponseCaseArbitrary::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(CompositionArbitraries::class)]
#[Covers(ScalarArbitraries::class)]
#[Covers(FormBodies::class)]
#[Covers(MultipartBodies::class)]
#[Covers(PartHeaders::class)]
final class LegalSchemasTest
{
    #[DataProvider('requestProvider')]
    public function everyDrawnRequestIsValid(array $operation, string $method, string $openapi = '3.1.0'): void
    {
        $contract = self::contract($operation, $method, $openapi);
        $arbitrary = (new RequestCaseArbitrary())->forOperation($contract->operation('x'));
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        for ($seed = 0; $seed < 150; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $result = $contract->validateRequest($materializer->materialize($contract->operation('x'), $case));

            Assert::true($result->isValid(), (new ValidationResultFormatter())->format($result) . ' ' . json_encode($case));
        }
    }

    public static function requestProvider(): iterable
    {
        yield 'query array with items {}' => [['parameters' => [['name' => 'meta', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'array', 'items' => []]]]], 'get'];
        yield 'JSON body array with items {} and a {} property' => [['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['data', 'meta'], 'properties' => ['data' => ['type' => 'array', 'items' => []], 'meta' => []]]]]]], 'post'];
        yield 'JSON body with patternProperties {}' => [['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'minProperties' => 1, 'additionalProperties' => false, 'patternProperties' => ['^x' => []]]]]]], 'post'];
        yield 'multipart array with items {}' => [['requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['tags'], 'properties' => ['tags' => ['type' => 'array', 'items' => []]]]]]]], 'post'];
        yield 'required form body, every property optional' => [['requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'integer']]]]]]], 'patch'];
        yield 'required multipart body, every property optional' => [['requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'array', 'items' => ['type' => 'integer']]]]]]]], 'patch'];
        yield 'required form body with its own floor and typed extras' => [['requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'minProperties' => 2, 'properties' => ['a' => ['type' => 'string']], 'additionalProperties' => ['type' => 'string']]]]]], 'patch'];
        yield 'required nullable form body' => [['requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => ['object', 'null'], 'properties' => ['a' => ['type' => 'string']]]]]]], 'patch'];
        yield 'required nullable form body with its own floor' => [['requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'nullable' => true, 'minProperties' => 1, 'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string']]]]]]], 'patch', '3.0.3'];
        yield 'hostname with a long minLength' => [['parameters' => [['name' => 'h', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'hostname', 'minLength' => 31]]]], 'get'];
        yield 'hostname with a narrow window' => [['parameters' => [['name' => 'h', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'hostname', 'minLength' => 12, 'maxLength' => 14]]]], 'get'];
        yield 'query union with an array member' => [['parameters' => [['name' => 'u', 'in' => 'query', 'required' => true, 'schema' => ['type' => ['string', 'array'], 'items' => ['type' => 'string']]]]], 'get'];
        yield 'query union with an object member' => [['parameters' => [['name' => 'u', 'in' => 'query', 'required' => true, 'schema' => ['type' => ['integer', 'object'], 'properties' => ['a' => ['type' => 'string']]]]]], 'get'];
        yield 'tagged oneOf, nullable branches, 3.1' => [['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['oneOf' => [
            ['type' => ['object', 'null'], 'required' => ['kind'], 'properties' => ['kind' => ['const' => 'a'], 'x' => ['type' => 'string']]],
            ['type' => ['object', 'null'], 'required' => ['kind'], 'properties' => ['kind' => ['const' => 'b'], 'y' => ['type' => 'integer']]],
        ], 'discriminator' => ['propertyName' => 'kind']]]]]], 'post'];
        yield 'tagged oneOf, nullable branches, 3.0' => [['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['oneOf' => [
            ['type' => 'object', 'nullable' => true, 'required' => ['kind'], 'properties' => ['kind' => ['type' => 'string', 'enum' => ['a']], 'x' => ['type' => 'string']]],
            ['type' => 'object', 'nullable' => true, 'required' => ['kind'], 'properties' => ['kind' => ['type' => 'string', 'enum' => ['b']], 'y' => ['type' => 'integer']]],
        ], 'discriminator' => ['propertyName' => 'kind']]]]]], 'post', '3.0.3'];
        yield 'not enum inside a satisfiable range' => [['parameters' => [['name' => 'n', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3, 'not' => ['enum' => [0, 1]]]]]], 'get'];
        yield 'propertyNames pattern with additionalProperties' => [['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'minProperties' => 1, 'propertyNames' => ['pattern' => '^x-'], 'additionalProperties' => ['type' => 'string']]]]]], 'post'];
    }

    #[DataProvider('responseProvider')]
    public function everyDrawnResponseIsValid(array $response): void
    {
        $contract = self::contract(['responses' => ['200' => ['description' => 'ok'] + $response]], 'get');
        $arbitrary = (new ResponseCaseArbitrary())->forOperation($contract->operation('x'), 200);
        $factory = new Psr17Factory();
        $materializer = new ResponseMaterializer($factory, $factory);
        for ($seed = 0; $seed < 100; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $result = $contract->validateResponse('x', $materializer->materialize($contract->operation('x'), $case));

            Assert::true($result->isValid(), (new ValidationResultFormatter())->format($result) . ' ' . json_encode($case));
        }
    }

    public static function responseProvider(): iterable
    {
        yield 'JSON response without a schema' => [['content' => ['application/json' => []]]];
        yield 'JSON response with schema {}' => [['content' => ['application/json' => ['schema' => []]]]];
        yield 'required header with schema {}' => [['headers' => ['X-Any' => ['required' => true, 'schema' => []]]]];
    }

    #[DataProvider('refusedProvider')]
    public function unsatisfiableSchemasAreRefusedAtCompileTime(array $operation, string $method, string $message): void
    {
        $contract = self::contract($operation, $method);

        Expect::exception(UnsupportedGeneration::class)->withMessage($message);

        (new RequestCaseArbitrary())->forOperation($contract->operation('x'));
    }

    public static function refusedProvider(): iterable
    {
        yield 'hostname longer than the generator spells' => [['parameters' => [['name' => 'h', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'hostname', 'minLength' => 40]]]], 'get', 'Unsupported OpenAPI schema generation for operation "x", query parameter "h": format "hostname" cannot satisfy the length window'];
        yield 'not enum covering the whole range' => [['parameters' => [['name' => 'n', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1, 'not' => ['enum' => [0, 1]]]]]], 'get', 'Unsupported OpenAPI schema generation for operation "x", query parameter "n": not excludes every value the source schema can generate'];
        yield 'required multipart body with nothing to send' => [['requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'readOnly' => true]]]]]]], 'post', 'Unsupported OpenAPI schema generation for operation "x", request body "multipart/form-data": a required multipart body needs at least one property it can send'];
    }

    public function anOptionalFormBodyMayStillBeEmpty(): void
    {
        $contract = self::contract(['requestBody' => ['content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]]]]], 'patch');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($contract->operation('x'));
        $empty = 0;
        for ($seed = 0; $seed < 200; ++$seed) {
            $body = $arbitrary->generate(new Random($seed))->value['body'] ?? null;
            if (is_array($body) && $body['value'] === []) {
                ++$empty;
            }
        }

        Assert::true($empty > 0);
    }

    #[DataProvider('hostnameWindowProvider')]
    public function aHostnameWindowIsMetByConstructionAndReachedAtBothEnds(int $min, int $max): void
    {
        $arbitrary = (new ScalarArbitraries(new SchemaFacts()))->string(['type' => 'string', 'format' => 'hostname', 'minLength' => $min, 'maxLength' => $max]);
        $lengths = [];
        for ($seed = 0; $seed < 400; ++$seed) {
            $value = $arbitrary->generate(new Random($seed))->value;
            Assert::true(is_string($value) && preg_match('/^[a-z][a-z0-9]{0,9}(\\.[a-z][a-z0-9]{0,9}){0,2}\z/', $value) === 1, (string) json_encode($value));
            $lengths[strlen($value)] = true;
        }
        ksort($lengths);

        Assert::same(array_keys($lengths), range(max($min, 1), min($max, 32)));
    }

    public static function hostnameWindowProvider(): iterable
    {
        yield 'one character' => [1, 1];
        yield 'the long end' => [30, 32];
        yield 'a band crossing label counts' => [10, 13];
        yield 'two labels exactly' => [21, 22];
        yield 'from zero' => [0, 3];
    }

    public function anOptionalMultipartBodyWithOptionalPropertiesMayBeEmpty(): void
    {
        $contract = self::contract(['requestBody' => ['content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]]]]], 'patch');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($contract->operation('x'));
        $empty = 0;
        for ($seed = 0; $seed < 200; ++$seed) {
            $body = $arbitrary->generate(new Random($seed))->value['body'] ?? null;
            if (is_array($body) && ($body['parts'] ?? null) === []) {
                ++$empty;
            }
        }

        Assert::true($empty > 0);
    }

    public function aRequiredFormBodyKeepsItsOwnMinPropertiesAndExtras(): void
    {
        $contract = self::contract(['requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'minProperties' => 2, 'properties' => ['a' => ['type' => 'string']], 'additionalProperties' => ['type' => 'string']]]]]], 'patch');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($contract->operation('x'));
        for ($seed = 0; $seed < 50; ++$seed) {
            $value = $arbitrary->generate(new Random($seed))->value['body']['value'] ?? [];
            Assert::true(is_array($value) && count($value) >= 2);
        }
    }

    public function aRequiredFormBodyWithOptionalPropertiesSendsNoUndeclaredMember(): void
    {
        $contract = self::contract(['requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string']]]]]]], 'patch');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($contract->operation('x'));
        for ($seed = 0; $seed < 100; ++$seed) {
            $value = $arbitrary->generate(new Random($seed))->value['body']['value'] ?? [];
            Assert::true(is_array($value) && $value !== [] && array_diff(array_keys($value), ['a', 'b']) === []);
        }
    }

    private static function contract(array $operation, string $method, string $openapi = '3.1.0'): Contract
    {
        return Contract::fromArray([
            'openapi' => $openapi,
            'info' => ['title' => 't', 'version' => '1'],
            'paths' => ['/x' => [$method => $operation + ['operationId' => 'x', 'responses' => ['200' => ['description' => 'ok']]]]],
        ]);
    }
}
