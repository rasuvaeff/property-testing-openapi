<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\Credentials;
use Rasuvaeff\PropertyTesting\OpenApi\DocumentExamples;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ParameterTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\QueryStringTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\TextWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;
use Rasuvaeff\PropertyTesting\OpenApi\RedactionPolicy;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\RequestReproducer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

/**
 * The `in: querystring` parameter of OAS 3.2 through every phase. The verdict
 * on a generated request is always the contract's.
 */
#[Test]
#[Covers(QueryStrings::class)]
#[Covers(QueryStringTargets::class)]
#[Covers(ParameterTargets::class)]
#[Covers(TextWitness::class)]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(MultipartWriter::class)]
#[Covers(RequestReproducer::class)]
#[Covers(DocumentExamples::class)]
#[Covers(ContractSuite::class)]
final class QueryStringTest
{
    private const string FORM = 'application/x-www-form-urlencoded';

    private const array CASE = ['operationKey' => 'q.get', 'path' => [], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null];

    #[DataProvider('validProvider')]
    public function aGeneratedValueIsAcceptedAndNeverEmpty(string $mediaType, array $schema): void
    {
        $contract = $this->contract($mediaType, ['schema' => $schema]);
        $operation = $contract->operation('q.get');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);

        for ($seed = 1; $seed <= 60; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $request = $this->request($operation, $case);

            Assert::same($case['querystring']['name'], 'q');
            Assert::same($case['querystring']['mediaType'], $mediaType);
            Assert::true($request->getUri()->getQuery() !== '');
            Assert::same($contract->validateRequest($request)->violations, []);
            // A corpus stores the case as JSON; the copy sends the same query.
            $stored = json_decode(json_encode($case, JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR);
            Assert::same($this->request($operation, $stored)->getUri()->getQuery(), $request->getUri()->getQuery());
        }
    }

    public static function validProvider(): iterable
    {
        yield 'form whose members may all be empty lists' => [self::FORM, ['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => ['type' => 'string']], 'b' => ['type' => 'array', 'items' => ['type' => 'integer']]]]];
        yield 'form with a read-only member' => [self::FORM, ['type' => 'object', 'required' => ['id', 'n'], 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'n' => ['type' => 'number']]]];
        yield 'json object that may be empty' => ['application/json', ['type' => 'object', 'properties' => ['a' => ['type' => 'boolean']]]];
        yield 'json null or list' => ['application/json', ['type' => ['array', 'null'], 'items' => ['type' => 'integer']]];
        yield 'structured json suffix' => ['application/vnd.api+json', ['type' => 'string']];
        yield 'form with a list of anything' => [self::FORM, ['type' => 'object', 'required' => ['l'], 'properties' => ['l' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1]]]];
        yield 'text' => ['text/plain', ['type' => 'string']];
        yield 'another text type' => ['application/jsonpath', ['type' => 'string', 'maxLength' => 5]];
        yield 'json without a constraint' => ['application/json', []];
    }

