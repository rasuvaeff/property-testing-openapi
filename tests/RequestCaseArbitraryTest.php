<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\CallableTransport;
use Rasuvaeff\PropertyTesting\OpenApi\CheckFailed;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageIncomplete;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageReport;
use Rasuvaeff\PropertyTesting\OpenApi\Credentials;
use Rasuvaeff\PropertyTesting\OpenApi\CredentialsUnavailable;
use Rasuvaeff\PropertyTesting\OpenApi\DocumentExamples;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\CompositionArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ContainerArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\Definitions;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ScalarArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\SchemaFacts;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\Unproducible;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ConstructibleCategories;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CorpusFromEnv;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\DirectionalSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\JsonBodyEncoder;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\LazyPhpRedisCorpusClient;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartParser;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\BodyTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\FormatRefusal;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\JsonBodyWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ParameterTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\PatternWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ResponseTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\SchemaProbe;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\TextWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\UndeclaredMediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\WitnessCheck;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PartHeaders;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Presence;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RedisDsn;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ResponseSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\OpenApiOperations;
use Rasuvaeff\PropertyTesting\OpenApi\OperationCoverage;
use Rasuvaeff\PropertyTesting\OpenApi\OperationProperty;
use Rasuvaeff\PropertyTesting\OpenApi\OperationPropertyFailed;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;
use Rasuvaeff\PropertyTesting\OpenApi\RedactionPolicy;
use Rasuvaeff\PropertyTesting\OpenApi\RejectionPolicy;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\RequestReproducer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\SecurityRequirement;
use Rasuvaeff\PropertyTesting\OpenApi\SecuritySelector;
use Rasuvaeff\PropertyTesting\OpenApi\SuiteConfigurationError;
use Rasuvaeff\PropertyTesting\OpenApi\Tests\Support\BodyContracts;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Property;
use Rasuvaeff\PropertyTesting\Random;
use Rasuvaeff\PropertyTesting\Shrinkable;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(UndeclaredMediaType::class)]
#[Covers(CaseMaps::class)]
#[Covers(FormBodies::class)]
#[Covers(MultipartBodies::class)]
#[Covers(PartHeaders::class)]
#[Covers(Presence::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(ParameterTargets::class)]
#[Covers(TextWitness::class)]
#[Covers(PatternWitness::class)]
#[Covers(BodyTargets::class)]
#[Covers(JsonBodyWitness::class)]
#[Covers(SchemaProbe::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(MultipartWriter::class)]
#[Covers(CallableTransport::class)]
#[Covers(CaseShape::class)]
#[Covers(CheckFailed::class)]
#[Covers(CompositionArbitraries::class)]
#[Covers(ConstructibleCategories::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(ContractSuite::class)]
#[Covers(CorpusFromEnv::class)]
#[Covers(CoverageIncomplete::class)]
#[Covers(CoverageReport::class)]
#[Covers(Credentials::class)]
#[Covers(CredentialsUnavailable::class)]
#[Covers(Definitions::class)]
#[Covers(DirectionalSchemas::class)]
#[Covers(DocumentExamples::class)]
#[Covers(FormatRefusal::class)]
#[Covers(InvalidCase::class)]
#[Covers(JsonBodyEncoder::class)]
#[Covers(LazyPhpRedisCorpusClient::class)]
#[Covers(MediaType::class)]
#[Covers(MultipartParser::class)]
#[Covers(NegativeResponseCaseArbitrary::class)]
#[Covers(OpenApiOperations::class)]
#[Covers(OperationCoverage::class)]
#[Covers(OperationProperty::class)]
#[Covers(OperationPropertyFailed::class)]
#[Covers(ParameterSchemas::class)]
#[Covers(ParameterSerializer::class)]
#[Covers(Psr15Transport::class)]
#[Covers(RedactionPolicy::class)]
#[Covers(RedisDsn::class)]
#[Covers(RejectionPolicy::class)]
#[Covers(RequestReproducer::class)]
#[Covers(RequestSchemas::class)]
#[Covers(ResponseCaseArbitrary::class)]
#[Covers(ResponseMaterializer::class)]
#[Covers(ResponseSchemas::class)]
#[Covers(ResponseTargets::class)]
#[Covers(ScalarArbitraries::class)]
#[Covers(SchemaArbitraryCompiler::class)]
#[Covers(SchemaFacts::class)]
#[Covers(SchemaShape::class)]
#[Covers(SecurityRequirement::class)]
#[Covers(SecuritySelector::class)]
#[Covers(SuiteConfigurationError::class)]
#[Covers(Unproducible::class)]
#[Covers(UnsupportedGeneration::class)]
#[Covers(WireValue::class)]
#[Covers(WitnessCheck::class)]
final class RequestCaseArbitraryTest
{
    public function multipartEncodingRejectsHeaderInjection(): void
    {
        // A defect of the document, refused while it is compiled (#156).
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation for operation "upload.create", request body "multipart/form-data": multipart property "title": Header "X-Trace" carries a value no HTTP field can');

        $operation = new Operation(
            key: 'upload.create',
            operationId: 'upload.create',
            method: 'POST',
            path: '/upload',
            requestBody: [
                'required' => true,
                'content' => [
                    'multipart/form-data' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['title'],
                            'properties' => ['title' => ['const' => 'ok']],
                        ],
                        'encoding' => [
                            'title' => [
                                'headers' => [
                                    'X-Trace' => ['required' => true, 'default' => "ok\r\nX-Injected: yes"],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        );

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    public function multipartEncodingRejectsContentTypeInjection(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation for operation "upload.create", request body "multipart/form-data": multipart property "title": Header "Content-Type" carries a value no HTTP field can');

        $operation = new Operation(
            key: 'upload.create',
            operationId: 'upload.create',
            method: 'POST',
            path: '/upload',
            requestBody: [
                'required' => true,
                'content' => [
                    'multipart/form-data' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['title'],
                            'properties' => ['title' => ['const' => 'ok']],
                        ],
                        'encoding' => ['title' => ['contentType' => "text/plain\r\nX-Injected: yes"]],
                    ],
                ],
            ],
        );

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    #[Property(runs: 100)]
    public function generatedCaseMaterializesToAValidRequest(array $case): void
    {
        $contract = self::contract();
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('pets.update'), $case);

        Classify::cover(condition: array_key_exists('tags', $case['query']), label: 'optional query present', minPercent: 20.0);
        Classify::cover(condition: !array_key_exists('tags', $case['query']), label: 'optional query absent', minPercent: 20.0);
        Classify::cover(condition: $case['body'] !== null, label: 'optional body present', minPercent: 20.0);
        Classify::cover(condition: $case['body'] === null, label: 'optional body absent', minPercent: 20.0);
        Assert::true($contract->validateRequest($request)->isValid());
    }

    /** @return array<string, ArbitraryInterface> */
    public static function generatedCaseMaterializesToAValidRequestGenerators(): array
    {
        $contract = self::contract();

        return ['case' => (new RequestCaseArbitrary())->forOperation($contract->operation('pets.update'))];
    }

    private static function contract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => [
                '/pets/{id}' => [
                    'post' => [
                        'operationId' => 'pets.update',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
                            ['name' => 'tags', 'in' => 'query', 'style' => 'form', 'explode' => true, 'schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]]],
                            ['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'schema' => ['type' => 'object', 'properties' => ['state' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5]]]],
                            ['name' => 'X-Tenant', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5]],
                            ['name' => 'session', 'in' => 'cookie', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5]],
                        ],
                        'requestBody' => [
                            'required' => false,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['name', 'active'],
                                        'properties' => [
                                            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 12],
                                            'active' => ['type' => 'boolean'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['204' => []],
                    ],
                ],
            ],
        ]);
    }

    public function missingRequiredComponentIsInvalidBeforeTransport(): void
    {
        $contract = self::contract();
        $operation = $contract->operation('pets.update');
        $arbitrary = (new NegativeRequestCaseArbitrary())->forOperation($operation);
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        $seen = [];

        foreach (range(1, 40) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;

            Assert::same($case['misuse']['kind'], 'missing-required');
            Assert::false($contract->validateRequest($materializer->materialize($operation, $case))->isValid());
            $seen[$case['misuse']['location'] . ':' . $case['misuse']['name']] = true;
        }
        $dropped = array_keys($seen);
        sort($dropped);

        // Every required component whose absence the validator can see is
        // dropped across draws, not only the one declared first (#99); the
        // path parameter is not among them, because omitting it leaves the
        // template literal in the target, which a string schema accepts (#118).
        Assert::same($dropped, ['cookie:session', 'header:X-Tenant']);
    }

    public function missingRequiredSkipsAnOperationWhoseOnlyRequiredComponentIsAPathParameter(): void
    {
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Operation "users.get" has no required request component whose absence is observable to invalidate (a path parameter cannot be omitted)');

        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/users/{username}' => ['get' => [
                'operationId' => 'users.get',
                'parameters' => [['name' => 'username', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                'responses' => ['200' => []],
            ]]],
        ]);

        (new NegativeRequestCaseArbitrary())->forOperation($contract->operation('users.get'));
    }

    public function typeMismatchIsInvalidBeforeTransport(): void
    {
        $contract = self::contract();
        $operation = $contract->operation('pets.update');
        $case = (new NegativeRequestCaseArbitrary())->typeMismatchForOperation($operation)->generate(new Random(23))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'type', 'location' => 'path', 'name' => 'id']);
        Assert::string($request->getUri()->getPath())->contains('not-an-integer');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function rejectsOperationsWithoutARequiredComponent(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'optional',
            operationId: 'optional',
            method: 'GET',
            path: '/optional',
        );

        (new NegativeRequestCaseArbitrary())->forOperation($operation);
    }

    public function rejectsOperationsWithoutAConstructibleTypeMismatch(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'string-only',
            operationId: 'string-only',
            method: 'GET',
            path: '/string-only',
            parameters: [[
                'name' => 'name',
                'in' => 'query',
                'required' => true,
                'style' => 'form',
                'explode' => true,
                'allowReserved' => false,
                'schema' => ['type' => 'string'],
            ]],
        );

        (new NegativeRequestCaseArbitrary())->typeMismatchForOperation($operation);
    }

    /**
     * The "body present" branch of an optional body is the only path that
     * reads a generated body back; it accepted JSON and form encodings only,
     * so an optional multipart body threw out of the generator.
     */
    #[Property(runs: 120, generators: [BodyContracts::class, 'optionalMultipartCase'])]
    public function optionalMultipartBodiesGenerateInBothForms(array $case): void
    {
        /** @var array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: null|array{mediaType: string, encoding: 'multipart', boundary: string, parts: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>}, misuse: null} $case */
        $contract = BodyContracts::optionalMultipart();
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($contract->operation('upload.maybe'), $case);

        Classify::cover($case['body'] === null, 'body absent', 15.0);
        Classify::cover($case['body'] !== null, 'body present', 15.0);
        Assert::true($contract->validateRequest($request)->isValid());
    }

    /**
     * Every contradictable type gets its own witness, and the witness has to
     * reach the wire — a missing arm silently falls through to the next
     * parameter, or to "no constructible mismatch".
     */
    #[DataProvider('typeWitnessProvider')]
    public function buildsATypeWitnessForEveryContradictableType(string $type, string $witness): void
    {
        $operation = new Operation(
            key: 'typed',
            operationId: 'typed',
            method: 'GET',
            path: '/typed',
            parameters: [$this->queryParameter('v', ['type' => $type])],
        );
        $case = (new NegativeRequestCaseArbitrary())->typeMismatchForOperation($operation)->generate(new Random(3))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'type', 'location' => 'query', 'name' => 'v']);
        Assert::string($request->getUri()->getQuery())->contains($witness);
    }

    /** @return iterable<string, array{string, string}> */
    public static function typeWitnessProvider(): iterable
    {
        yield 'integer' => ['integer', 'not-an-integer'];
        yield 'number' => ['number', 'not-a-number'];
        yield 'boolean' => ['boolean', 'not-a-boolean'];
        yield 'null' => ['null', 'not-null'];
    }

    /**
     * A union admits every type it lists, so `not-null` is a valid value for
     * `["string", "null"]`; `string` and `array` have no witness at all. Either
     * way the search must move on to a parameter that can be contradicted
     * rather than give up at the first candidate.
     *
     * @param array<string, mixed> $schema
     */
    #[DataProvider('uncontradictableTypeProvider')]
    public function skipsParametersWhoseDeclaredTypeCannotBeContradicted(array $schema): void
    {
        $operation = new Operation(
            key: 'mixed',
            operationId: 'mixed',
            method: 'GET',
            path: '/mixed',
            parameters: [
                $this->queryParameter('skipped', $schema),
                $this->queryParameter('count', ['type' => 'integer']),
            ],
        );

        $case = (new NegativeRequestCaseArbitrary())->typeMismatchForOperation($operation)->generate(new Random(11))->value;

        Assert::same($case['misuse'], ['kind' => 'type', 'location' => 'query', 'name' => 'count']);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function uncontradictableTypeProvider(): iterable
    {
        yield 'union with null' => [['type' => ['string', 'null']]];
        yield 'union of scalars' => [['type' => ['string', 'integer']]];
        yield 'string' => [['type' => 'string']];
        yield 'array' => [['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 2]]];
    }

    public function rejectsOperationsWhoseOnlyTypedParameterIsAUnion(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'union-only',
            operationId: 'union-only',
            method: 'GET',
            path: '/union-only',
            parameters: [$this->queryParameter('maybe', ['type' => ['string', 'null']])],
        );

        (new NegativeRequestCaseArbitrary())->typeMismatchForOperation($operation);
    }

    /**
     * @param array<string, mixed> $schema
     * @return array{name: string, in: 'query', required: true, style: string, explode: bool, allowReserved: bool, schema: array<string, mixed>}
     */
    private function queryParameter(string $name, array $schema): array
    {
        return [
            'name' => $name,
            'in' => 'query',
            'required' => true,
            'style' => 'form',
            'explode' => true,
            'allowReserved' => false,
            'schema' => $schema,
        ];
    }

    public function enumMismatchIsInvalidBeforeTransport(): void
    {
        $contract = $this->enumContract();
        $operation = $contract->operation('state.get');
        $case = (new NegativeRequestCaseArbitrary())->enumMismatchForOperation($operation)->generate(new Random(29))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'enum', 'location' => 'query', 'name' => 'state']);
        Assert::string($request->getUri()->getQuery())->contains('__openapi_invalid_enum__');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function constMismatchIsInvalidBeforeTransport(): void
    {
        $contract = $this->constContract();
        $operation = $contract->operation('version.get');
        $case = (new NegativeRequestCaseArbitrary())->constMismatchForOperation($operation)->generate(new Random(31))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'const', 'location' => 'header', 'name' => 'version']);
        Assert::same($request->getHeaderLine('version'), '__openapi_invalid_const__');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    /**
     * A const whose value happens to be the witness literal would make the
     * "invalid" case valid; `enumMismatch` already walks away from that
     * collision, and the const side now agrees.
     */
    public function theConstWitnessNeverCollidesWithTheConstItself(): void
    {
        $operation = new Operation(
            key: 'collide',
            operationId: 'collide',
            method: 'GET',
            path: '/collide',
            parameters: [$this->queryParameter('v', ['type' => 'string', 'const' => '__openapi_invalid_const__'])],
        );
        $case = (new NegativeRequestCaseArbitrary())->constMismatchForOperation($operation)->generate(new Random(3))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::string($request->getUri()->getQuery())->contains('__openapi_invalid_const___');
    }

    public function boundaryMismatchIsInvalidBeforeTransport(): void
    {
        $contract = self::contract();
        $operation = $contract->operation('pets.update');
        $case = (new NegativeRequestCaseArbitrary())->boundaryMismatchForOperation($operation)->generate(new Random(37))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'path', 'name' => 'id']);
        Assert::same($case['path']['id'], '0');
        Assert::string($request->getUri()->getPath())->contains('/pets/0');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function boundaryMismatchHonoursBooleanExclusiveMinimum(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.0.3',
            'info' => ['title' => 'limits', 'version' => '1.0.0'],
            'paths' => ['/items' => ['get' => [
                'operationId' => 'items.list',
                'parameters' => [[
                    'name' => 'limit', 'in' => 'query', 'required' => true,
                    'schema' => ['type' => 'integer', 'minimum' => 5, 'exclusiveMinimum' => true],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $operation = $contract->operation('items.list');
        $case = (new NegativeRequestCaseArbitrary())->boundaryMismatchForOperation($operation)->generate(new Random(41))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'query', 'name' => 'limit']);
        Assert::same($case['query']['limit'], '5');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function boundaryMismatchExceedsMaximum(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/items' => ['get' => [
                'operationId' => 'items.list',
                'parameters' => [[
                    'name' => 'limit', 'in' => 'query', 'required' => true,
                    'schema' => ['type' => 'integer', 'maximum' => 10],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $operation = $contract->operation('items.list');
        $case = (new NegativeRequestCaseArbitrary())->boundaryMismatchForOperation($operation)->generate(new Random(43))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'query', 'name' => 'limit']);
        Assert::same($case['query']['limit'], '11');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function lengthMismatchIsInvalidBeforeTransport(): void
    {
        $contract = self::contract();
        $operation = $contract->operation('pets.update');
        $arbitrary = (new NegativeRequestCaseArbitrary())->lengthMismatchForOperation($operation);
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        $seen = [];

        foreach (range(1, 40) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $request = $materializer->materialize($operation, $case);
            $location = $case['misuse']['location'];
            $name = $case['misuse']['name'];
            $bucket = ['header' => 'headers', 'cookie' => 'cookies', 'query' => 'query', 'path' => 'path'][$location];

            Assert::same($case['misuse']['kind'], 'length');
            Assert::same($case[$bucket][$name], 'aaaaaa');
            Assert::false($contract->validateRequest($request)->isValid());
            $seen[$location . ':' . $name] = true;
        }

        $names = array_keys($seen);
        sort($names);

        // Both length-constrained parameters are exercised, not only the one
        // declared first (#99).
        Assert::same($names, ['cookie:session', 'header:X-Tenant']);
    }

    public function lengthMismatchPrefersAStringBelowMinimumLength(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/codes' => ['get' => [
                'operationId' => 'codes.get',
                'parameters' => [[
                    'name' => 'code', 'in' => 'query', 'required' => true,
                    'schema' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 8],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $operation = $contract->operation('codes.get');
        $case = (new NegativeRequestCaseArbitrary())->lengthMismatchForOperation($operation)->generate(new Random(53))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'length', 'location' => 'query', 'name' => 'code']);
        Assert::same($case['query']['code'], 'aa');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    /**
     * Purity is verified, not guessed. A witness of `'aa'` under
     * `minLength: 3, pattern: '^a+$'` matches the pattern, so it breaks the
     * length alone and the category is constructible — the old keyword list
     * refused it merely because a pattern was declared (#102).
     */
    public function lengthMismatchIsBuiltWhenTheWitnessOnlyBreaksTheLength(): void
    {
        $case = (new NegativeRequestCaseArbitrary())
            ->lengthMismatchForOperation($this->queryParamOperation(['type' => 'string', 'minLength' => 3, 'pattern' => '^a+$']))
            ->generate(new Random(5))->value;

        Assert::same($case['query']['q'], 'aa');
        Assert::same($case['misuse']['kind'], 'length');
    }

    /**
     * And it is still refused when the witness would break something else:
     * a string one over `maxLength: 3` cannot match `^a{1,3}$`, so no
     * candidate contradicts the length alone.
     */
    public function rejectsLengthMismatchWhenPurityCannotBePromised(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new NegativeRequestCaseArbitrary())->lengthMismatchForOperation($this->queryParamOperation(['type' => 'string', 'maxLength' => 3, 'pattern' => '^a{1,3}$']));
    }

    public function formatMismatchIsInvalidBeforeTransport(): void
    {
        $contract = $this->formatContract();
        $operation = $contract->operation('items.get');
        $case = (new NegativeRequestCaseArbitrary())->formatMismatchForOperation($operation)->generate(new Random(59))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'format', 'location' => 'query', 'name' => 'id']);
        Assert::same($case['query']['id'], 'not-a-uuid');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function rejectsFormatMismatchForAFormatTheBackendDoesNotAssert(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'url-only',
            operationId: 'url-only',
            method: 'GET',
            path: '/url-only',
            parameters: [[
                'name' => 'link',
                'in' => 'query',
                'required' => true,
                'style' => 'form',
                'explode' => true,
                'allowReserved' => false,
                'schema' => ['type' => 'string', 'format' => 'url'],
            ]],
        );

        (new NegativeRequestCaseArbitrary())->formatMismatchForOperation($operation);
    }

    public function patternMismatchIsInvalidBeforeTransport(): void
    {
        $contract = $this->patternContract();
        $operation = $contract->operation('codes.get');
        $case = (new NegativeRequestCaseArbitrary())->patternMismatchForOperation($operation)->generate(new Random(67))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'pattern', 'location' => 'query', 'name' => 'code']);
        Assert::same($case['query']['code'], '');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function patternMismatchSkipsParametersWithoutAProvableWitness(): void
    {
        $operation = new Operation(
            key: 'q.get',
            operationId: 'q.get',
            method: 'GET',
            path: '/q',
            parameters: [
                [
                    'name' => 'plain',
                    'in' => 'query',
                    'required' => true,
                    'style' => 'form',
                    'explode' => true,
                    'allowReserved' => false,
                    'schema' => ['type' => 'string'],
                ],
                [
                    'name' => 'code',
                    'in' => 'query',
                    'required' => true,
                    'style' => 'form',
                    'explode' => true,
                    'allowReserved' => false,
                    'schema' => ['type' => 'string', 'pattern' => '^[a-z]{3}$'],
                ],
            ],
        );
        $case = (new NegativeRequestCaseArbitrary())->patternMismatchForOperation($operation)->generate(new Random(67))->value;

        Assert::same($case['misuse'], ['kind' => 'pattern', 'location' => 'query', 'name' => 'code']);
    }

    public function patternMismatchUsesASingleCharacterPathWitness(): void
    {
        $operation = new Operation(
            key: 'codes.show',
            operationId: 'codes.show',
            method: 'GET',
            path: '/codes/{code}',
            parameters: [[
                'name' => 'code',
                'in' => 'path',
                'required' => true,
                'style' => 'simple',
                'explode' => false,
                'allowReserved' => false,
                'schema' => ['type' => 'string', 'pattern' => '^[a-z]+$'],
            ]],
        );
        $case = (new NegativeRequestCaseArbitrary())->patternMismatchForOperation($operation)->generate(new Random(67))->value;

        Assert::same($case['misuse'], ['kind' => 'pattern', 'location' => 'path', 'name' => 'code']);
        Assert::same($case['path']['code'], 'A');
    }

    public function patternWitnessStaysInsideTheLengthWindow(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        $case = $negative->patternMismatchForOperation(
            $this->queryParamOperation(['type' => 'string', 'pattern' => '^a+$', 'minLength' => 2, 'maxLength' => 3]),
        )->generate(new Random(67))->value;
        $witness = (string) $case['query']['q'];

        Assert::same($case['misuse'], ['kind' => 'pattern', 'location' => 'query', 'name' => 'q']);
        Assert::same(preg_match("\x07^a+\$\x07uD", $witness), 0);
        Assert::true(mb_strlen($witness) >= 2 && mb_strlen($witness) <= 3);
    }

    public function patternMismatchExcludesAnEmptyPathWitness(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        $operation = new Operation(
            key: 'codes.show',
            operationId: 'codes.show',
            method: 'GET',
            path: '/codes/{code}',
            parameters: [[
                'name' => 'code',
                'in' => 'path',
                'required' => true,
                'style' => 'simple',
                'explode' => false,
                'allowReserved' => false,
                'schema' => ['type' => 'string', 'pattern' => '^.+$'],
            ]],
        );

        Expect::exception(UnsupportedGeneration::class);
        $negative->patternMismatchForOperation($operation);
    }

    public function patternMismatchGuardsPurityAndSearchBudget(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            ['type' => 'string', 'pattern' => '^[a-z]+$', 'enum' => ['abc']],
            ['type' => 'string', 'pattern' => '^[a-z]+$', 'const' => 'abc'],
            ['type' => 'string', 'pattern' => '^[a-z]+$', 'format' => 'uuid'],
            ['type' => 'integer', 'pattern' => '^[0-9]+$'],
            ['type' => 'string'],
            ['type' => 'string', 'pattern' => ''],
            ['type' => 'string', 'pattern' => '('],
            ['type' => 'string', 'pattern' => 'a\Z'],
            ['type' => 'string', 'pattern' => 'a*'],
            ['type' => 'string', 'pattern' => '^a{5}$', 'minLength' => 5, 'maxLength' => 4],
            ['type' => 'string', 'pattern' => '^[a-z]{3}$', 'minLength' => -1],
        ] as $schema) {
            try {
                $negative->patternMismatchForOperation($this->queryParamOperation($schema));
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function additionalPropertyIsInvalidBeforeTransport(): void
    {
        $contract = $this->sealedBodyContract(additionalProperties: false);
        $operation = $contract->operation('pets.create');
        $case = (new NegativeRequestCaseArbitrary())->additionalPropertyForOperation($operation)->generate(new Random(61))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'additional-properties', 'location' => 'body', 'name' => '__openapi_extra_property__']);
        Assert::true(is_array($case['body']['value']) && array_key_exists('__openapi_extra_property__', $case['body']['value']));
        Assert::string((string) $request->getBody())->contains('__openapi_extra_property__');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function rejectsAdditionalPropertyWhenTheBodyAcceptsExtras(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = $this->sealedBodyContract(additionalProperties: null)->operation('pets.create');

        (new NegativeRequestCaseArbitrary())->additionalPropertyForOperation($operation);
    }

    private function sealedBodyContract(?bool $additionalProperties): Contract
    {
        $schema = [
            'type' => 'object',
            'required' => ['name'],
            'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8]],
        ];
        if ($additionalProperties !== null) {
            $schema['additionalProperties'] = $additionalProperties;
        }

        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets' => ['post' => [
                'operationId' => 'pets.create',
                'requestBody' => [
                    'required' => true,
                    'content' => ['application/json' => ['schema' => $schema]],
                ],
                'responses' => ['201' => []],
            ]]],
        ]);
    }

    public function mediaTypeMismatchIsInvalidBeforeTransport(): void
    {
        $contract = $this->sealedBodyContract(additionalProperties: null);
        $operation = $contract->operation('pets.create');
        $case = (new NegativeRequestCaseArbitrary())->mediaTypeMismatchForOperation($operation)->generate(new Random(67))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'media-type', 'location' => 'body', 'name' => 'body']);
        Assert::same($request->getHeaderLine('Content-Type'), 'application/x-openapi-misuse');
        Assert::json((string) $request->getBody())->isObject()->hasKeys('name');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function rejectsMediaTypeMismatchWhenAWildcardIsDeclared(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'wildcard',
            operationId: 'wildcard',
            method: 'POST',
            path: '/wildcard',
            requestBody: [
                'required' => true,
                'content' => [
                    'application/json' => ['schema' => ['type' => 'object']],
                    'application/*' => ['schema' => ['type' => 'object']],
                ],
            ],
        );

        (new NegativeRequestCaseArbitrary())->mediaTypeMismatchForOperation($operation);
    }

    /**
     * `encoding.contentType` is the one body keyword whose neglect is
     * fail-open: a validator that reads it and ignores it accepts every valid
     * case unchanged, so no amount of valid traffic tells the two apart. Only
     * a part built to carry the wrong media type can (#80).
     */
    public function partContentTypeMismatchIsInvalidBeforeTransport(): void
    {
        $contract = $this->encodedPartContract();
        $operation = $contract->operation('uploads.create');
        $case = (new NegativeRequestCaseArbitrary())->partContentTypeMismatchForOperation($operation)->generate(new Random(11))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'part-content-type', 'location' => 'body', 'name' => 'note']);
        // Only the named part's media type moved; everything else the case
        // recorded is what a valid one would carry.
        Assert::string((string) $request->getBody())->contains('Content-Type: application/x-openapi-misuse');
        Assert::string((string) $request->getBody())->contains('name="note"');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    /**
     * A wildcard would match the substitute media type, so the search moves on
     * to the next declared part rather than giving up at the first candidate.
     */
    public function skipsAPartWhoseDeclaredContentTypeIsAWildcard(): void
    {
        $operation = $this->partContract(['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => [
                'type' => 'object',
                'required' => ['note', 'tag'],
                'additionalProperties' => false,
                'properties' => [
                    'note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                    'tag' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                ],
            ],
            'encoding' => ['note' => ['contentType' => 'text/*'], 'tag' => ['contentType' => 'text/plain']],
        ]]])->operation('uploads.create');

        $case = (new NegativeRequestCaseArbitrary())->partContentTypeMismatchForOperation($operation)->generate(new Random(11))->value;

        Assert::same($case['misuse'], ['kind' => 'part-content-type', 'location' => 'body', 'name' => 'tag']);
    }

    /**
     * A part the misuse cannot be built from does not end the search either:
     * an optional part is skipped for the required one declared after it.
     */
    public function skipsAnOptionalPartDeclaredBeforeARequiredOne(): void
    {
        $operation = $this->partContract(['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => [
                'type' => 'object',
                'required' => ['note'],
                'additionalProperties' => false,
                'properties' => [
                    'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                    'note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                ],
            ],
            'encoding' => ['label' => ['contentType' => 'text/plain'], 'note' => ['contentType' => 'text/plain']],
        ]]])->operation('uploads.create');

        $case = (new NegativeRequestCaseArbitrary())->partContentTypeMismatchForOperation($operation)->generate(new Random(11))->value;

        Assert::same($case['misuse'], ['kind' => 'part-content-type', 'location' => 'body', 'name' => 'note']);
    }

    /**
     * An operation whose every declared part is a wildcard has nothing left to
     * contradict, and says which declaration ended the search.
     */
    public function rejectsAPartContentTypeMismatchWhenEveryDeclarationIsAWildcard(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Operation "uploads.create" declares wildcard part content type "text/*"; a contradicting one cannot be promised');

        // Two wildcards, so the message is pinned to the first declaration
        // rather than to whichever one the search saw last.
        (new NegativeRequestCaseArbitrary())->partContentTypeMismatchForOperation(
            $this->partContract(['required' => true, 'content' => ['multipart/form-data' => [
                'schema' => [
                    'type' => 'object',
                    'required' => ['note', 'tag'],
                    'additionalProperties' => false,
                    'properties' => [
                        'note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                        'tag' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                    ],
                ],
                'encoding' => ['note' => ['contentType' => 'text/*'], 'tag' => ['contentType' => 'image/*']],
            ]]])->operation('uploads.create'),
        );
    }

    /**
     * The substitute media type has to be one the declaration does not allow —
     * case-folded and trimmed, because a media type list is neither. A
     * document that declares the substitute verbatim gets a different one
     * rather than a case that is not a misuse at all.
     */
    public function avoidsASubstituteTheDeclarationAllows(): void
    {
        $contract = $this->encodedPartContract('TEXT/PLAIN, Application/X-OpenAPI-Misuse');
        $operation = $contract->operation('uploads.create');
        $case = (new NegativeRequestCaseArbitrary())->partContentTypeMismatchForOperation($operation)->generate(new Random(11))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::string((string) $request->getBody())->contains('Content-Type: application/x-openapi-misuse-x');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    /**
     * A part header declaration this generator cannot read — a value that is
     * not an object, a name that is not a string — is skipped rather than
     * generated from.
     *
     * The shape used to live in the shared multipart fixture. It cannot: since
     * openapi-contract 0.8 such a document does not compile at all, and the
     * only way the shape still reaches a generator is an `Operation` built by
     * hand, which `forOperation()` accepts by signature.
     */
    public function skipsPartHeaderDeclarationsItCannotRead(): void
    {
        $operation = new Operation(
            key: 'upload.create',
            operationId: 'upload.create',
            method: 'POST',
            path: '/upload',
            requestBody: ['required' => true, 'content' => ['multipart/form-data' => [
                'schema' => [
                    'type' => 'object',
                    'required' => ['title'],
                    'additionalProperties' => false,
                    'properties' => ['title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 12]],
                ],
                'encoding' => ['title' => ['contentType' => 'text/plain', 'headers' => [
                    'X-Malformed' => 'ignored',
                    7 => ['required' => true, 'example' => 'seven'],
                    'X-Kept' => ['required' => true, 'example' => 'yes'],
                ]]],
            ]]],
            responses: ['201' => []],
        );

        $case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(11))->value;
        $parts = $case['body']['parts'] ?? [];

        Assert::same(count($parts), 1);
        Assert::same($parts[0]['headers'], ['X-Kept' => 'yes']);
    }

    /**
     * Every document the category cannot be built from, each named for its
     * reason. The misuse rewrites a part a valid case already carries, under a
     * media type the document forbids; a document that leaves either half
     * unknown fails closed rather than promising a contradiction it does not
     * carry.
     *
     * @param array<string, mixed> $requestBody
     */
    #[DataProvider('unconstructiblePartContentTypeProvider')]
    public function rejectsAPartContentTypeMismatchItCannotConstruct(array $requestBody): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Operation "uploads.create" has no required multipart body declaring a part content type');

        (new NegativeRequestCaseArbitrary())->partContentTypeMismatchForOperation(
            $this->partOperation($requestBody),
        );
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function unconstructiblePartContentTypeProvider(): iterable
    {
        $schema = self::notePartSchema();
        $encoding = ['note' => ['contentType' => 'text/plain']];

        yield 'an optional body' => [['required' => false, 'content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => $encoding]]]];
        yield 'a body that does not declare it is required' => [['content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => $encoding]]]];
        // Which media type a valid case carries is a generation choice, so a
        // body that can travel as more than one has no part list to rewrite.
        yield 'a body that declares no content' => [['required' => true]];
        yield 'a body that can travel as more than one media type' => [['required' => true, 'content' => [
            'application/json' => ['schema' => $schema],
            'multipart/form-data' => ['schema' => $schema, 'encoding' => $encoding],
        ]]];
        yield 'a multipart body that is not the only media type declared' => [['required' => true, 'content' => [
            'multipart/form-data' => ['schema' => $schema, 'encoding' => $encoding],
            'application/json' => ['schema' => $schema],
        ]]];
        yield 'an encoding outside a multipart media type' => [['required' => true, 'content' => ['application/json' => ['schema' => $schema, 'encoding' => $encoding]]]];
        yield 'a media type that is not a string' => [['required' => true, 'content' => [0 => ['schema' => $schema, 'encoding' => $encoding]]]];
        yield 'a media type definition that is not an object' => [['required' => true, 'content' => ['multipart/form-data' => 'text/plain']]];
        yield 'an encoding that is not an object' => [['required' => true, 'content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => 'text/plain']]]];
        yield 'a schema that is not an object' => [['required' => true, 'content' => ['multipart/form-data' => ['schema' => 'note', 'encoding' => $encoding]]]];
        yield 'a required list that is not a list' => [['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => ['type' => 'object', 'required' => 'note', 'properties' => ['note' => ['type' => 'string', 'maxLength' => 6]]],
            'encoding' => $encoding,
        ]]]];
        yield 'an optional part' => [['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => ['type' => 'object', 'required' => [], 'additionalProperties' => false, 'properties' => ['note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]]],
            'encoding' => $encoding,
        ]]]];
        yield 'a part name that is empty' => [['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => ['type' => 'object', 'required' => [''], 'properties' => ['' => ['type' => 'string', 'maxLength' => 6]]],
            'encoding' => ['' => ['contentType' => 'text/plain']],
        ]]]];
        yield 'a part name that is not a string' => [['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => ['type' => 'object', 'required' => [0], 'properties' => [0 => ['type' => 'string', 'maxLength' => 6]]],
            'encoding' => [0 => ['contentType' => 'text/plain']],
        ]]]];
        yield 'an encoding entry that is not an object' => [['required' => true, 'content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => ['note' => 'text/plain']]]]];
        yield 'a contentType that is not a string' => [['required' => true, 'content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => ['note' => ['contentType' => 123]]]]]];
        yield 'a contentType that is empty' => [['required' => true, 'content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => ['note' => ['contentType' => '']]]]]];
        yield 'no declared contentType' => [['required' => true, 'content' => ['multipart/form-data' => ['schema' => $schema, 'encoding' => ['note' => []]]]]];
    }

    /** @return array<string, mixed> */
    private static function notePartSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['note'],
            'additionalProperties' => false,
            'properties' => ['note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
        ];
    }

    private function encodedPartContract(string $contentType = 'text/plain'): Contract
    {
        return $this->partContract(['required' => true, 'content' => ['multipart/form-data' => [
            'schema' => self::notePartSchema(),
            'encoding' => ['note' => ['contentType' => $contentType]],
        ]]]);
    }

    /** @param array<string, mixed> $requestBody */
    /**
     * Built by hand rather than compiled: several of the bodies above are
     * shapes `Contract::fromArray()` refuses outright since openapi-contract
     * 0.8, and the refusal under test is this package's. A hand-built
     * `Operation` is also the only way such a shape can still reach the
     * generator at all, so it is the path worth pinning.
     *
     * @param array<string, mixed> $requestBody
     */
    private function partOperation(array $requestBody): Operation
    {
        return new Operation(
            key: 'uploads.create',
            operationId: 'uploads.create',
            method: 'POST',
            path: '/uploads',
            requestBody: $requestBody,
            responses: ['204' => []],
        );
    }

    private function partContract(array $requestBody): Contract
    {
        return Contract::fromArray(['openapi' => '3.1.0', 'paths' => ['/uploads' => ['post' => [
            'operationId' => 'uploads.create',
            'requestBody' => $requestBody,
            'responses' => ['204' => []],
        ]]]]);
    }

    public function malformedJsonBodyIsInvalidBeforeTransport(): void
    {
        $contract = $this->sealedBodyContract(additionalProperties: null);
        $operation = $contract->operation('pets.create');
        $case = (new NegativeRequestCaseArbitrary())->malformedJsonForOperation($operation)->generate(new Random(71))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'json-syntax', 'location' => 'body', 'name' => 'body']);
        Assert::same($case['body'], ['mediaType' => 'application/json', 'encoding' => 'raw', 'value' => '{"malformed":']);
        Assert::same((string) $request->getBody(), '{"malformed":');
        Assert::same($request->getHeaderLine('Content-Type'), 'application/json');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    public function rejectsMalformedJsonWithoutARequiredJsonBody(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'no-body',
            operationId: 'no-body',
            method: 'GET',
            path: '/no-body',
        );

        (new NegativeRequestCaseArbitrary())->malformedJsonForOperation($operation);
    }

    public function rejectsOperationsWithoutAConstructibleBoundaryMismatch(): void
    {
        Expect::exception(UnsupportedGeneration::class);
        $operation = new Operation(
            key: 'string-only',
            operationId: 'string-only',
            method: 'GET',
            path: '/string-only',
            parameters: [[
                'name' => 'name',
                'in' => 'query',
                'required' => true,
                'style' => 'form',
                'explode' => true,
                'allowReserved' => false,
                'schema' => ['type' => 'string'],
            ]],
        );

        (new NegativeRequestCaseArbitrary())->boundaryMismatchForOperation($operation);
    }

    public function removesARequiredBodyWhenNoParameterExists(): void
    {
        $operation = new Operation(
            key: 'body.required',
            operationId: 'body.required',
            method: 'POST',
            path: '/body',
            requestBody: [
                'required' => true,
                'content' => ['application/json' => ['schema' => ['type' => 'string']]],
            ],
        );
        $case = (new NegativeRequestCaseArbitrary())->forOperation($operation)->generate(new Random(19))->value;

        Assert::same($case['misuse'], ['kind' => 'missing-required', 'location' => 'body', 'name' => 'body']);
        Assert::null($case['body']);
    }

    #[Property(runs: 20)]
    public function shrinkPreservesMisuseCategoryAndInvalidity(int $seed): void
    {
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        $negative = new NegativeRequestCaseArbitrary();
        $observed = 0;
        foreach ($this->negativeCategories() as [$contract, $operationKey, $arbitrary, $expectedMisuse]) {
            $operation = $contract->operation($operationKey);
            $root = $arbitrary($negative, $operation)->generate(new Random($seed));

            // The target is drawn per case and shrinks toward the first
            // eligible one (#99), so the name may differ from the pinned
            // expectation; the category, the location and the invalidity are
            // what every candidate must keep.
            Assert::same($root->value['misuse']['kind'], $expectedMisuse['kind']);
            Assert::false($contract->validateRequest($materializer->materialize($operation, $root->value))->isValid());

            foreach ($this->shrinkCandidates($root, budget: 10) as $candidate) {
                ++$observed;
                Assert::same($candidate['misuse']['kind'], $expectedMisuse['kind']);
                Assert::false($contract->validateRequest($materializer->materialize($operation, $candidate))->isValid());
            }
        }

        Classify::cover(condition: $observed > 0, label: 'shrink candidates observed', minPercent: 90.0);
    }

    /** @return array<string, ArbitraryInterface> */
    public static function shrinkPreservesMisuseCategoryAndInvalidityGenerators(): array
    {
        return ['seed' => Gen::intBetween(0, 1_000_000)];
    }

    public static function shrinkPreservesMisuseCategoryAndInvalidityExamples(): iterable
    {
        yield 'smallest seed' => [0];
    }

    /**
     * Every constructive negative category paired with the misuse metadata its
     * shrink candidates must keep.
     *
     * @return iterable<string, array{Contract, non-empty-string, Closure(NegativeRequestCaseArbitrary, Operation): ArbitraryInterface, array{kind: string, location: string, name: string}}>
     */
    private function negativeCategories(): iterable
    {
        $main = self::contract();

        yield 'missing-required' => [
            $main,
            'pets.update',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->forOperation($operation),
            ['kind' => 'missing-required', 'location' => 'header', 'name' => 'X-Tenant'],
        ];
        yield 'type' => [
            $main,
            'pets.update',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->typeMismatchForOperation($operation),
            ['kind' => 'type', 'location' => 'path', 'name' => 'id'],
        ];
        yield 'enum' => [
            $this->enumContract(),
            'state.get',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->enumMismatchForOperation($operation),
            ['kind' => 'enum', 'location' => 'query', 'name' => 'state'],
        ];
        yield 'const' => [
            $this->constContract(),
            'version.get',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->constMismatchForOperation($operation),
            ['kind' => 'const', 'location' => 'header', 'name' => 'version'],
        ];
        yield 'boundary' => [
            $main,
            'pets.update',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->boundaryMismatchForOperation($operation),
            ['kind' => 'boundary', 'location' => 'path', 'name' => 'id'],
        ];
        yield 'length' => [
            $main,
            'pets.update',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->lengthMismatchForOperation($operation),
            ['kind' => 'length', 'location' => 'header', 'name' => 'X-Tenant'],
        ];
        yield 'format' => [
            $this->formatContract(),
            'items.get',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->formatMismatchForOperation($operation),
            ['kind' => 'format', 'location' => 'query', 'name' => 'id'],
        ];
        yield 'pattern' => [
            $this->patternContract(),
            'codes.get',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->patternMismatchForOperation($operation),
            ['kind' => 'pattern', 'location' => 'query', 'name' => 'code'],
        ];
        yield 'additional-properties' => [
            $this->sealedBodyContract(additionalProperties: false),
            'pets.create',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->additionalPropertyForOperation($operation),
            ['kind' => 'additional-properties', 'location' => 'body', 'name' => '__openapi_extra_property__'],
        ];
        yield 'media-type' => [
            $this->sealedBodyContract(additionalProperties: null),
            'pets.create',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->mediaTypeMismatchForOperation($operation),
            ['kind' => 'media-type', 'location' => 'body', 'name' => 'body'],
        ];
        yield 'json-syntax' => [
            $this->sealedBodyContract(additionalProperties: null),
            'pets.create',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->malformedJsonForOperation($operation),
            ['kind' => 'json-syntax', 'location' => 'body', 'name' => 'body'],
        ];
        yield 'part-content-type' => [
            $this->encodedPartContract(),
            'uploads.create',
            static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->partContentTypeMismatchForOperation($operation),
            ['kind' => 'part-content-type', 'location' => 'body', 'name' => 'note'],
        ];
        foreach (self::bodyCategoryProvider() as $label => [$method, $kind, $name]) {
            yield 'body ' . $label => [
                $this->bodyWitnessContract(),
                'profiles.create',
                static fn(NegativeRequestCaseArbitrary $negative, Operation $operation): ArbitraryInterface => $negative->{$method}($operation),
                ['kind' => $kind, 'location' => 'body', 'name' => $name],
            ];
        }
    }

    /**
     * Breadth-first shrink candidates up to a budget; the tree is finite per
     * branch but the budget keeps a trial bounded.
     *
     * @template T
     *
     * @param Shrinkable<T> $root
     *
     * @return list<T>
     */
    private function shrinkCandidates(Shrinkable $root, int $budget): array
    {
        $candidates = [];
        $queue = [$root];
        while ($queue !== [] && count($candidates) < $budget) {
            $node = array_shift($queue);
            foreach ($node->shrinks() as $child) {
                $candidates[] = $child->value;
                $queue[] = $child;
                if (count($candidates) >= $budget) {
                    break;
                }
            }
        }

        return $candidates;
    }

    private function enumContract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/state' => ['get' => [
                'operationId' => 'state.get',
                'parameters' => [[
                    'name' => 'state',
                    'in' => 'query',
                    'required' => true,
                    'schema' => ['type' => 'string', 'enum' => ['ready', 'busy']],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
    }

    private function constContract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/version' => ['get' => [
                'operationId' => 'version.get',
                'parameters' => [[
                    'name' => 'version', 'in' => 'header', 'required' => true,
                    'schema' => ['type' => 'string', 'const' => 'v1'],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
    }

    /** @param array<string, mixed> $schema */
    private function queryParamOperation(array $schema, bool $required = true): Operation
    {
        return new Operation(
            key: 'q.get',
            operationId: 'q.get',
            method: 'GET',
            path: '/q',
            parameters: [[
                'name' => 'q',
                'in' => 'query',
                'required' => $required,
                'style' => 'form',
                'explode' => true,
                'allowReserved' => false,
                'schema' => $schema,
            ]],
        );
    }

    /** @param array<array-key, mixed> $content */
    private function bodyOperation(array $content, bool $required = true): Operation
    {
        return new Operation(
            key: 'b.post',
            operationId: 'b.post',
            method: 'POST',
            path: '/b',
            requestBody: ['required' => $required, 'content' => $content],
        );
    }

    public function enumMismatchTargetsOnlyScalarEnums(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            $this->queryParamOperation(['type' => 'string', 'enum' => []]),
            $this->queryParamOperation(['type' => 'string', 'enum' => [['a']]]),
        ] as $operation) {
            try {
                $negative->enumMismatchForOperation($operation);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }

        $nullable = $this->queryParamOperation(['type' => 'string', 'enum' => [null, 'x']]);
        $case = $negative->enumMismatchForOperation($nullable)->generate(new Random(29))->value;
        Assert::same($case['query']['q'], '__openapi_invalid_enum__');

        $colliding = $this->queryParamOperation(['type' => 'string', 'enum' => ['__openapi_invalid_enum__']]);
        $case = $negative->enumMismatchForOperation($colliding)->generate(new Random(29))->value;
        Assert::same($case['query']['q'], '__openapi_invalid_enum___');
    }

    public function constMismatchTargetsOnlyScalarConsts(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            $this->queryParamOperation(['type' => 'object', 'const' => ['a']]),
        ] as $operation) {
            try {
                $negative->constMismatchForOperation($operation);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }

        // The marker string would contradict the type as well as the const,
        // so the check walks past it to a typed alternative (#102).
        $numeric = $this->queryParamOperation(['type' => 'integer', 'const' => 5]);
        $case = $negative->constMismatchForOperation($numeric)->generate(new Random(31))->value;
        Assert::same($case['query']['q'], '0');
    }

    public function boundaryMismatchHandlesNumberSchemasAndFloatBounds(): void
    {
        $negative = new NegativeRequestCaseArbitrary();

        $below = $negative->boundaryMismatchForOperation($this->queryParamOperation(['type' => 'number', 'minimum' => 1.5]))->generate(new Random(37))->value;
        Assert::same($below['query']['q'], '0.5');

        $above = $negative->boundaryMismatchForOperation($this->queryParamOperation(['type' => 'number', 'maximum' => 2.5]))->generate(new Random(37))->value;
        Assert::same($above['query']['q'], '3.5');

        $exclusive = $negative->boundaryMismatchForOperation($this->queryParamOperation(['type' => 'integer', 'maximum' => 10, 'exclusiveMaximum' => true]))->generate(new Random(37))->value;
        Assert::same($exclusive['query']['q'], '10');

        $intBoundForNumber = $negative->boundaryMismatchForOperation($this->queryParamOperation(['type' => 'number', 'minimum' => 2]))->generate(new Random(37))->value;
        Assert::same($intBoundForNumber['query']['q'], '1');

        $union = $negative->boundaryMismatchForOperation($this->queryParamOperation(['type' => ['integer', 'number'], 'minimum' => 5]))->generate(new Random(37))->value;
        Assert::same($union['query']['q'], '4');
    }

    public function boundaryMismatchFailsClosedAtTheNumericLimits(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            ['type' => 'integer', 'minimum' => PHP_INT_MIN],
            ['type' => 'integer', 'maximum' => PHP_INT_MAX],
            ['type' => 'number', 'minimum' => 1.0E308],
            ['type' => 'number', 'maximum' => 1.0E308],
            ['type' => 'string', 'minimum' => 5],
            ['type' => 'integer', 'minimum' => '5'],
        ] as $schema) {
            try {
                $negative->boundaryMismatchForOperation($this->queryParamOperation($schema));
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function lengthMismatchHonorsTheConstructedLengthBudget(): void
    {
        $negative = new NegativeRequestCaseArbitrary();

        $atMinimum = $negative->lengthMismatchForOperation($this->queryParamOperation(['type' => 'string', 'minLength' => 2]))->generate(new Random(47))->value;
        Assert::same($atMinimum['query']['q'], 'a');

        $zeroMax = $negative->lengthMismatchForOperation($this->queryParamOperation(['type' => 'string', 'maxLength' => 0]))->generate(new Random(47))->value;
        Assert::same($zeroMax['query']['q'], 'a');

        foreach ([
            ['type' => 'integer', 'minLength' => 3],
            ['type' => 'string', 'minLength' => 3, 'enum' => ['abc']],
            ['type' => 'string'],
            ['type' => 'string', 'maxLength' => 4096],
        ] as $schema) {
            try {
                $negative->lengthMismatchForOperation($this->queryParamOperation($schema));
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    /**
     * A witness that would trip the enum as well as the format is refused —
     * by validating it, not by noticing that an `enum` is declared.
     */
    public function formatMismatchIsRefusedWhenTheWitnessBreaksSomethingElse(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new NegativeRequestCaseArbitrary())->formatMismatchForOperation($this->queryParamOperation(['type' => 'string', 'format' => 'uuid', 'enum' => ['x']]));
    }

    /**
     * A length bound alongside the format no longer costs the category its
     * case. `'not-a-uuid'` is ten characters, so under any window that admits
     * it the witness provably violates the format alone — the single most
     * common string shape in a real document used to get neither a `format`
     * case nor a `length` one (#100).
     */
    public function formatMismatchSurvivesALengthBound(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            ['type' => 'string', 'format' => 'uuid', 'minLength' => 3],
            ['type' => 'string', 'format' => 'email', 'maxLength' => 255],
        ] as $schema) {
            $case = $negative->formatMismatchForOperation($this->queryParamOperation($schema))->generate(new Random(3))->value;

            Assert::same($case['misuse']['kind'], 'format');
            Assert::true(in_array($case['query']['q'], ['not-a-uuid', 'not-an-email'], strict: true));
        }
    }

    public function additionalPropertyInjectionAvoidsDeclaredNames(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        $operation = $this->bodyOperation(['application/json' => ['schema' => [
            'type' => 'object',
            'properties' => ['__openapi_extra_property__' => ['type' => 'boolean']],
            'additionalProperties' => false,
        ]]]);

        $case = $negative->additionalPropertyForOperation($operation)->generate(new Random(61))->value;

        Assert::same($case['misuse']['name'] ?? null, '__openapi_extra_property___');
        Assert::true(is_array($case['body']) && ($case['body']['value']['__openapi_extra_property___'] ?? null) === true);

        Expect::exception(UnsupportedGeneration::class);
        $negative->additionalPropertyForOperation(new Operation(key: 'no-body', operationId: 'no-body', method: 'GET', path: '/x'));
    }

    public function mediaTypeMismatchAvoidsDeclaredMisuseTypes(): void
    {
        $operation = $this->bodyOperation([
            'application/json' => ['schema' => ['type' => 'object']],
            'application/x-openapi-misuse' => ['schema' => ['type' => 'object']],
        ]);

        $case = (new NegativeRequestCaseArbitrary())->mediaTypeMismatchForOperation($operation)->generate(new Random(67))->value;

        Assert::true(is_array($case['body']) && $case['body']['mediaType'] === 'application/x-openapi-misuse-x');
    }

    public function jsonBodyDetectionNormalizesDeclaredMediaTypes(): void
    {
        $negative = new NegativeRequestCaseArbitrary();

        $upper = $this->bodyOperation(['Application/JSON ; charset=utf-8' => ['schema' => ['type' => 'object']]]);
        $case = $negative->malformedJsonForOperation($upper)->generate(new Random(71))->value;
        Assert::same($case['misuse']['kind'] ?? null, 'json-syntax');

        $suffixed = $this->bodyOperation(['application/hal+json' => ['schema' => ['type' => 'object']]]);
        $case = $negative->malformedJsonForOperation($suffixed)->generate(new Random(71))->value;
        Assert::same($case['misuse']['kind'] ?? null, 'json-syntax');

        foreach ([
            $this->bodyOperation(['application/json' => ['schema' => ['type' => 'object']]], required: false),
            $this->bodyOperation(['text/plain' => ['schema' => ['type' => 'object']]]),
            $this->bodyOperation(['application/json' => ['schema' => [['type' => 'object']]]]),
        ] as $operation) {
            try {
                $negative->malformedJsonForOperation($operation);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function targetSearchScansEveryParameter(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        $plain = ['name' => 'first', 'in' => 'query', 'required' => true, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['type' => 'string']];
        $operation = static fn(array $schema): Operation => new Operation(
            key: 'multi',
            operationId: 'multi',
            method: 'GET',
            path: '/multi',
            parameters: [$plain, ['name' => 'second', 'in' => 'query', 'required' => true, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => $schema]],
        );

        $case = $negative->enumMismatchForOperation($operation(['type' => 'string', 'enum' => ['a']]))->generate(new Random(29))->value;
        Assert::same($case['misuse']['name'] ?? null, 'second');

        $case = $negative->constMismatchForOperation($operation(['type' => 'string', 'const' => 'v1']))->generate(new Random(31))->value;
        Assert::same($case['misuse']['name'] ?? null, 'second');
    }

    /**
     * The unusable declaration is the required one and the sound one is
     * optional, so the pick proves both halves: an enum of arrays has no
     * scalar witness and is skipped, and being optional is no reason to be
     * skipped (#93).
     */
    public function enumTargetSkipsMalformedEnumsBeforeAValidOne(): void
    {
        $operation = new Operation(
            key: 'mixed',
            operationId: 'mixed',
            method: 'GET',
            path: '/mixed',
            parameters: [
                ['name' => 'broken', 'in' => 'query', 'required' => true, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['type' => 'array', 'items' => ['type' => 'string'], 'enum' => [['skip']]]],
                ['name' => 'ok', 'in' => 'query', 'required' => false, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['type' => 'string', 'enum' => ['a']]],
            ],
        );

        $case = (new NegativeRequestCaseArbitrary())->enumMismatchForOperation($operation)->generate(new Random(29))->value;

        Assert::same($case['misuse']['name'] ?? null, 'ok');
    }

    /**
     * An optional parameter the valid case may leave out is carried by every
     * negative case, with the invalid value in it; the contract then rejects
     * it by its schema exactly as it would a required one (#93).
     */
    #[DataProvider('optionalParameterCategoryProvider')]
    public function everyValueCategoryTargetsAnOptionalParameter(string $method, string $kind, array $schema): void
    {
        $contract = $this->optionalQueryContract($schema);
        $operation = $contract->operation('q.get');
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        /** @var ArbitraryInterface<array{operationKey: string, path: array<string, string|list<string>|array<string, string>>, query: array<string, string|list<string>|array<string, string>>, headers: array<string, string|list<string>|array<string, string>>, cookies: array<string, string|list<string>|array<string, string>>, body: null|array{boundary?: string, encoding: 'form'|'json'|'multipart'|'raw', mediaType: string, parts?: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>, value?: mixed}, misuse: null|array{kind: non-empty-string, location: non-empty-string, name: string}}> $arbitrary */
        $arbitrary = (new NegativeRequestCaseArbitrary())->{$method}($operation);
        $valid = (new RequestCaseArbitrary())->forOperation($operation);
        $omitted = false;

        foreach (range(1, 20) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $result = $contract->validateRequest($materializer->materialize($operation, $case));

            Assert::true(array_key_exists('q', $case['query']));
            Assert::same($case['misuse'], ['kind' => $kind, 'location' => 'query', 'name' => 'q']);
            Assert::false($result->isValid());
            Assert::same($result->violations[0]->code, 'request.parameter.schema');

            $omitted = $omitted || !array_key_exists('q', $valid->generate(new Random($seed))->value['query']);
        }

        // The parameter is optional in fact, not only in the declaration.
        Assert::true($omitted);
    }

    public static function optionalParameterCategoryProvider(): iterable
    {
        yield 'type' => ['typeMismatchForOperation', 'type', ['type' => 'integer']];
        yield 'enum' => ['enumMismatchForOperation', 'enum', ['type' => 'string', 'enum' => ['asc', 'desc']]];
        yield 'const' => ['constMismatchForOperation', 'const', ['type' => 'string', 'const' => 'v1']];
        yield 'boundary' => ['boundaryMismatchForOperation', 'boundary', ['type' => 'integer', 'minimum' => 1, 'maximum' => 20]];
        yield 'length' => ['lengthMismatchForOperation', 'length', ['type' => 'string', 'minLength' => 1, 'maxLength' => 3]];
        yield 'format' => ['formatMismatchForOperation', 'format', ['type' => 'string', 'format' => 'date']];
        yield 'pattern' => ['patternMismatchForOperation', 'pattern', ['type' => 'string', 'pattern' => '^[a-z]{2,4}$']];
    }

    /**
     * Declaration order is the only order: an optional parameter declared
     * before a required one with the same constructible mismatch is the one
     * targeted, the way pagination is usually declared ahead of a filter.
     */
    public function everyBoundedParameterIsTargetedAcrossDraws(): void
    {
        $operation = new Operation(
            key: 'pages',
            operationId: 'pages',
            method: 'GET',
            path: '/pages',
            parameters: [
                ['name' => 'per_page', 'in' => 'query', 'required' => false, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20]],
                ['name' => 'page', 'in' => 'query', 'required' => true, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['type' => 'integer', 'minimum' => 1]],
            ],
        );

        $arbitrary = (new NegativeRequestCaseArbitrary())->boundaryMismatchForOperation($operation);
        $seen = [];
        foreach (range(1, 60) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $name = $case['misuse']['name'];

            Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'query', 'name' => $name]);
            Assert::same($case['query'][$name], '0');
            $seen[$name] = true;
        }
        $names = array_keys($seen);
        sort($names);

        // Both bounds are checked, not just the one declared first: every
        // case used to land on `per_page`, and swapping the two entries in
        // the document swapped which bound was ever exercised (#99).
        Assert::same($names, ['page', 'per_page']);

        // Shrinking still converges on the first eligible target, so the
        // minimal counterexample is the one the first-match search returned.
        $minimal = [];
        foreach (range(1, 20) as $seed) {
            $shrinkable = $arbitrary->generate(new Random($seed));
            for ($step = 0; $step < 20; ++$step) {
                $next = null;
                foreach ($shrinkable->shrinks() as $candidate) {
                    $next = $candidate;

                    break;
                }
                if ($next === null) {
                    break;
                }
                $shrinkable = $next;
            }
            $minimal[$shrinkable->value['misuse']['name']] = true;
        }

        Assert::same(array_keys($minimal), ['per_page']);
    }

    /** @param array<string, mixed> $schema */
    private function optionalQueryContract(array $schema): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/q' => ['get' => [
                'operationId' => 'q.get',
                'parameters' => [['name' => 'q', 'in' => 'query', 'required' => false, 'schema' => $schema]],
                'responses' => ['204' => []],
            ]]],
        ]);
    }

    /**
     * Every body value category writes its witness over one top-level
     * property of the required JSON body, and that property's schema rejects
     * the request before transport. The `readOnly` property declared first
     * is skipped: the contract drops it from a request before judging one,
     * so a witness written over it would be judged valid (#94).
     */
    #[DataProvider('bodyCategoryProvider')]
    public function everyBodyValueCategoryIsInvalidBeforeTransport(string $method, string $kind, array $names): void
    {
        $contract = $this->bodyWitnessContract();
        $operation = $contract->operation('profiles.create');
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        /** @var ArbitraryInterface<array{operationKey: string, path: array<string, string|list<string>|array<string, string>>, query: array<string, string|list<string>|array<string, string>>, headers: array<string, string|list<string>|array<string, string>>, cookies: array<string, string|list<string>|array<string, string>>, body: null|array{boundary?: string, encoding: 'form'|'json'|'multipart'|'raw', mediaType: string, parts?: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>, value?: mixed}, misuse: null|array{kind: non-empty-string, location: non-empty-string, name: string}}> $arbitrary */
        $arbitrary = (new NegativeRequestCaseArbitrary())->{$method}($operation);
        $valid = (new RequestCaseArbitrary())->forOperation($operation);

        foreach (range(1, 15) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $result = $contract->validateRequest($materializer->materialize($operation, $case));
            $members = is_array($case['body']) && is_array($case['body']['value']) ? $case['body']['value'] : null;
            $base = $valid->generate(new Random($seed))->value['body']['value'] ?? null;

            $name = $case['misuse']['name'];

            Assert::same($case['misuse']['kind'], $kind);
            Assert::same($case['misuse']['location'], 'body');
            // The property is drawn among every one this category can
            // contradict (#99), so the case names which it landed on.
            Assert::true(in_array($name, $names, strict: true));
            Assert::true(is_array($members) && array_key_exists($name, $members));
            // Exactly one thing changes: the witness lands beside every member
            // the same-seed valid body carries, never in place of them.
            Assert::same(array_keys($members ?? []), array_keys(is_array($base) ? array_replace($base, [$name => null]) : []));
            Assert::false($result->isValid());
            Assert::same($result->violations[0]->code, 'request.body.schema');
        }
    }

    public static function bodyCategoryProvider(): iterable
    {
        yield 'type' => ['bodyTypeMismatchForOperation', 'type', ['count', 'name', 'email', 'token', 'version', 'kind']];
        yield 'enum' => ['bodyEnumMismatchForOperation', 'enum', ['kind']];
        yield 'const' => ['bodyConstMismatchForOperation', 'const', ['version']];
        yield 'boundary' => ['bodyBoundaryMismatchForOperation', 'boundary', ['count']];
        yield 'length' => ['bodyLengthMismatchForOperation', 'length', ['name']];
        yield 'format' => ['bodyFormatMismatchForOperation', 'format', ['email']];
        yield 'pattern' => ['bodyPatternMismatchForOperation', 'pattern', ['token']];
    }

    /**
     * The witness values a request body target resolves to, pinned exactly:
     * the same values the response side pins, found through the
     * request-direction schema, under the body's media type.
     */
    public function bodyWitnessValuesArePinnedExactly(): void
    {
        $targets = new BodyTargets();
        $operation = $this->bodyWitnessContract()->operation('profiles.create');

        Assert::same($targets->bodyWitness($operation, 'enum'), ['mediaType' => 'application/json', 'targets' => [['name' => 'kind', 'invalid' => '__openapi_misuse__']]]);
        Assert::same($targets->bodyWitness($operation, 'const'), ['mediaType' => 'application/json', 'targets' => [['name' => 'version', 'invalid' => 'v1__openapi_misuse__']]]);
        Assert::same($targets->bodyWitness($operation, 'boundary'), ['mediaType' => 'application/json', 'targets' => [['name' => 'count', 'invalid' => -1]]]);
        Assert::same($targets->bodyWitness($operation, 'length'), ['mediaType' => 'application/json', 'targets' => [['name' => 'name', 'invalid' => 'aaaaaaaaa']]]);
        Assert::same($targets->bodyWitness($operation, 'format'), ['mediaType' => 'application/json', 'targets' => [['name' => 'email', 'invalid' => 'not-an-email']]]);
        // `type` contradicts every single-typed property, so the search finds
        // them all and the head is the one the first-match search returned.
        Assert::same($targets->bodyWitness($operation, 'type')['targets'][0], ['name' => 'count', 'invalid' => 'not-a-integer']);

        $pattern = $targets->bodyWitness($operation, 'pattern')['targets'][0];
        Assert::same($pattern['name'], 'token');
        Assert::true(is_string($pattern['invalid']) && preg_match('/^[0-9a-f]{8}$/', $pattern['invalid']) === 0);

        $root = $targets->bodyWitness($this->bodyOperation(['application/vnd.api+json' => ['schema' => ['type' => 'integer', 'minimum' => 1]]]), 'boundary');
        Assert::same($root, ['mediaType' => 'application/vnd.api+json', 'targets' => [['name' => '$', 'invalid' => 0]]]);
    }

    public function aScalarRootBodyIsReplacedWhole(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/count' => ['put' => [
                'operationId' => 'count.put',
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'integer', 'minimum' => 1]]]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $operation = $contract->operation('count.put');
        $case = (new NegativeRequestCaseArbitrary())->bodyBoundaryMismatchForOperation($operation)->generate(new Random(94))->value;
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);

        Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'body', 'name' => '$']);
        Assert::same($case['body'], ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => 0]);
        Assert::same((string) $request->getBody(), '0');
        Assert::false($contract->validateRequest($request)->isValid());
    }

    /**
     * A body declared under a form encoding and two JSON media types is
     * generated under all three; the body witness is built on the JSON
     * alternative it was found under only, since that is the one whose value
     * it overwrites — not the form body, and not the other JSON body either.
     */
    public function bodyWitnessesFollowTheJsonAlternativeOfAMultiMediaTypeBody(): void
    {
        $schema = ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'maxLength' => 4]]];
        $operation = $this->bodyOperation([
            'application/x-www-form-urlencoded' => ['schema' => $schema],
            'application/json' => ['schema' => $schema],
            'application/vnd.api+json' => ['schema' => $schema],
        ]);
        $arbitrary = (new NegativeRequestCaseArbitrary())->bodyLengthMismatchForOperation($operation);

        foreach (range(1, 40) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;

            Assert::same($case['body'], ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => ['name' => 'aaaaa']]);
            Assert::same($case['misuse'], ['kind' => 'length', 'location' => 'body', 'name' => 'name']);
        }
    }

    /**
     * An object body whose properties are all optional is generated empty
     * some of the time, and an empty PHP array is a list; the witness is
     * still written into it rather than the case being refused as a
     * non-object.
     */
    public function anEmptyObjectBodyStillTakesTheWitness(): void
    {
        $operation = $this->bodyOperation(['application/json' => ['schema' => [
            'type' => 'object',
            'properties' => ['n' => ['type' => 'integer', 'maximum' => 5]],
        ]]]);
        $valid = (new RequestCaseArbitrary())->forOperation($operation);
        $negative = (new NegativeRequestCaseArbitrary())->bodyBoundaryMismatchForOperation($operation);
        $empty = false;

        foreach (range(1, 60) as $seed) {
            $empty = $empty || ($valid->generate(new Random($seed))->value['body']['value'] ?? null) === [];
            $case = $negative->generate(new Random($seed))->value;

            Assert::same($case['body'], ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => ['n' => 6]]);
            Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'body', 'name' => 'n']);
        }

        Assert::true($empty);
    }

    /**
     * A property declaration the witness cannot be built from is skipped for
     * the next one: an empty name, a boolean schema, a list where a schema
     * object belongs.
     */
    public function bodyWitnessSkipsMalformedPropertyDeclarations(): void
    {
        $operation = $this->bodyOperation(['application/json' => ['schema' => [
            'type' => 'object',
            'properties' => [
                '' => ['type' => 'integer', 'maximum' => 3],
                'flag' => true,
                'list' => [['type' => 'integer', 'maximum' => 3]],
                'n' => ['type' => 'integer', 'maximum' => 3],
            ],
        ]]]);

        Assert::same((new BodyTargets())->bodyWitness($operation, 'boundary'), ['mediaType' => 'application/json', 'targets' => [['name' => 'n', 'invalid' => 4]]]);
    }

    public function bodyWitnessesFailClosedWithoutAConstructibleOne(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            fn(): ArbitraryInterface => $negative->bodyEnumMismatchForOperation($this->bodyOperation(['application/json' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]]])),
            fn(): ArbitraryInterface => $negative->bodyTypeMismatchForOperation($this->bodyOperation(['application/json' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'integer']]]]], required: false)),
            fn(): ArbitraryInterface => $negative->bodyBoundaryMismatchForOperation($this->bodyOperation(['multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'integer', 'minimum' => 1]]]]])),
            fn(): ArbitraryInterface => $negative->bodyFormatMismatchForOperation($this->queryParamOperation(['type' => 'string'])),
        ] as $build) {
            try {
                $build();
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::string($exception->getMessage())->contains('constructible');
            }
        }
    }

    /**
     * One constrained top-level property per body value category, with a
     * `readOnly` property declared first to prove it is skipped.
     */
    private function bodyWitnessContract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/profiles' => ['post' => [
                'operationId' => 'profiles.create',
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['email', 'token'],
                    'additionalProperties' => false,
                    'properties' => [
                        'id' => ['type' => 'integer', 'minimum' => 1, 'readOnly' => true],
                        'count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9],
                        'kind' => ['type' => 'string', 'enum' => ['person', 'bot']],
                        'version' => ['type' => 'string', 'const' => 'v1'],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8],
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'token' => ['type' => 'string', 'pattern' => '^[0-9a-f]{8}$'],
                    ],
                ]]]],
                'responses' => ['204' => []],
            ]]],
        ]);
    }

    public function enumTargetRejectsScalarEnumDeclarations(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new NegativeRequestCaseArbitrary())->enumMismatchForOperation($this->queryParamOperation(['type' => 'string', 'enum' => 'x']));
    }

    public function boundaryMismatchSkipsBoundsThatCollapseUnderFloatPrecision(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        foreach ([
            ['type' => 'number', 'minimum' => 1.0E308, 'maximum' => 1.0E308],
            ['type' => 'number', 'minimum' => -1.0E308, 'maximum' => -1.0E308],
        ] as $schema) {
            try {
                $negative->boundaryMismatchForOperation($this->queryParamOperation($schema));
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function jsonBodyRequiresAnExplicitRequiredFlag(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new NegativeRequestCaseArbitrary())->malformedJsonForOperation(new Operation(
            key: 'implicit',
            operationId: 'implicit',
            method: 'POST',
            path: '/implicit',
            requestBody: ['content' => ['application/json' => ['schema' => ['type' => 'object']]]],
        ));
    }

    public function jsonBodyDetectionScansPastNonJsonMediaTypes(): void
    {
        $operation = $this->bodyOperation([
            'text/plain' => ['schema' => ['type' => 'string']],
            'application/json' => ['schema' => ['type' => 'object']],
        ]);

        $case = (new NegativeRequestCaseArbitrary())->malformedJsonForOperation($operation)->generate(new Random(71))->value;

        Assert::same($case['misuse']['kind'] ?? null, 'json-syntax');
    }

    public function jsonBodyRejectsScalarSchemas(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new NegativeRequestCaseArbitrary())->malformedJsonForOperation($this->bodyOperation(['application/json' => ['schema' => 'invalid']]));
    }

    public function placesParametersInTheirDeclaredLocations(): void
    {
        $param = static fn(string $name, string $in, array $schema, bool $required = true): array => [
            'name' => $name, 'in' => $in, 'required' => $required,
            'style' => $in === 'query' || $in === 'cookie' ? 'form' : 'simple',
            'explode' => $in === 'query', 'allowReserved' => false, 'schema' => $schema,
        ];
        $operation = new Operation(
            key: 'multi',
            operationId: 'multi',
            method: 'GET',
            path: '/multi/{p}',
            parameters: [
                $param('h', 'header', ['const' => 'hv']),
                $param('p', 'path', ['const' => 'pv']),
                $param('c', 'cookie', ['const' => 'cv']),
                $param('int', 'query', ['const' => 5]),
                $param('bool', 'query', ['const' => true]),
                $param('null', 'query', ['enum' => [null, 'nv']]),
            ],
        );

        $case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(3))->value;

        Assert::same($case['path'], ['p' => 'pv']);
        Assert::same($case['headers'], ['h' => 'hv']);
        Assert::same($case['cookies'], ['c' => 'cv']);
        Assert::same($case['query'], ['int' => '5', 'bool' => 'true', 'null' => 'nv']);
    }

    public function convertsListAndObjectValuesToWireShapes(): void
    {
        $arbitrary = new RequestCaseArbitrary();

        $list = $arbitrary->forOperation($this->queryParamOperation(['items' => ['const' => 1], 'minItems' => 1, 'maxItems' => 1]))->generate(new Random(3))->value;
        Assert::same($list['query'], ['q' => ['1']]);

        $object = $arbitrary->forOperation($this->queryParamOperation(['properties' => ['a' => ['const' => 1]], 'required' => ['a'], 'additionalProperties' => false]))->generate(new Random(3))->value;
        Assert::same($object['query'], ['q' => ['a' => '1']]);
    }

    public function requiredParametersAppearInEverySample(): void
    {
        $operation = new Operation(
            key: 'pair',
            operationId: 'pair',
            method: 'GET',
            path: '/pair',
            parameters: [
                ['name' => 'opt', 'in' => 'query', 'required' => false, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['const' => 'o']],
                ['name' => 'req', 'in' => 'query', 'required' => true, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => ['const' => 'r']],
            ],
        );

        $sawAbsentOptional = false;
        foreach (Gen::sample((new RequestCaseArbitrary())->forOperation($operation), count: 30, seed: 7) as $case) {
            Assert::same($case['query']['req'] ?? null, 'r');
            $sawAbsentOptional = $sawAbsentOptional || !array_key_exists('opt', $case['query']);
        }
        Assert::true($sawAbsentOptional);
    }

    public function bodyPresenceFollowsTheRequiredFlag(): void
    {
        $arbitrary = new RequestCaseArbitrary();
        $content = ['application/json' => ['schema' => ['type' => 'object']]];

        $required = Gen::sample($arbitrary->forOperation($this->bodyOperation($content)), count: 20, seed: 11);
        foreach ($required as $case) {
            Assert::true(is_array($case['body']));
        }

        $implicit = new Operation(key: 'i', operationId: 'i', method: 'POST', path: '/i', requestBody: ['content' => $content]);
        $optional = Gen::sample($arbitrary->forOperation($implicit), count: 20, seed: 11);
        Assert::true(in_array(null, array_column($optional, 'body'), strict: true));
    }

    public function bodyContentScanningFailsClosed(): void
    {
        $arbitrary = new RequestCaseArbitrary();

        foreach ([
            ['application/json' => ['schema' => false]],
            ['text/plain' => ['schema' => ['type' => 'object']]],
        ] as $content) {
            try {
                $arbitrary->forOperation($this->bodyOperation($content));
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    private function patternContract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/codes' => ['get' => [
                'operationId' => 'codes.get',
                'parameters' => [[
                    'name' => 'code', 'in' => 'query', 'required' => true,
                    'schema' => ['type' => 'string', 'pattern' => '^[a-z]{3}$'],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
    }

    private function formatContract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/items' => ['get' => [
                'operationId' => 'items.get',
                'parameters' => [[
                    'name' => 'id', 'in' => 'query', 'required' => true,
                    'schema' => ['type' => 'string', 'format' => 'uuid'],
                ]],
                'responses' => ['204' => []],
            ]]],
        ]);
    }

    #[DataProvider('bodyWithoutEncodingObjectProvider')]
    public function generatesFormAndMultipartBodiesWithoutAnEncodingObject(string $mediaType, string $encoding): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/login' => ['post' => [
                'operationId' => 'login',
                'requestBody' => ['required' => true, 'content' => [$mediaType => ['schema' => ['type' => 'object', 'required' => ['user'], 'properties' => ['user' => ['type' => 'string']]]]]],
                'responses' => ['204' => []],
            ]]],
        ]);

        $case = (new RequestCaseArbitrary())->forOperation($contract->operation('login'))->generate(new Random(1))->value;

        Assert::same($case['body']['mediaType'] ?? null, $mediaType);
        Assert::same($case['body']['encoding'] ?? null, $encoding);
    }

    public static function bodyWithoutEncodingObjectProvider(): iterable
    {
        yield 'form' => ['application/x-www-form-urlencoded', 'form'];
        yield 'multipart' => ['multipart/form-data', 'multipart'];
    }

    #[DataProvider('unsupportedEncodingObjectProvider')]
    public function rejectsAnUnsupportedEncodingObjectStyle(string $mediaType, string $message): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/login' => ['post' => [
                'operationId' => 'login',
                'requestBody' => ['required' => true, 'content' => [$mediaType => [
                    'schema' => ['type' => 'object', 'properties' => ['user' => ['type' => 'string']]],
                    'encoding' => ['user' => ['style' => 'spaceDelimited']],
                ]]],
                'responses' => ['204' => []],
            ]]],
        ]);

        Expect::exception(UnsupportedGeneration::class)->withMessage($message);

        (new RequestCaseArbitrary())->forOperation($contract->operation('login'));
    }

    public static function unsupportedEncodingObjectProvider(): iterable
    {
        yield 'form' => ['application/x-www-form-urlencoded', 'Unsupported OpenAPI schema generation for operation "login", request body "application/x-www-form-urlencoded": Form encoding supports only form and deepObject styles and boolean explode'];
        yield 'multipart' => ['multipart/form-data', 'Unsupported OpenAPI schema generation for operation "login", request body "multipart/form-data": Multipart encoding supports only form style'];
    }

    #[Property(runs: 120, generators: [BodyContracts::class, 'multipartCase'])]
    public function generatedMultipartCasesMaterializeIntoContractValidRequests(array $case): void
    {
        /** @var array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: array{mediaType: string, encoding: 'multipart', boundary: string, parts: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>}, misuse: null} $case */
        $names = $this->assertMultipartCaseConforms($case);

        Classify::cover(isset($names['tags']), 'tags present', 10.0);
        Classify::cover(!isset($names['tags']), 'tags absent', 10.0);
        Classify::cover(isset($names['ids']), 'ids present', 10.0);
        Classify::cover(($names['many'] ?? 0) > 1, 'repeated boolean parts', 10.0);
        Classify::cover(isset($names['count']) && isset($names['flag']), 'count and flag present', 10.0);
    }

    /**
     * The generator is compiled inside the test body here, so mutants in the
     * compile-time path (`forOperation` and its helpers) are attributed to
     * this test — the property above compiles it in its provider.
     */
    public function multipartGenerationConformsAcrossSeeds(): void
    {
        $arbitrary = (new RequestCaseArbitrary())->forOperation(BodyContracts::multipart()->operation('upload.create'));
        $seen = ['tags' => 0, 'no tags' => 0, 'ids' => 0, 'repeated many' => 0, 'many with duplicates' => 0, 'short file' => 0, 'non-empty file' => 0, 'count and flag' => 0];
        foreach (range(1, 80) as $seed) {
            /** @var array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: array{mediaType: string, encoding: 'multipart', boundary: string, parts: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>}, misuse: null} $case */
            $case = $arbitrary->generate(new Random($seed))->value;
            $names = $this->assertMultipartCaseConforms($case);
            $seen['tags'] += isset($names['tags']) ? 1 : 0;
            $seen['no tags'] += isset($names['tags']) ? 0 : 1;
            $seen['ids'] += isset($names['ids']) ? 1 : 0;
            $seen['repeated many'] += ($names['many'] ?? 0) > 1 ? 1 : 0;
            $seen['many with duplicates'] += ($names['many'] ?? 0) > 2 ? 1 : 0;
            $seen['count and flag'] += isset($names['count'], $names['flag']) ? 1 : 0;
            foreach ($case['body']['parts'] as $part) {
                $seen['short file'] += $part['name'] === 'file' && strlen($part['value']) < 12 ? 1 : 0;
                $seen['non-empty file'] += $part['name'] === 'file' && $part['value'] !== '' ? 1 : 0;
            }
        }

        foreach ($seen as $label => $count) {
            Assert::true($count > 0, $label . ' never generated');
        }
    }

    /**
     * @param array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: array{mediaType: string, encoding: 'multipart', boundary: string, parts: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>}, misuse: null} $case
     * @return array<string, int> part counts by name
     */
    private function assertMultipartCaseConforms(array $case): array
    {
        $contract = BodyContracts::multipart();
        $operation = $contract->operation('upload.create');
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);
        $result = $contract->validateRequest($request);

        Assert::true($result->isValid(), (new \Rasuvaeff\OpenApiContract\ValidationResultFormatter())->format($result));

        $body = $case['body'];
        Assert::same($body['mediaType'], 'multipart/form-data');
        Assert::same(preg_match('/^openapi-[0-9a-f]{16}\z/', $body['boundary']), 1);
        Assert::same($request->getHeaderLine('Content-Type'), 'multipart/form-data; boundary=' . $body['boundary']);
        $names = [];
        foreach ($body['parts'] as $part) {
            $names[$part['name']] = ($names[$part['name']] ?? 0) + 1;
            $decoded = $part['encoding'] === 'base64' ? base64_decode($part['value'], strict: true) : $part['value'];
            Assert::true(is_string($decoded) && !str_contains($decoded, $body['boundary']));
            match ($part['name']) {
                'title' => Assert::same([$part['encoding'], $part['contentType'], $part['headers'], mb_strlen($part['value']) >= 1 && mb_strlen($part['value']) <= 12], ['text', 'text/markdown', ['X-Example' => 'yes', 'X-Default' => 'd', 'X-Bare' => 'x-openapi'], true]),
                'file' => Assert::same([$part['encoding'], $part['contentType'], $part['headers'], is_string($decoded) && strlen($decoded) <= 64], ['base64', 'application/octet-stream', [], true]),
                'tags' => Assert::same([$part['encoding'], $part['contentType'], $part['headers']], ['text', 'text/plain', []]),
                'ids' => Assert::same([$part['encoding'], $part['contentType'], preg_match('/^[0-9]\z/', $part['value'])], ['text', 'text/plain', 1]),
                'many', 'flag' => Assert::same([$part['encoding'], $part['contentType'], in_array($part['value'], ['true', 'false'], strict: true)], ['text', 'text/plain', true]),
                'count' => Assert::same([$part['encoding'], $part['contentType'], preg_match('/^(?:[0-9]|[1-9][0-9]|100)\z/', $part['value'])], ['text', 'text/plain', 1]),
            };
        }
        Assert::same($names['title'] ?? 0, 1);
        Assert::same($names['file'] ?? 0, 1);
        Assert::true(($names['tags'] ?? 0) <= 4);
        Assert::true(($names['many'] ?? 0) <= 16);
        Assert::true(!isset($names['ids']) || ($names['ids'] >= 2 && $names['ids'] <= 3));
        if (isset($names['ids'])) {
            $ids = array_map(static fn(array $part): string => $part['value'], array_values(array_filter($body['parts'], static fn(array $part): bool => $part['name'] === 'ids')));
            Assert::same(count(array_unique($ids)), count($ids));
        }

        return $names;
    }

    public function multipartBoundaryIsDeterministicForTheSameValue(): void
    {
        $arbitrary = (new RequestCaseArbitrary())->forOperation(BodyContracts::multipart()->operation('upload.create'));

        $first = $arbitrary->generate(new Random(11))->value;
        $second = $arbitrary->generate(new Random(11))->value;
        $other = $arbitrary->generate(new Random(12))->value;

        Assert::same($first, $second);
        Assert::true(($first['body']['boundary'] ?? null) !== ($other['body']['boundary'] ?? null));
    }

    #[Property(runs: 120, generators: [BodyContracts::class, 'formCase'])]
    public function generatedFormCasesMaterializeIntoContractValidRequests(array $case): void
    {
        /** @var array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: array{mediaType: string, encoding: 'form', value: array<string, mixed>}, misuse: null} $case */
        $value = $this->assertFormCaseConforms($case);

        Classify::cover(array_key_exists('tags', $value) && count((array) $value['tags']) > 1, 'tags with several items', 10.0);
        Classify::cover(array_key_exists('meta', $value), 'meta present', 10.0);
        Classify::cover(!array_key_exists('meta', $value), 'meta absent', 10.0);
        Classify::cover(array_key_exists('active', $value), 'boolean present', 10.0);
    }

    public function formGenerationConformsAcrossSeeds(): void
    {
        $arbitrary = (new RequestCaseArbitrary())->forOperation(BodyContracts::form()->operation('login'));
        $seen = ['several tags' => 0, 'empty tags' => 0, 'meta' => 0, 'no meta' => 0, 'boolean' => 0, 'ratio' => 0];
        foreach (range(1, 80) as $seed) {
            /** @var array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: array{mediaType: string, encoding: 'form', value: array<string, mixed>}, misuse: null} $case */
            $case = $arbitrary->generate(new Random($seed))->value;
            $value = $this->assertFormCaseConforms($case);
            $seen['several tags'] += array_key_exists('tags', $value) && count((array) $value['tags']) > 1 ? 1 : 0;
            $seen['empty tags'] += array_key_exists('tags', $value) && $value['tags'] === [] ? 1 : 0;
            $seen['meta'] += array_key_exists('meta', $value) ? 1 : 0;
            $seen['no meta'] += array_key_exists('meta', $value) ? 0 : 1;
            $seen['boolean'] += array_key_exists('active', $value) ? 1 : 0;
            $seen['ratio'] += array_key_exists('ratio', $value) ? 1 : 0;
        }

        foreach ($seen as $label => $count) {
            Assert::true($count > 0, $label . ' never generated');
        }
    }

    /**
     * @param array{operationKey: string, path: array<string, string>, query: array<string, string>, headers: array<string, string>, cookies: array<string, string>, body: array{mediaType: string, encoding: 'form', value: array<string, mixed>}, misuse: null} $case
     * @return array<string, mixed> the logical form value
     */
    private function assertFormCaseConforms(array $case): array
    {
        $contract = BodyContracts::form();
        $operation = $contract->operation('login');
        $factory = new Psr17Factory();
        $request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);
        $result = $contract->validateRequest($request);

        Assert::true($result->isValid(), (new \Rasuvaeff\OpenApiContract\ValidationResultFormatter())->format($result));
        Assert::same($case['body']['encoding'], 'form');
        Assert::same($case['body']['mediaType'], 'application/x-www-form-urlencoded');
        Assert::same($request->getHeaderLine('Content-Type'), 'application/x-www-form-urlencoded');
        $value = $case['body']['value'];
        Assert::true(array_key_exists('user', $value) && is_string($value['user']) && $value['user'] !== '');
        Assert::same(array_diff(array_keys($value), ['user', 'age', 'ratio', 'active', 'tags', 'meta']), []);
        $wire = (string) $request->getBody();
        Assert::true(!str_contains($wire, 'meta='));
        Assert::true(str_contains($wire, 'user='));
        Assert::same(str_contains($wire, 'tags='), array_key_exists('tags', $value) && $value['tags'] !== []);

        return $value;
    }

    #[DataProvider('failClosedBodyProvider')]
    public function bodyGenerationFailsClosedOnUnsupportedShapes(array $requestBody, string $message): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: $requestBody);

        Expect::exception(UnsupportedGeneration::class)->withMessage($message);

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    public static function failClosedBodyProvider(): iterable
    {
        $form = 'application/x-www-form-urlencoded';
        $multipart = 'multipart/form-data';
        $object = ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]];
        yield 'form schema not an object' => [['content' => [$form => ['schema' => ['type' => 'string']]]], 'Unsupported OpenAPI schema generation for operation "op", request body "application/x-www-form-urlencoded": Form request body schema must be an object'];
        yield 'form encoding is a list' => [['content' => [$form => ['schema' => $object, 'encoding' => [['style' => 'form']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "application/x-www-form-urlencoded": Form encoding must be an object'];
        yield 'form encoding entry is a list' => [['content' => [$form => ['schema' => $object, 'encoding' => ['a' => ['form']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "application/x-www-form-urlencoded": Form encoding entries must be objects'];
        yield 'form encoding style' => [['content' => [$form => ['schema' => $object, 'encoding' => ['a' => ['style' => 'pipeDelimited']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "application/x-www-form-urlencoded": Form encoding supports only form and deepObject styles and boolean explode'];
        yield 'form encoding explode' => [['content' => [$form => ['schema' => $object, 'encoding' => ['a' => ['explode' => 'yes']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "application/x-www-form-urlencoded": Form encoding supports only form and deepObject styles and boolean explode'];
        yield 'multipart schema not an object' => [['content' => [$multipart => ['schema' => ['type' => 'array']]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart request body schema must be an object'];
        yield 'multipart encoding is a list' => [['content' => [$multipart => ['schema' => $object, 'encoding' => [['style' => 'form']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart encoding must be an object'];
        yield 'multipart encoding with a non-string key' => [['content' => [$multipart => ['schema' => $object, 'encoding' => [7 => ['style' => 'form']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart encoding supports only form style'];
        yield 'form encoding with a non-string key' => [['content' => [$form => ['schema' => $object, 'encoding' => [7 => ['style' => 'form']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "application/x-www-form-urlencoded": Form encoding entries must be objects'];
        yield 'multipart encoding entry not an object' => [['content' => [$multipart => ['schema' => $object, 'encoding' => ['a' => 'form']]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart encoding supports only form style'];
        yield 'multipart encoding style' => [['content' => [$multipart => ['schema' => $object, 'encoding' => ['a' => ['style' => 'spaceDelimited']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart encoding supports only form style'];
        yield 'multipart properties is a list' => [['content' => [$multipart => ['schema' => ['type' => 'object', 'properties' => [['type' => 'string']]]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart properties must be an object'];
        yield 'multipart required not a list' => [['content' => [$multipart => ['schema' => $object + ['required' => 'a']]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart required must be a list'];
        yield 'multipart required with non-names' => [['content' => [$multipart => ['schema' => $object + ['required' => [1]]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart required must contain property names'];
        yield 'multipart property not a schema' => [['content' => [$multipart => ['schema' => ['type' => 'object', 'properties' => ['a' => 'string']]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart properties must contain named schema objects'];
        yield 'multipart nested object' => [['content' => [$multipart => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'object', 'properties' => []]]]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Nested multipart object properties are not supported'];
        yield 'multipart nested array items' => [['content' => [$multipart => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => ['type' => 'array', 'items' => ['type' => 'integer']]]]]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Nested multipart array items are not supported'];
        yield 'multipart array of objects' => [['content' => [$multipart => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => []]]]]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Nested multipart array items are not supported'];
        yield 'multipart array items not a schema' => [['content' => [$multipart => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => ['x']]]]]]], 'Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": Multipart array items must be a schema object'];
        yield 'request body content not an object' => [['content' => 'oops'], 'Unsupported OpenAPI schema generation for operation "op", request body: Request body content must be an object'];
        yield 'no supported media type' => [['content' => ['text/csv' => ['schema' => ['type' => 'string']]]], 'Unsupported OpenAPI schema generation for operation "op", request body: Request body has no supported media type'];
    }

    public function formRequiredPropertyThatIsNotASchemaFailsClosed(): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'required' => ['a', 'b'], 'properties' => ['a' => 'string', 'b' => ['type' => 'string']]]]]]);

        Expect::exception(UnsupportedGeneration::class);

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    public function requiredContainersAreGeneratedNonEmptyWhileOptionalOnesMayBeEmpty(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/search' => ['post' => [
                'operationId' => 'search',
                'parameters' => [
                    ['name' => 'req', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1]]],
                    ['name' => 'opt', 'in' => 'query', 'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1]]],
                    ['name' => 'filter', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'minLength' => 1], 'b' => ['type' => 'string', 'minLength' => 1]]]],
                ],
                'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => [
                    'schema' => ['type' => 'object', 'required' => ['tags'], 'properties' => ['tags' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1]], 'extra' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1]]]],
                ]]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $operation = $contract->operation('search');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        $emptyOptional = 0;
        $emptyExtra = 0;
        foreach (range(1, 80) as $seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $result = $contract->validateRequest($materializer->materialize($operation, $case));

            Assert::true($result->isValid(), (new \Rasuvaeff\OpenApiContract\ValidationResultFormatter())->format($result));
            Assert::true(is_array($case['query']['req'] ?? null) && $case['query']['req'] !== []);
            Assert::true(is_array($case['query']['filter'] ?? null) && $case['query']['filter'] !== []);
            Assert::true(is_array($case['body']['value']['tags'] ?? null) && $case['body']['value']['tags'] !== []);
            $emptyOptional += ($case['query']['opt'] ?? null) === [] ? 1 : 0;
            $emptyExtra += ($case['body']['value']['extra'] ?? null) === [] ? 1 : 0;
        }

        Assert::true($emptyOptional > 0, 'optional empty array never generated');
        Assert::true($emptyExtra > 0, 'optional empty form array never generated');
    }

    #[DataProvider('mediaTypeSpellingProvider')]
    public function normalizesFormAndMultipartMediaTypeSpellings(string $mediaType, string $encoding): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: ['required' => true, 'content' => [$mediaType => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]]]]);

        $case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(2))->value;

        Assert::same($case['body']['encoding'] ?? null, $encoding);
        Assert::same($case['body']['mediaType'] ?? null, $mediaType);
    }

    public static function mediaTypeSpellingProvider(): iterable
    {
        yield 'form with parameters and case' => ['Application/X-WWW-Form-Urlencoded ; charset=utf-8', 'form'];
        yield 'multipart with parameters and case' => ['Multipart/Form-Data ; boundary=x', 'multipart'];
    }

    public function binaryPartsFollowTheFormatWhenTheTypeIsOmittedButNotWhenItIsNotAString(): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['blob', 'code'], 'properties' => [
            'blob' => ['format' => 'binary'],
            'code' => ['type' => 'integer', 'format' => 'binary', 'minimum' => 1, 'maximum' => 9],
        ]]]]]);

        $case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(4))->value;
        $parts = [];
        foreach ($case['body']['parts'] ?? [] as $part) {
            $parts[$part['name']] = [$part['encoding'], $part['contentType']];
        }

        Assert::same($parts, ['blob' => ['base64', 'application/octet-stream'], 'code' => ['text', 'application/octet-stream']]);
    }

    public function parameterValuesWithNestedObjectsFailClosed(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets' => ['get' => [
                'operationId' => 'pets.list',
                'parameters' => [['name' => 'filter', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'object', 'required' => ['b'], 'properties' => ['b' => ['type' => 'string']]]]]]],
                'responses' => ['200' => []],
            ]]],
        ]);

        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation for operation "pets.list", query parameter "filter": Parameter values must be scalar, arrays, or objects with scalar properties');

        (new RequestCaseArbitrary())->forOperation($contract->operation('pets.list'));
    }

    public function multipartWithoutPropertiesProducesAnEmptyPartListWhenOptional(): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: ['content' => ['multipart/form-data' => ['schema' => ['type' => 'object']]]]);

        $case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(2))->value;

        Assert::same($case['body']['parts'] ?? null, []);
        Assert::same($case['body']['encoding'] ?? null, 'multipart');
    }

    /**
     * A required multipart body with no property to send can only be empty,
     * and an entity with no parts is not one (#185).
     */
    public function aRequiredMultipartBodyWithoutPropertiesIsRefused(): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: ['required' => true, 'content' => ['multipart/form-data' => ['schema' => ['type' => 'object']]]]);

        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation for operation "op", request body "multipart/form-data": a required multipart body needs at least one property it can send');

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    /**
     * A required array property means at least one part. An empty array became
     * zero parts, and a multipart entity with no parts is not one: RFC 2046
     * §5.1.1 requires at least one, and the contract rejects the payload this
     * generator had just called valid. Form bodies already forced a required
     * container non-empty; multipart did not.
     */
    public function generatesARequiredMultipartArrayNonEmpty(): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: [
            'required' => true,
            'content' => ['multipart/form-data' => ['schema' => [
                'type' => 'object',
                'required' => ['tags'],
                'properties' => ['tags' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string', 'maxLength' => 4]]],
            ]]],
        ]);
        $cases = (new RequestCaseArbitrary())->forOperation($operation);
        $random = new Random(20260905);

        for ($draw = 0; $draw < 80; ++$draw) {
            $parts = $cases->generate($random)->value['body']['parts'] ?? null;
            Assert::true(is_array($parts) && $parts !== []);
        }
    }

    /**
     * A body declaring two supported media types used to be generated through
     * whichever came first, so the other was declared and never sent. Both have
     * to appear across a run, which is also what pins the weights: a branch
     * that can never be chosen is not a choice.
     */
    public function generatesEveryDeclaredMediaType(): void
    {
        $schema = ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'maxLength' => 4]]];
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: [
            'required' => true,
            'content' => [
                'application/json' => ['schema' => $schema],
                'application/x-www-form-urlencoded' => ['schema' => $schema],
            ],
        ]);
        $cases = (new RequestCaseArbitrary())->forOperation($operation);
        $random = new Random(20260905);
        $seen = [];

        for ($draw = 0; $draw < 120; ++$draw) {
            $body = $cases->generate($random)->value['body'] ?? null;
            Assert::true(is_array($body));
            $seen[(string) ($body['mediaType'] ?? '')] = true;
        }

        Assert::true(isset($seen['application/json']));
        Assert::true(isset($seen['application/x-www-form-urlencoded']));
        Assert::same(count($seen), 2);
    }

    /**
     * A multipart body beside a JSON one is chosen too — it carries parts
     * rather than a value, so it is the encoding a naive choice drops.
     */
    public function generatesAMultipartAlternativeBesideJson(): void
    {
        $operation = new Operation(key: 'op', operationId: 'op', method: 'POST', path: '/op', requestBody: [
            'required' => true,
            'content' => [
                'application/json' => ['schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'maxLength' => 3]]]],
                'multipart/form-data' => ['schema' => [
                    'type' => 'object',
                    'required' => ['a'],
                    'properties' => ['a' => ['type' => 'string', 'maxLength' => 3]],
                ]],
            ],
        ]);
        $cases = (new RequestCaseArbitrary())->forOperation($operation);
        $random = new Random(11);
        $encodings = [];

        for ($draw = 0; $draw < 120; ++$draw) {
            $encodings[(string) ($cases->generate($random)->value['body']['encoding'] ?? '')] = true;
        }

        Assert::true(isset($encodings['json']));
        Assert::true(isset($encodings['multipart']));
    }
}
