<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\Credentials;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\Tests\Support\ServerContracts;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Property;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(RequestMaterializer::class)]
#[Covers(MultipartWriter::class)]
#[Covers(CaseMaps::class)]
#[Covers(ParameterSerializer::class)]
final class RequestMaterializerTest
{
    public function serializesSupportedLocationsIntoAContractValidRequest(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => [
                '/pets/{id}/{labels}' => [
                    'get' => [
                        'operationId' => 'pets.get',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'style' => 'matrix', 'explode' => false, 'schema' => ['type' => 'integer']],
                            ['name' => 'labels', 'in' => 'path', 'required' => true, 'style' => 'label', 'explode' => true, 'schema' => ['type' => 'array', 'items' => ['type' => 'string']]],
                            ['name' => 'tags', 'in' => 'query', 'style' => 'pipeDelimited', 'schema' => ['type' => 'array', 'items' => ['type' => 'string']]],
                            ['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'schema' => ['type' => 'object', 'properties' => ['state' => ['type' => 'string']]]],
                            ['name' => 'X-Flags', 'in' => 'header', 'style' => 'simple', 'explode' => false, 'schema' => ['type' => 'array', 'items' => ['type' => 'string']]],
                            ['name' => 'session', 'in' => 'cookie', 'style' => 'form', 'schema' => ['type' => 'string']],
                        ],
                        'responses' => ['200' => []],
                    ],
                ],
            ],
        ]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('pets.get'), [
            'operationKey' => 'pets.get',
            'path' => ['id' => '42', 'labels' => ['small', 'friendly']],
            'query' => ['tags' => ['small', 'friendly'], 'filter' => ['state' => 'active']],
            'headers' => ['X-Flags' => ['a', 'b']],
            'cookies' => ['session' => 'abc'],
            'body' => null,
            'misuse' => null,
        ]);

        Assert::same($request->getUri()->getPath(), '/pets/;id=42/.small.friendly');
        Assert::same($request->getUri()->getQuery(), 'tags=small%7Cfriendly&filter%5Bstate%5D=active');
        Assert::same($request->getHeaderLine('X-Flags'), 'a,b');
        Assert::same($request->getHeaderLine('Cookie'), 'session=abc');
        Assert::true($request->getBody()->isReadable());
    }

    public function acceptsAnEmptyDeepObject(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets' => ['get' => [
                'operationId' => 'pets.list',
                'parameters' => [[
                    'name' => 'filter',
                    'in' => 'query',
                    'style' => 'deepObject',
                    'schema' => ['type' => 'object', 'properties' => ['state' => ['type' => 'string']]],
                ]],
                'responses' => ['200' => []],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('pets.list'), [
            'operationKey' => 'pets.list',
            'path' => [],
            'query' => ['filter' => []],
            'headers' => [],
            'cookies' => [],
            'body' => null,
            'misuse' => null,
        ]);

        Assert::same($request->getUri()->getQuery(), '');
        Assert::true($request->getBody()->isReadable());
    }

    /**
     * A query credential and an exploded object query parameter that admits
     * undeclared members cannot share a query string: the style claims every
     * pair a sibling parameter does not, so the credential becomes one of the
     * parameter's members. The operation was then exercised with a value other
     * than the case recorded, and where the object is constrained the case
     * this package called valid came back reported as invalid.
     *
     * Every other shape is unambiguous and passes through: only the exploded
     * form style over an open object claims what it did not declare.
     *
     * @param array<string, mixed> $overrides
     * @param string|list<string>|array<string, string> $value
     */
    #[DataProvider('credentialAmbiguityProvider')]
    public function failsClosedWhenAQueryCredentialCannotBeToldApart(array $overrides, string|array $value, bool $ambiguous): void
    {
        $operation = new Operation(
            key: 'creds.get',
            operationId: 'creds.get',
            method: 'GET',
            path: '/creds',
            // Three leading parameters, each cleared by a different clause of
            // the check: the search has to keep looking past every one of them
            // rather than stop at the first it clears.
            parameters: [
                ['name' => 'page', 'in' => 'query', 'required' => true, 'style' => 'form',
                    'explode' => false, 'allowReserved' => false, 'schema' => ['type' => 'integer']],
                ['name' => 'q', 'in' => 'query', 'required' => true, 'style' => 'form',
                    'explode' => true, 'allowReserved' => false, 'schema' => ['type' => 'string']],
                ['name' => 'closed', 'in' => 'query', 'required' => true, 'style' => 'form',
                    'explode' => true, 'allowReserved' => false,
                    'schema' => ['type' => 'object', 'properties' => ['b' => ['type' => 'string']], 'additionalProperties' => false]],
                array_merge([
                    'name' => 'filter', 'in' => 'query', 'required' => true, 'style' => 'form',
                    'explode' => true, 'allowReserved' => false,
                    'schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]],
                ], $overrides),
            ],
        );
        $factory = new Psr17Factory();
        $case = [
            'operationKey' => 'creds.get', 'path' => [],
            'query' => ['page' => '1', 'q' => 'x', 'closed' => ['b' => 'y'], 'filter' => $value],
            'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null,
        ];
        $credentials = new Credentials(query: ['api_key' => 'SECRET']);

        if (!$ambiguous) {
            $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case, $credentials);
            Assert::string($request->getUri()->getQuery())->contains('api_key=SECRET');

            return;
        }

        try {
            (new RequestMaterializer($factory, $factory))->materialize($operation, $case, $credentials);
        } catch (UnsupportedGeneration $exception) {
            Assert::string($exception->getMessage())->contains('api_key')->contains('"filter"');

            return;
        }

        Assert::true(actual: false, message: 'Expected the ambiguous credential to fail closed');
    }

    /** @return iterable<string, array{array<string, mixed>, string|list<string>|array<string, string>, bool}> */
    public static function credentialAmbiguityProvider(): iterable
    {
        $object = ['a' => 'x'];

        yield 'exploded form over an open object claims every stray pair' => [[], $object, true];
        yield 'an object implied by properties alone is still an object' => [
            ['schema' => ['properties' => ['a' => ['type' => 'string']]]], $object, true,
        ];
        yield 'a closed object claims only its own members' => [
            ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'additionalProperties' => false]], $object, false,
        ];
        yield 'an unexploded object travels under its own name' => [['explode' => false], $object, false];
        yield 'deepObject claims only its bracketed prefix' => [['style' => 'deepObject'], $object, false];
        yield 'a scalar parameter claims nothing' => [['schema' => ['type' => 'string']], 'x', false];
        yield 'a list parameter claims only its own name' => [
            ['schema' => ['type' => 'array', 'items' => ['type' => 'string']]], ['x'], false,
        ];
        yield 'a header parameter shares no query string' => [
            ['in' => 'header', 'name' => 'X-Filter', 'style' => 'simple'], $object, false,
        ];
    }

    /**
     * A credential in a header or a cookie shares nothing with a query
     * parameter, whatever the parameter's style.
     */
    public function acceptsANonQueryCredentialBesideAnOpenObjectParameter(): void
    {
        $operation = new Operation(
            key: 'creds.get',
            operationId: 'creds.get',
            method: 'GET',
            path: '/creds',
            parameters: [[
                'name' => 'filter', 'in' => 'query', 'required' => true, 'style' => 'form',
                'explode' => true, 'allowReserved' => false,
                'schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]],
            ]],
        );
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, [
            'operationKey' => 'creds.get', 'path' => [], 'query' => ['filter' => ['a' => 'x']],
            'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null,
        ], new Credentials(headers: ['X-Api-Key' => 'SECRET']));

        Assert::same($request->getHeaderLine('X-Api-Key'), 'SECRET');
        Assert::same($request->getUri()->getQuery(), 'a=x');
    }

    /**
     * The specification defines `allowReserved` for `in: query` only. Honouring
     * it wherever the location was not `path` applied a rule the document never
     * stated for a header or a cookie, and a raw reserved character there is
     * read by the contract as the separator it looks like.
     *
     * @param 'header'|'cookie' $location
     */
    #[DataProvider('nonQueryReservedProvider')]
    public function ignoresAllowReservedOutsideTheQuery(string $location, string $value, string $expected): void
    {
        $operation = new Operation(
            key: 'reserved.elsewhere',
            operationId: 'reserved.elsewhere',
            method: 'GET',
            path: '/items',
            parameters: [[
                'name' => $location === 'header' ? 'X-Filter' : 'filter',
                'in' => $location, 'required' => true, 'style' => $location === 'header' ? 'simple' : 'form',
                'explode' => false, 'allowReserved' => true, 'schema' => ['type' => 'string'],
            ]],
        );
        $factory = new Psr17Factory();
        $case = [
            'operationKey' => 'reserved.elsewhere', 'path' => [], 'query' => [],
            'headers' => $location === 'header' ? ['X-Filter' => $value] : [],
            'cookies' => $location === 'cookie' ? ['filter' => $value] : [],
            'body' => null, 'misuse' => null,
        ];
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same(
            $location === 'header' ? $request->getHeaderLine('X-Filter') : $request->getHeaderLine('Cookie'),
            $expected,
        );
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function nonQueryReservedProvider(): iterable
    {
        // A cookie is percent-encoded, so ignoring `allowReserved` there is
        // visible as an escape that stayed. A header carries no encoding at
        // all now (openapi-contract#66), so there is nothing for the flag to
        // permit — which is the same statement reached from the other side.
        yield 'header' => ['header', 'a/b:c', 'a/b:c'];
        yield 'cookie' => ['cookie', 'a/b:c', 'filter=a%2Fb%3Ac'];
    }

    public function keepsReservedPathSlashInsideTemplateSlot(): void
    {
        $operation = new Operation(
            key: 'path.reserved',
            operationId: 'path.reserved',
            method: 'GET',
            path: '/items/{id}',
            parameters: [[
                'name' => 'id', 'in' => 'path', 'required' => true, 'style' => 'simple',
                'explode' => false, 'allowReserved' => true, 'schema' => ['type' => 'string'],
            ]],
        );
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, [
            'operationKey' => 'path.reserved', 'path' => ['id' => 'a/b'], 'query' => [],
            'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null,
        ]);

        Assert::same($request->getUri()->getPath(), '/items/a%2Fb');
    }

    public function preservesNestedJsonObjectsAndArrays(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/items' => ['post' => [
                'operationId' => 'items.create',
                'requestBody' => [
                    'required' => true,
                    'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['items', 'metadata'],
                        'properties' => [
                            'items' => ['type' => 'array', 'items' => [
                                'type' => 'object',
                                'required' => ['name'],
                                'properties' => ['name' => ['type' => 'string']],
                            ]],
                            'metadata' => ['type' => 'object'],
                        ],
                    ]]],
                ],
                'responses' => ['204' => []],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('items.create'), [
            'operationKey' => 'items.create',
            'path' => [],
            'query' => [],
            'headers' => [],
            'cookies' => [],
            'body' => [
                'mediaType' => 'application/json',
                'encoding' => 'json',
                'value' => ['items' => [['name' => 'first'], ['name' => 'second']], 'metadata' => []],
            ],
            'misuse' => null,
        ]);

        Assert::same((string) $request->getBody(), '{"items":[{"name":"first"},{"name":"second"}],"metadata":{}}');
        Assert::same($request->getHeaderLine('Content-Type'), 'application/json');
        Assert::true($contract->validateRequest($request)->isValid());
    }

    public function convertsStructuralArrayAndObjectSchemasToJsonObjects(): void
    {
        $operation = $this->bodyOperation([
            'content' => ['application/json' => ['schema' => [
                'properties' => [
                    'items' => ['items' => ['properties' => ['name' => ['type' => 'string']]]],
                ],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $this->bodyCase('body.test', [
            'mediaType' => 'application/json',
            'encoding' => 'json',
            'value' => ['items' => [['name' => 'first']]],
        ]));

        Assert::same((string) $request->getBody(), '{"items":[{"name":"first"}]}');

        $emptyNested = $operation;
        $request = (new RequestMaterializer($factory, $factory))->materialize($emptyNested, $this->bodyCase('body.test', [
            'mediaType' => 'application/json',
            'encoding' => 'json',
            'value' => ['items' => [[]]],
        ]));

        Assert::same((string) $request->getBody(), '{"items":[{}]}');
    }

    public function rejectsCaseForAnotherOperation(): void
    {
        Expect::exception(\InvalidArgumentException::class);

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize($this->bodyOperation([]), $this->bodyCase('other', null));
    }

    public function refusesACaseMissingAKeyByName(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Case is missing the "cookies" key');

        $factory = new Psr17Factory();
        $operation = new Operation(key: 'op', operationId: 'op', method: 'GET', path: '/op');

        (new RequestMaterializer($factory, $factory))->materialize($operation, ['operationKey' => 'op', 'path' => [], 'query' => [], 'headers' => [], 'body' => null, 'misuse' => null]);
    }

    public function rejectsMissingBodyContentDefinition(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Request body media type "application/json" is not declared');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['required' => true]),
            $this->bodyCase('body.test', ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => 'value']),
        );
    }

    public function rejectsUndeclaredBodyMediaType(): void
    {
        Expect::exception(InvalidCase::class);

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['application/json' => ['schema' => ['type' => 'string']]]]),
            $this->bodyCase('body.test', ['mediaType' => 'application/problem+json', 'encoding' => 'json', 'value' => 'value']),
        );
    }

    public function appliesCredentialsToABodylessRequest(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', null),
            new Credentials(headers: ['X-Api-Key' => ['token']]),
        );

        Assert::same($request->getHeaderLine('X-Api-Key'), 'token');
    }

    public function appliesCredentialsToARequestWithABody(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['application/json' => ['schema' => ['type' => 'object']]]]),
            $this->bodyCase('body.test', ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => ['a' => 'x']]),
            new Credentials(headers: ['X-Api-Key' => ['token']]),
        );

        Assert::same($request->getHeaderLine('X-Api-Key'), 'token');
        Assert::same((string) $request->getBody(), '{"a":"x"}');
    }

    public function keepsReservedCharactersForAnAllowReservedQueryParameter(): void
    {
        $operation = new Operation(
            key: 'query.reserved',
            operationId: 'query.reserved',
            method: 'GET',
            path: '/items',
            parameters: [[
                'name' => 'q', 'in' => 'query', 'required' => false, 'style' => 'form',
                'explode' => true, 'allowReserved' => true, 'schema' => ['type' => 'string'],
            ]],
        );
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, [
            'operationKey' => 'query.reserved', 'path' => [], 'query' => ['q' => 'a/b:c'],
            'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null,
        ]);

        Assert::same($request->getUri()->getQuery(), 'q=a/b:c');
    }

    public function reportsUndeclaredMediaTypeWithAnExactMessage(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Request body media type "application/problem+json" is not declared');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['application/json' => ['schema' => ['type' => 'string']]]]),
            $this->bodyCase('body.test', ['mediaType' => 'application/problem+json', 'encoding' => 'json', 'value' => 'value']),
        );
    }

    public function prefersTheDeclaredDefinitionOverTheJsonFallbackForAMediaTypeMisuse(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => [
                'text/plain' => ['schema' => ['type' => 'object']],
                'application/json' => ['schema' => ['poison']],
            ]]),
            $this->misuseBodyCase('media-type', ['mediaType' => 'text/plain', 'encoding' => 'json', 'value' => ['a' => 'x']]),
        );

        Assert::same((string) $request->getBody(), '{"a":"x"}');
        Assert::same($request->getHeaderLine('Content-Type'), 'text/plain');
    }

    public function usesTheJsonFallbackOnlyForAMediaTypeMisuseKind(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => [
                'text/plain' => ['schema' => ['type' => 'object']],
                'application/json' => ['schema' => ['poison']],
            ]]),
            $this->misuseBodyCase('type', ['mediaType' => 'text/plain', 'encoding' => 'json', 'value' => ['a' => 'x']]),
        );

        Assert::same((string) $request->getBody(), '{"a":"x"}');
    }

    public function fallbackMatchesAJsonMediaTypeCaseInsensitivelyWithParameters(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['Application/JSON ; charset=utf-8' => ['schema' => ['type' => 'object']]]]),
            $this->misuseBodyCase('media-type', ['mediaType' => 'application/xml', 'encoding' => 'json', 'value' => ['a' => 'x']]),
        );

        Assert::same((string) $request->getBody(), '{"a":"x"}');
        Assert::same($request->getHeaderLine('Content-Type'), 'application/xml');
    }

    public function fallbackSkipsANonJsonDefinitionBeforeTheJsonOne(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => [
                'text/plain' => ['schema' => ['poison']],
                'application/json' => ['schema' => ['type' => 'object']],
            ]]),
            $this->misuseBodyCase('media-type', ['mediaType' => 'application/xml', 'encoding' => 'json', 'value' => ['a' => 'x']]),
        );

        Assert::same((string) $request->getBody(), '{"a":"x"}');
        Assert::same($request->getHeaderLine('Content-Type'), 'application/xml');
    }

    public function fallbackContinuesPastANonJsonDefinitionToTheJsonOne(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => [
                'text/csv' => ['schema' => ['type' => 'string']],
                'application/json' => ['schema' => ['type' => 'object']],
            ]]),
            $this->misuseBodyCase('media-type', ['mediaType' => 'application/xml', 'encoding' => 'json', 'value' => ['a' => 'x']]),
        );

        Assert::same((string) $request->getBody(), '{"a":"x"}');
    }

    public function encodesAListValueUnderAnObjectSchemaAsAJsonArray(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['application/json' => ['schema' => ['type' => 'object']]]]),
            $this->bodyCase('body.test', ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => ['a', 'b']]),
        );

        Assert::same((string) $request->getBody(), '["a","b"]');
    }

    public function keepsAnEmptyArrayUnderANonObjectSchemaAsAJsonArray(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['application/json' => ['schema' => ['type' => 'string']]]]),
            $this->bodyCase('body.test', ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => []]),
        );

        Assert::same((string) $request->getBody(), '[]');
    }

    public function serializesFormUrlencodedBodiesUsingEncodingRules(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/form' => ['post' => [
                'operationId' => 'form.create',
                'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => [
                    'schema' => ['type' => 'object', 'required' => ['name', 'tags', 'filter'], 'properties' => [
                        'name' => ['type' => 'string'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'filter' => ['type' => 'object', 'properties' => ['state' => ['type' => 'string']]],
                    ]],
                    'encoding' => ['tags' => ['style' => 'form', 'explode' => false]],
                ]]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('form.create'), $this->bodyCase('form.create', [
            'mediaType' => 'application/x-www-form-urlencoded', 'encoding' => 'form',
            'value' => ['name' => 'Jane Doe', 'tags' => ['one', 'two'], 'filter' => ['state' => 'active']],
        ]));

        Assert::same((string) $request->getBody(), 'name=Jane%20Doe&tags=one,two&state=active');
        Assert::same($request->getHeaderLine('Content-Type'), 'application/x-www-form-urlencoded');
        Assert::true($request->getBody()->isReadable());
    }

    public function materializesMultipartTextArraysHeadersAndBinaryCorpusValues(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/upload' => ['post' => [
                'operationId' => 'upload.create',
                'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => [
                    'schema' => ['type' => 'object', 'required' => ['title', 'tags', 'file'], 'properties' => [
                        'title' => ['type' => 'string'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'file' => ['type' => 'string', 'format' => 'binary'],
                    ]],
                    'encoding' => ['title' => ['headers' => ['X-Part' => ['required' => true]]]],
                ]]],
                'responses' => ['201' => []],
            ]]],
        ]);
        $boundary = 'openapi-test-boundary';
        $case = $this->bodyCase('upload.create', [
            'mediaType' => 'multipart/form-data', 'encoding' => 'multipart', 'boundary' => $boundary,
            'parts' => [
                ['name' => 'title', 'value' => 'hello', 'encoding' => 'text', 'contentType' => 'text/plain', 'headers' => ['X-Part' => 'yes']],
                ['name' => 'tags', 'value' => 'one', 'encoding' => 'text', 'contentType' => 'text/plain', 'headers' => []],
                ['name' => 'tags', 'value' => 'two', 'encoding' => 'text', 'contentType' => 'text/plain', 'headers' => []],
                ['name' => 'file', 'value' => base64_encode("\x00\xFF"), 'encoding' => 'base64', 'contentType' => 'application/octet-stream', 'headers' => []],
            ],
        ]);
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('upload.create'), $case);

        Assert::same(
            (string) $request->getBody(),
            '--openapi-test-boundary' . "\r\n"
            . 'Content-Disposition: form-data; name="title"' . "\r\n"
            . 'Content-Type: text/plain' . "\r\n"
            . 'X-Part: yes' . "\r\n\r\n"
            . 'hello' . "\r\n"
            . '--openapi-test-boundary' . "\r\n"
            . 'Content-Disposition: form-data; name="tags"' . "\r\n"
            . 'Content-Type: text/plain' . "\r\n\r\n"
            . 'one' . "\r\n"
            . '--openapi-test-boundary' . "\r\n"
            . 'Content-Disposition: form-data; name="tags"' . "\r\n"
            . 'Content-Type: text/plain' . "\r\n\r\n"
            . 'two' . "\r\n"
            . '--openapi-test-boundary' . "\r\n"
            . 'Content-Disposition: form-data; name="file"; filename="file"' . "\r\n"
            . 'Content-Type: application/octet-stream' . "\r\n\r\n"
            . "\x00\xFF\r\n"
            . '--openapi-test-boundary--' . "\r\n",
        );
        Assert::same($request->getHeaderLine('Content-Type'), 'multipart/form-data; boundary=' . $boundary);
        Assert::true($request->getBody()->isReadable());
    }

    public function escapesMultipartPartNamesWithoutAllowingHeaderInjection(): void
    {
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', [
                'mediaType' => 'multipart/form-data',
                'encoding' => 'multipart',
                'boundary' => 'boundary',
                'parts' => [[
                    'name' => "field\\\"\r\nInjected",
                    'value' => 'value',
                    'encoding' => 'text',
                    'contentType' => 'text/plain',
                    'headers' => [],
                ]],
            ]),
        );

        Assert::same(
            (string) $request->getBody(),
            '--boundary' . "\r\n"
            . 'Content-Disposition: form-data; name="field\\\\\"Injected"' . "\r\n"
            . 'Content-Type: text/plain' . "\r\n\r\n"
            . 'value' . "\r\n"
            . '--boundary--' . "\r\n",
        );
    }

    #[DataProvider('unsafeMultipartPartHeaderProvider')]
    public function rejectsMultipartPartHeadersThatCannotTravel(string $contentType, array $headers, string $message): void
    {
        Expect::exception(InvalidCase::class)->withMessage($message);

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', [
                'mediaType' => 'multipart/form-data',
                'encoding' => 'multipart',
                'boundary' => 'boundary',
                'parts' => [[
                    'name' => 'field',
                    'value' => 'value',
                    'encoding' => 'text',
                    'contentType' => $contentType,
                    'headers' => $headers,
                ]],
            ]),
        );
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function unsafeMultipartPartHeaderProvider(): iterable
    {
        yield 'content type injection' => [
            "text/plain\r\nX-Injected: yes",
            [],
            'Header "Content-Type" carries a value no HTTP field can',
        ];
        yield 'header name injection' => [
            'text/plain',
            ["X-Trace\r\nX-Injected" => 'yes'],
            'Header name "X-Trace' . "\r\n" . 'X-Injected" is invalid',
        ];
        yield 'header value injection' => [
            'text/plain',
            ['X-Trace' => "yes\r\nX-Injected: yes"],
            'Header "X-Trace" carries a value no HTTP field can',
        ];
    }

    public function rejectsMultipartWithoutParts(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Multipart request body has an invalid shape');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', [
                'mediaType' => 'multipart/form-data',
                'encoding' => 'multipart',
                'boundary' => 'boundary',
            ]),
        );
    }

    public function rejectsMultipartWithoutBoundary(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Multipart request body has an invalid shape');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', [
                'mediaType' => 'multipart/form-data',
                'encoding' => 'multipart',
                'parts' => [],
            ]),
        );
    }

    #[DataProvider('invalidMultipartBoundaryProvider')]
    public function rejectsInvalidMultipartBoundary(string $boundary): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Multipart boundary is invalid');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', [
                'mediaType' => 'multipart/form-data',
                'encoding' => 'multipart',
                'boundary' => $boundary,
                'parts' => [],
            ]),
        );
    }

    public static function invalidMultipartBoundaryProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'over 70 characters' => [str_repeat('a', 71)];
        yield 'invalid prefix' => ["\nboundary"];
        yield 'invalid suffix' => ["boundary\n"];
    }

    public function rejectsInvalidMultipartBase64Value(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Multipart base64 value is invalid');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation([]),
            $this->bodyCase('body.test', [
                'mediaType' => 'multipart/form-data',
                'encoding' => 'multipart',
                'boundary' => 'boundary',
                'parts' => [[
                    'name' => 'file',
                    'value' => 'not-base64!',
                    'encoding' => 'base64',
                    'contentType' => 'application/octet-stream',
                    'headers' => [],
                ]],
            ]),
        );
    }

    public function rejectsARawBodyValueThatIsNotAString(): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Raw request body value must be a string');

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['text/plain' => ['schema' => ['type' => 'string']]]]),
            $this->bodyCase('body.test', ['mediaType' => 'text/plain', 'encoding' => 'raw', 'value' => 5]),
        );
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<array-key, mixed> $encoding
     */
    #[DataProvider('malformedFormBodyProvider')]
    public function refusesAMalformedFormBodyByName(array $schema, mixed $value, array $encoding, string $exception, string $message): void
    {
        Expect::exception($exception)->withMessage($message);

        $factory = new Psr17Factory();
        (new RequestMaterializer($factory, $factory))->materialize(
            $this->bodyOperation(['content' => ['application/x-www-form-urlencoded' => ['schema' => $schema, 'encoding' => $encoding]]]),
            $this->bodyCase('body.test', ['mediaType' => 'application/x-www-form-urlencoded', 'encoding' => 'form', 'value' => $value]),
        );
    }

    public static function malformedFormBodyProvider(): iterable
    {
        $object = ['type' => 'object', 'properties' => ['a' => ['type' => 'string'], 'tags' => ['type' => 'array', 'items' => ['type' => 'string']], 'o' => ['type' => 'object', 'properties' => ['k' => ['type' => 'string']]]]];

        yield 'value not an array' => [$object, 'text', [], InvalidCase::class, 'Form request body value must be an object'];
        yield 'schema not an object' => [['type' => 'string'], ['a' => 'x'], [], InvalidCase::class, 'Form request body value must be an object'];
        yield 'value a list' => [$object, ['x', 'y'], [], InvalidCase::class, 'Form request body value must be an object'];
        yield 'integer-like keys out of order' => [$object, [5 => 'x', 3 => 'y'], [], InvalidCase::class, 'Form object keys must be strings'];
        yield 'unsupported style' => [$object, ['a' => 'x'], ['a' => ['style' => 'pipeDelimited']], UnsupportedGeneration::class, 'Unsupported form encoding for property "a"'];
        yield 'non-boolean explode' => [$object, ['a' => 'x'], ['a' => ['explode' => 'yes']], UnsupportedGeneration::class, 'Unsupported form encoding for property "a"'];
        yield 'array property not a list' => [$object, ['tags' => ['k' => 'v']], [], InvalidCase::class, 'Form array value must be a list'];
        yield 'object property not an object' => [$object, ['o' => 'text'], [], InvalidCase::class, 'Form object value must be an object'];
        yield 'object property a list' => [$object, ['o' => ['x']], [], InvalidCase::class, 'Form object value must be an object'];
        yield 'properties not an object' => [['type' => 'object', 'properties' => 'x'], ['a' => 'x'], [], InvalidCase::class, 'Form object properties must be an object'];
        yield 'properties a list' => [['type' => 'object', 'properties' => ['x']], ['a' => 'x'], [], InvalidCase::class, 'Form object properties must be an object'];
        yield 'property schema not an object' => [['type' => 'object', 'properties' => ['a' => 'x']], ['a' => 'x'], [], InvalidCase::class, 'Form object property must be a schema object'];
        yield 'property schema a list' => [['type' => 'object', 'properties' => ['a' => ['x']]], ['a' => 'x'], [], InvalidCase::class, 'Form object property must be a schema object'];
    }

    /** @param array<array-key, mixed> $requestBody */
    /** An `enum` of lists needs no `items` beside it. */
    public function aFormArrayWithoutItemsIsWritten(): void
    {
        $contract = Contract::fromArray(['openapi' => '3.1.0', 'paths' => ['/f' => ['post' => [
            'operationId' => 'f.post',
            'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => [
                'type' => 'object',
                'required' => ['tags'],
                'properties' => ['tags' => ['type' => 'array', 'enum' => [['a', 'b']]]],
            ]]]],
            'responses' => ['204' => []],
        ]]]]);
        $operation = $contract->operation('f.post');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);

        for ($seed = 1; $seed <= 30; ++$seed) {
            $request = $this->materializer()->materialize($operation, $arbitrary->generate(new Random($seed))->value);

            Assert::string((string) $request->getBody())->contains('tags=');
            Assert::same($contract->validateRequest($request)->violations, []);
        }
    }

    private function bodyOperation(array $requestBody): Operation
    {
        return new Operation(
            key: 'body.test',
            operationId: 'body.test',
            method: 'POST',
            path: '/body',
            requestBody: $requestBody,
        );
    }

    /**
     * @param null|array<string, mixed> $body
     * @return array{operationKey: string, path: array<never, never>, query: array<never, never>, headers: array<never, never>, cookies: array<never, never>, body: null|array<string, mixed>, misuse: null}
     */
    private function bodyCase(string $operationKey, ?array $body): array
    {
        return [
            'operationKey' => $operationKey,
            'path' => [],
            'query' => [],
            'headers' => [],
            'cookies' => [],
            'body' => $body,
            'misuse' => null,
        ];
    }

    /**
     * @param non-empty-string $kind
     * @param array{mediaType: string, encoding: 'json', value: mixed} $body
     * @return array{operationKey: string, path: array<never, never>, query: array<never, never>, headers: array<never, never>, cookies: array<never, never>, body: array{mediaType: string, encoding: 'json', value: mixed}, misuse: array{kind: non-empty-string, location: non-empty-string, name: string}}
     */
    private function misuseBodyCase(string $kind, array $body): array
    {
        return [
            'operationKey' => 'body.test',
            'path' => [],
            'query' => [],
            'headers' => [],
            'cookies' => [],
            'body' => $body,
            'misuse' => ['kind' => $kind, 'location' => 'body', 'name' => 'body'],
        ];
    }


    public function prefixesTheDeclaredRelativeServerBase(): void
    {
        $contract = $this->serverContract(['/api/v1']);
        $request = $this->materializer()->materialize($contract->operation('pets.get'), $this->petCase());

        Assert::same((string) $request->getUri(), '/api/v1/pets/42');
        Assert::same($request->getUri()->getHost(), '');
        Assert::true($contract->validateRequest($request)->isValid());
    }

    public function buildsAnAbsoluteUriFromAnAbsoluteServerWithSubstitutedVariables(): void
    {
        $contract = $this->serverContract([
            ['url' => 'https://{env}.example.com:8443/v{version}', 'variables' => ['env' => ['default' => 'api', 'enum' => ['api', 'staging']], 'version' => ['default' => '2']]],
            'https://other.example.com/v2',
        ]);
        $request = $this->materializer()->materialize($contract->operation('pets.get'), $this->petCase());

        Assert::same((string) $request->getUri(), 'https://api.example.com:8443/v2/pets/42');
        Assert::same($contract->match($request)?->operation->key, 'pets.get');
        Assert::true($contract->validateRequest($request)->isValid());
    }

    public function honorsOperationLevelServerPrecedence(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'servers' => [['url' => 'https://root.example.com/root']],
            'paths' => [
                '/pets/{id}' => [
                    'servers' => [['url' => 'https://path.example.com/path']],
                    'get' => [
                        'operationId' => 'pets.get',
                        'servers' => [['url' => 'https://operation.example.com/operation']],
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['200' => []],
                    ],
                    'delete' => [
                        'operationId' => 'pets.delete',
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['204' => []],
                    ],
                ],
            ],
        ]);

        $get = $this->materializer()->materialize($contract->operation('pets.get'), $this->petCase());
        $delete = $this->materializer()->materialize($contract->operation('pets.delete'), ['operationKey' => 'pets.delete'] + $this->petCase());

        Assert::same((string) $get->getUri(), 'https://operation.example.com/operation/pets/42');
        Assert::same((string) $delete->getUri(), 'https://path.example.com/path/pets/42');
        Assert::true($contract->validateRequest($get)->isValid());
        Assert::true($contract->validateRequest($delete)->isValid());
    }

    public function aHandBuiltOperationWithoutServersIsMaterializedAgainstTheRoot(): void
    {
        $operation = new Operation(key: 'legacy.get', operationId: 'legacy.get', method: 'GET', path: '/pets');
        $request = $this->materializer()->materialize($operation, ['operationKey' => 'legacy.get', 'path' => [], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null]);

        Assert::same((string) $request->getUri(), '/pets');
    }

    #[DataProvider('baseUriProvider')]
    public function replacesTheDeclaredServerWithTheBaseUri(string $baseUri, string $expected): void
    {
        $contract = $this->serverContract(['https://api.example.com/v1']);
        $request = $this->materializer()->withBaseUri($baseUri)->materialize($contract->operation('pets.get'), $this->petCase());

        Assert::same((string) $request->getUri(), $expected);
    }

    public static function baseUriProvider(): iterable
    {
        yield 'root-relative base' => ['/local', '/local/pets/42'];
        yield 'root' => ['/', '/pets/42'];
        yield 'absolute host' => ['http://localhost:8080', 'http://localhost:8080/pets/42'];
        yield 'absolute host with base' => ['http://localhost:8080/v1', 'http://localhost:8080/v1/pets/42'];
    }

    #[DataProvider('malformedBaseUriProvider')]
    public function rejectsAMalformedBaseUri(string $baseUri): void
    {
        Expect::exception(\InvalidArgumentException::class);

        $this->materializer()->withBaseUri($baseUri);
    }

    public static function malformedBaseUriProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'trailing slash' => ['/local/'];
        yield 'protocol-relative' => ['//localhost'];
        yield 'query' => ['http://localhost/?debug'];
        yield 'fragment' => ['http://localhost/#top'];
        yield 'userinfo' => ['http://user@localhost'];
        yield 'unsupported scheme' => ['ftp://localhost'];
        yield 'bare authority' => ['localhost:8080'];
        yield 'whitespace' => ['http://localhost /v1'];
    }

    #[Property(runs: 60, generators: [ServerContracts::class, 'multiHostCase'])]
    public function generatedCasesMatchTheirOperationUnderMultiHostServers(array $case): void
    {
        $contract = ServerContracts::multiHost();
        /** @var array{operationKey: string, path: array<string, string|list<string>|array<string, string>>, query: array<string, string|list<string>|array<string, string>>, headers: array<string, string|list<string>|array<string, string>>, cookies: array<string, string|list<string>|array<string, string>>, body: null|array{mediaType: string, encoding: 'json', value: mixed}, misuse: null} $case */
        $request = $this->materializer()->materialize($contract->operation('pets.get'), $case);

        Assert::same($request->getUri()->getHost(), 'a.example.com');
        Assert::same($contract->match($request)?->operation->key, 'pets.get');
        Assert::true($contract->validateRequest($request)->isValid());
    }

    /** @param list<array<string, mixed>|string> $servers */
    private function serverContract(array $servers): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'servers' => array_map(static fn(array|string $server): array => is_string($server) ? ['url' => $server] : $server, $servers),
            'paths' => [
                '/pets/{id}' => [
                    'get' => [
                        'operationId' => 'pets.get',
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['200' => []],
                    ],
                ],
            ],
        ]);
    }

    /** @return array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: null, misuse: null} */
    private function petCase(): array
    {
        return ['operationKey' => 'pets.get', 'path' => ['id' => '42'], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null];
    }

    private function materializer(): RequestMaterializer
    {
        $factory = new Psr17Factory();

        return new RequestMaterializer($factory, $factory);
    }
}