    /** The application reads the form the case recorded. */
    public function theApplicationReceivesTheRecordedForm(): void
    {
        $operation = $this->contract(self::FORM, ['schema' => ['type' => 'object', 'required' => ['a'], 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string']]]])->operation('q.get');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        $factory = new Psr17Factory();
        $handler = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $seen = null;

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->seen = $request;

                return new Response(204);
            }
        };
        for ($seed = 1; $seed <= 40; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            (new Psr15Transport($handler, $factory))->send($this->request($operation, $case));

            Assert::same($handler->seen?->getQueryParams(), $case['querystring']['value']);
        }
    }

    public function anOptionalParameterIsSentAndLeftOut(): void
    {
        $operation = $this->contract('text/plain', ['schema' => ['type' => 'string']], required: false)->operation('q.get');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        $seen = [];
        for ($seed = 1; $seed <= 40; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            $seen[array_key_exists('querystring', $case) ? 'sent' : 'left out'] = true;
        }
        ksort($seen);

        Assert::same(array_keys($seen), ['left out', 'sent']);
    }

    public function anOperationWithoutOneCarriesNoKey(): void
    {
        $operation = Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/q' => ['get' => ['operationId' => 'q.get', 'responses' => ['204' => []]]]]])->operation('q.get');

        Assert::same((new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(1))->value, self::CASE);
        Assert::null((new QueryStrings())->present($operation));
    }

    /** @param list<string> $kinds */
    #[DataProvider('negativeProvider')]
    public function everyConstructibleMisuseIsRejectedThere(string $mediaType, array $schema, array $kinds, bool $required): void
    {
        $contract = $this->contract($mediaType, ['schema' => $schema], $required);
        $operation = $contract->operation('q.get');
        $categories = (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation);

        Assert::same(array_keys($categories), $kinds);
        foreach ($categories as $kind => $category) {
            for ($seed = 1; $seed <= 15; ++$seed) {
                $case = $category->generate(new Random($seed))->value;
                $violations = $contract->validateRequest($this->request($operation, $case))->violations;

                Assert::same($case['misuse']['kind'], $kind);
                Assert::same($case['misuse']['location'], 'querystring');
                Assert::same(array_map(static fn($violation): string => $violation->location, $violations), ['querystring']);
                Assert::same($violations[0]->code === 'request.parameter.missing', $kind === 'missing-required');
            }
        }
    }

    public static function negativeProvider(): iterable
    {
        $members = [
            'type' => 'object',
            'required' => ['k'],
            'properties' => [
                'k' => ['type' => 'string', 'enum' => ['a', 'b']],
                'c' => ['type' => 'string', 'const' => 'x'],
                'n' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                's' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 4],
                'd' => ['type' => 'string', 'format' => 'date'],
                'p' => ['type' => 'string', 'pattern' => '^[a-z]+$'],
                'l' => ['type' => 'array', 'items' => ['type' => 'string']],
                'o' => ['type' => 'object', 'properties' => ['z' => ['type' => 'string']]],
            ],
        ];
        $all = ['type', 'enum', 'const', 'boundary', 'length', 'format', 'pattern'];
        yield 'form' => [self::FORM, $members, ['missing-required', ...$all], true];
        yield 'optional form' => [self::FORM, $members, $all, false];
        yield 'json' => ['application/json', $members, ['missing-required', ...$all, 'json-syntax'], true];
        yield 'optional json' => ['application/json', $members, [...$all, 'json-syntax'], false];
        yield 'closed json' => ['application/json', ['type' => 'object', 'additionalProperties' => false, 'properties' => ['s' => ['type' => 'string']]], ['type', 'additional-properties', 'json-syntax'], false];
        yield 'closed form' => [self::FORM, ['type' => 'object', 'additionalProperties' => false, 'properties' => ['s' => ['type' => 'string', 'minLength' => 1]]], ['additional-properties'], false];
        yield 'closed form with members named by a pattern' => [self::FORM, ['type' => 'object', 'required' => ['s'], 'additionalProperties' => false, 'patternProperties' => ['^_' => ['type' => 'string']], 'properties' => ['s' => ['type' => 'string', 'enum' => ['x']]]], ['enum'], false];
        yield 'json scalar' => ['application/json', ['type' => 'integer', 'maximum' => 3], ['type', 'boundary', 'json-syntax'], false];
        yield 'nullable json object' => ['application/json', ['type' => ['object', 'null'], 'properties' => ['n' => ['type' => 'integer']]], ['type', 'json-syntax'], false];
        yield 'text' => ['text/plain', ['type' => 'string', 'minLength' => 2], ['length'], false];
        yield 'text whose empty value breaks the pattern too' => ['text/plain', ['type' => 'string', 'pattern' => '^[a-z]+$'], ['pattern'], false];
        // The only value shorter than one character is no query at all.
        yield 'text with nothing to break' => ['text/plain', ['type' => 'string', 'minLength' => 1], [], false];
    }

    public function theUndeclaredMemberAndTheBrokenTextAreReported(): void
    {
        $schema = ['type' => 'object', 'additionalProperties' => false, 'properties' => ['s' => ['type' => 'string', 'enum' => ['x']]]];
        $negative = new NegativeRequestCaseArbitrary();
        $operation = $this->contract('application/json', ['schema' => $schema], required: false)->operation('q.get');
        $extra = $negative->additionalPropertyForOperation($operation)->generate(new Random(2))->value;
        $broken = $negative->malformedJsonForOperation($operation)->generate(new Random(2))->value;

        Assert::true($extra['querystring']['value']['__openapi_extra_property__']);
        Assert::same($extra['misuse'], ['kind' => 'additional-properties', 'location' => 'querystring', 'name' => '__openapi_extra_property__']);
        Assert::same($broken['querystring'], ['name' => 'q', 'mediaType' => 'application/json', 'encoding' => 'raw', 'value' => '{"malformed":']);
        Assert::same($broken['misuse'], ['kind' => 'json-syntax', 'location' => 'querystring', 'name' => 'q']);
        Assert::same(array_slice($negative->coverageForOperation($operation)['covered'], 1), [
            ['kind' => 'additional-properties', 'location' => 'querystring', 'name' => '__openapi_extra_property__'],
            ['kind' => 'json-syntax', 'location' => 'querystring', 'name' => 'q'],
        ]);
        $form = $this->contract(self::FORM, ['schema' => $schema], required: false)->operation('q.get');
        Assert::same($negative->additionalPropertyForOperation($form)->generate(new Random(2))->value['querystring']['value']['__openapi_extra_property__'], 'true');
    }

    /** The body takes a misuse of either kind when it can. */
    public function aBodyGoesBeforeTheQueryString(): void
    {
        $content = ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => false]]];
        $operation = Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/q' => ['post' => [
            'operationId' => 'q.post',
            'parameters' => [['name' => 'q', 'in' => 'querystring', 'content' => $content]],
            'requestBody' => ['content' => $content],
            'responses' => ['204' => []],
        ]]]])->operation('q.post');
        $negative = new NegativeRequestCaseArbitrary();

        Assert::same($negative->additionalPropertyForOperation($operation)->generate(new Random(1))->value['misuse']['location'], 'body');
        Assert::same($negative->malformedJsonForOperation($operation)->generate(new Random(1))->value['misuse']['location'], 'body');
        Assert::same(array_column($negative->coverageForOperation($operation)['covered'], 'location', 'kind')['json-syntax'], 'body');
    }

    public function aMisuseNamesTheMemberOrTheWholeParameter(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        $form = $this->contract(self::FORM, ['schema' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer'], 'm' => ['type' => 'number'], 'ro' => ['type' => 'integer', 'readOnly' => true]]]])->operation('q.get');
        $json = $this->contract('application/json', ['schema' => ['type' => 'integer']])->operation('q.get');
        $covered = static fn(Operation $operation): array => array_values(array_filter(
            $negative->coverageForOperation($operation)['covered'],
            static fn(array $entry): bool => $entry['location'] === 'querystring',
        ));

        Assert::same($covered($form), [
            ['kind' => 'missing-required', 'location' => 'querystring', 'name' => 'q'],
            ['kind' => 'type', 'location' => 'querystring', 'name' => 'n'],
            ['kind' => 'type', 'location' => 'querystring', 'name' => 'm'],
        ]);
        Assert::same($covered($json), [
            ['kind' => 'missing-required', 'location' => 'querystring', 'name' => 'q'],
            ['kind' => 'type', 'location' => 'querystring', 'name' => 'q'],
            ['kind' => 'json-syntax', 'location' => 'querystring', 'name' => 'q'],
        ]);
    }

    /** Neither a member that cannot be a target nor the querystring itself ends the search. */
    public function targetsAreCollectedAcrossMembersAndParameters(): void
    {
        $schema = ['type' => 'object', 'properties' => [
            'list' => ['type' => 'array', 'items' => ['type' => 'string'], 'enum' => [['a']]],
            'n' => ['type' => 'integer', 'enum' => [1, 2]],
        ]];
        $header = static fn(string $name): array => ['name' => $name, 'in' => 'header', 'schema' => ['type' => 'integer', 'enum' => [1, 2]]];
        $operation = Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/q' => ['get' => [
            'operationId' => 'q.get',
            'parameters' => [
                $header('X-Before'),
                ['name' => 'q', 'in' => 'querystring', 'content' => [self::FORM => ['schema' => $schema]]],
                $header('X-After'),
            ],
            'responses' => ['204' => []],
        ]]]])->operation('q.get');
        $enums = [];
        foreach ((new NegativeRequestCaseArbitrary())->coverageForOperation($operation)['covered'] as $entry) {
            if ($entry['kind'] === 'enum') {
                $enums[] = $entry['name'];
            }
        }

        Assert::same($enums, ['X-Before', 'n', 'X-After']);
    }

    public function aBrokenJsonMemberLeavesTheOthers(): void
    {
        $operation = $this->contract('application/json', ['schema' => [
            'type' => 'object',
            'required' => ['k', 'n'],
            'additionalProperties' => false,
            'properties' => ['k' => ['const' => 'kept'], 'n' => ['type' => 'integer', 'maximum' => 3]],
        ]])->operation('q.get');
        $case = (new NegativeRequestCaseArbitrary())->boundaryMismatchForOperation($operation)->generate(new Random(1))->value;

        Assert::same($case['querystring']['value'], ['k' => 'kept', 'n' => 4]);
    }

    public function anUnsupportedFormatOfAMemberIsNamed(): void
    {
        $operation = $this->contract(self::FORM, ['schema' => ['type' => 'object', 'properties' => ['u' => ['type' => 'string', 'format' => 'iri']]]])->operation('q.get');

        Expect::exception(UnsupportedGeneration::class)->withMessageContaining('no witness is held for format "iri"');

        (new NegativeRequestCaseArbitrary())->formatMismatchForOperation($operation);
    }

    #[DataProvider('refusedProvider')]
    public function aSchemaNothingCanBeSentForIsRefusedByName(string $mediaType, array|bool $schema, string $message): void
    {
        $operation = new Operation(key: 'q.get', operationId: 'q.get', method: 'GET', path: '/q', parameters: [[
            'name' => 'q', 'in' => 'querystring', 'required' => false, 'style' => 'form', 'explode' => true, 'allowReserved' => false,
            'schema' => is_array($schema) ? $schema : [], 'content' => [$mediaType => ['schema' => $schema]], 'specPointer' => '/x',
        ]]);

        Expect::exception(UnsupportedGeneration::class)
            ->withMessageContaining('querystring parameter "q"')
            ->withMessageContaining($message);

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    public static function refusedProvider(): iterable
    {
        yield 'false schema' => ['application/json', false, 'the false schema admits no value'];
        yield 'form that is always empty' => [self::FORM, ['type' => 'object', 'properties' => ['a' => ['type' => 'object']]], 'no value of the form is a non-empty query string'];
        yield 'numeric member name' => [self::FORM, ['type' => 'object', 'properties' => ['12' => ['type' => 'string']]], 'form member "12" has a numeric name'];
        yield 'text under a number schema' => ['text/plain', ['type' => 'integer'], 'must be a string schema'];
    }

    public function aParameterWithoutContentIsRefused(): void
    {
        $operation = new Operation(key: 'q.get', operationId: 'q.get', method: 'GET', path: '/q', parameters: [[
            'name' => 'q', 'in' => 'querystring', 'required' => false, 'style' => 'form', 'explode' => true, 'allowReserved' => false, 'schema' => [], 'specPointer' => '/x',
        ]]);

        Expect::exception(UnsupportedGeneration::class)->withMessageContaining('Querystring parameter "q" declares no content');

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    #[DataProvider('wireProvider')]
    public function writesTheQueryAsItsMediaTypeSpellsIt(string $mediaType, array $definition, string $encoding, mixed $value, string $expected): void
    {
        $operation = $this->contract($mediaType, $definition)->operation('q.get');

        Assert::same($this->request($operation, $this->case($mediaType, $encoding, $value))->getUri()->getQuery(), $expected);
    }

    public static function wireProvider(): iterable
    {
        $list = ['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => ['type' => 'string']], 'b' => ['type' => 'string']]];
        yield 'form' => [self::FORM, ['schema' => $list], 'form', ['a' => ['x y', 'z&'], 'b' => '+'], 'a=x%20y&a=z%26&b=%2B'];
        yield 'form with a joined list' => [self::FORM, ['schema' => $list, 'encoding' => ['a' => ['explode' => false]]], 'form', ['a' => ['x', 'y,']], 'a=x,y%2C'];
        yield 'empty form' => [self::FORM, ['schema' => $list], 'form', [], ''];
        yield 'json keeps an empty object an object' => ['application/json', ['schema' => ['type' => 'object']], 'json', [], '%7B%7D'];
        yield 'json' => ['application/json', ['schema' => ['type' => 'object']], 'json', ['a' => '&= '], '%7B%22a%22%3A%22%26%3D%20%22%7D'];
        yield 'text' => ['text/plain', ['schema' => ['type' => 'string']], 'raw', 'a b+c', 'a%20b%2Bc'];
    }

    #[DataProvider('malformedCaseProvider')]
    public function aCaseTheOperationDoesNotDeclareIsRefused(array $queryString, string $message): void
    {
        $operation = $this->contract(self::FORM, ['schema' => ['type' => 'object']])->operation('q.get');

        Expect::exception(InvalidCase::class)->withMessageContaining($message);

        $this->request($operation, array_replace(self::CASE, ['querystring' => $queryString]));
    }

    public static function malformedCaseProvider(): iterable
    {
        $data = ['name' => 'q', 'mediaType' => self::FORM, 'encoding' => 'form', 'value' => ['a' => 'b']];
        yield 'another name' => [array_replace($data, ['name' => 'x']), 'declares no querystring parameter "x"'];
        yield 'another media type' => [array_replace($data, ['mediaType' => 'text/plain']), 'Querystring media type "text/plain" is not declared'];
        yield 'raw that is no text' => [array_replace($data, ['encoding' => 'raw']), 'Raw querystring value must be a string'];
        yield 'form scalar' => [array_replace($data, ['value' => 'a=b']), 'Form querystring value must be an object'];
        yield 'form list' => [array_replace($data, ['value' => ['a']]), 'Form querystring value must be an object'];
        yield 'no value' => [array_diff_key($data, ['value' => 1]), 'Case "querystring" must carry'];
        yield 'no name' => [array_diff_key($data, ['name' => 1]), 'Case "querystring" must carry'];
        yield 'no media type' => [array_diff_key($data, ['mediaType' => 1]), 'Case "querystring" must carry'];
        yield 'unknown encoding' => [array_replace($data, ['encoding' => 'multipart']), 'Case "querystring" must carry'];
    }

    public function aQueryStringOnAnOperationWithoutOneIsRefused(): void
    {
        $operation = Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/q' => ['get' => ['operationId' => 'q.get', 'responses' => ['204' => []]]]]])->operation('q.get');

        Expect::exception(InvalidCase::class)->withMessage('Operation "q.get" declares no querystring parameter "q"');

        $this->request($operation, $this->case('text/plain', 'raw', 'x'));
    }

    public function queryCredentialsCannotShareTheQueryString(): void
    {
        $operation = $this->contract('text/plain', ['schema' => ['type' => 'string']])->operation('q.get');
        $case = $this->case('text/plain', 'raw', 'x');

        Assert::same($this->request($operation, $case, new Credentials(headers: ['X-Api-Key' => 'k']))->getUri()->getQuery(), 'x');

        Expect::exception(UnsupportedGeneration::class)->withMessage('Query credentials (api_key) cannot be sent beside the querystring parameter "q", which is the whole query string');

        $this->request($operation, $case, new Credentials(query: ['api_key' => 'k']));
    }

    public function examplesComeFromTheMediaTypeAndTheParameter(): void
    {
        $schema = ['type' => 'object', 'properties' => ['a' => ['type' => 'integer'], 'ro' => ['type' => 'string', 'readOnly' => true]]];
        $inside = $this->contract(self::FORM, ['schema' => $schema, 'examples' => [
            'one' => ['dataValue' => ['a' => 1, 'ro' => 'x'], 'serializedValue' => 'a=1'],
            'two' => ['value' => ['a' => 2]],
            'wire' => ['serializedValue' => 'a=3'],
        ]])->operation('q.get');
        $beside = $this->contract('application/json', ['schema' => $schema], extra: ['example' => ['a' => 4]])->operation('q.get');
        $text = $this->contract('text/plain', ['schema' => ['type' => 'string'], 'example' => 'hi'])->operation('q.get');
        $examples = new DocumentExamples();

        Assert::same(array_map(static fn(array $case): mixed => $case['querystring'], $examples->forOperation($inside)), [
            'one' => ['name' => 'q', 'mediaType' => self::FORM, 'encoding' => 'form', 'value' => ['a' => 1]],
            'two' => ['name' => 'q', 'mediaType' => self::FORM, 'encoding' => 'form', 'value' => ['a' => 2]],
        ]);
        Assert::same($examples->forOperation($beside)['example']['querystring'], ['name' => 'q', 'mediaType' => 'application/json', 'encoding' => 'json', 'value' => ['a' => 4]]);
        Assert::same($examples->forOperation($text)['example']['querystring']['value'], 'hi');
    }

    public function dataValueIsAFieldOfOpenApi32Only(): void
    {
        $names = static fn(string $version): array => array_keys((new DocumentExamples())->forOperation(Contract::fromArray(['openapi' => $version, 'paths' => ['/q' => ['get' => [
            'operationId' => 'q.get',
            'parameters' => [['name' => 'n', 'in' => 'query', 'schema' => ['type' => 'integer'], 'examples' => ['a' => ['dataValue' => 1], 'b' => ['value' => 2]]]],
            'responses' => ['204' => []],
        ]]]])->operation('q.get')));

        Assert::same($names('3.2.0'), ['a', 'b']);
        Assert::same($names('3.1.0'), ['b']);
    }

    public function aTextExampleHasToBeText(): void
    {
        $operation = $this->contract('text/plain', ['schema' => ['type' => 'string'], 'example' => 5])->operation('q.get');

        Expect::exception(UnsupportedGeneration::class)->withMessage('Example of parameter "q" must be a string for media type "text/plain"');

        (new DocumentExamples())->forOperation($operation);
    }

    /** @param list<non-empty-string> $names */
    #[DataProvider('redactionProvider')]
    public function thePolicyHidesAMemberOrTheWholeValue(string $mediaType, string $encoding, mixed $value, array $names, mixed $expected): void
    {
        $schema = match ($encoding) {
            'raw' => ['type' => 'string'],
            'form' => ['type' => 'object', 'properties' => ['l' => ['type' => 'array'], 'o' => ['type' => 'object'], 't' => ['type' => 'string'], 'e' => ['type' => 'array']]],
            default => [],
        };
        $operation = $this->contract($mediaType, ['schema' => $schema])->operation('q.get');
        $factory = new Psr17Factory();
        $reproducer = new RequestReproducer(new RequestMaterializer($factory, $factory));
        $policy = new RedactionPolicy(queryParameters: $names);
        $case = $this->case($mediaType, $encoding, $value);

        Assert::same($reproducer->redact($case, $policy), $this->case($mediaType, $encoding, $expected));
        Assert::string($reproducer->curl($operation, $case))->contains('SECRET');
        Assert::false(str_contains($reproducer->curl($operation, $case, $policy), 'SECRET'));
    }

    public static function redactionProvider(): iterable
    {
        $form = ['t' => 'SECRET', 'l' => ['SECRET', 'SECRET'], 'o' => ['x' => 'SECRET'], 'e' => []];
        yield 'form members' => [self::FORM, 'form', $form + ['z' => 'seen'], ['t', 'l', 'o', 'e', 'absent'], ['t' => '[redacted]', 'l' => ['[redacted]'], 'o' => ['x' => '[redacted]'], 'e' => [], 'z' => 'seen']];
        yield 'whole form' => [self::FORM, 'form', $form, ['q'], ['t' => '[redacted]', 'l' => ['[redacted]'], 'o' => ['x' => '[redacted]'], 'e' => []]];
        yield 'json member' => ['application/json', 'json', ['a' => ['b' => ['c' => 'SECRET']], 'n' => 1], ['a'], ['a' => ['b' => '[redacted]'], 'n' => 1]];
        yield 'json scalar' => ['application/json', 'json', 'SECRET', ['q'], '[redacted]'];
        yield 'text' => ['text/plain', 'raw', 'SECRET', ['q'], '[redacted]'];
    }

    public function anotherNameHidesNothingOfAText(): void
    {
        $factory = new Psr17Factory();
        $case = $this->case('text/plain', 'raw', 'x');

        Assert::same((new RequestReproducer(new RequestMaterializer($factory, $factory)))->redact($case, new RedactionPolicy(queryParameters: ['x'])), $case);
    }

    public function queryIsASafeMethodAndAnAdditionalOneIsNot(): void
    {
        $operation = static fn(string $id): array => ['operationId' => $id, 'responses' => ['204' => []]];
        $contract = Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/q' => [
            'query' => $operation('q.query'), 'post' => $operation('q.post'), 'additionalOperations' => ['COPY' => $operation('q.copy')],
        ]]]);
        $factory = new Psr17Factory();

        Assert::same(ContractSuite::fromContract($contract, $factory, $factory)->allSafeOperations()->operationKeys(), ['q.query']);
    }

    /**
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $extra
     */
    private function contract(string $mediaType, array $definition, bool $required = true, array $extra = []): Contract
    {
        return Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/q' => ['get' => [
            'operationId' => 'q.get',
            'parameters' => [['name' => 'q', 'in' => 'querystring', 'required' => $required, 'content' => [$mediaType => $definition], ...$extra]],
            'responses' => ['204' => []],
        ]]]]);
    }

    /** @return array<string, mixed> */
    private function case(string $mediaType, string $encoding, mixed $value): array
    {
        return array_replace(self::CASE, ['querystring' => ['name' => 'q', 'mediaType' => $mediaType, 'encoding' => $encoding, 'value' => $value]]);
    }

    /** @param array<string, mixed> $case */
    private function request(Operation $operation, array $case, ?Credentials $credentials = null): RequestInterface
    {
        $factory = new Psr17Factory();

        return (new RequestMaterializer($factory, $factory))->materialize($operation, $case, $credentials);
    }
}
