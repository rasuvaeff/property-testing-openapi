<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\Violation;
use Rasuvaeff\PropertyTesting\OpenApi\DocumentExamples;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ItemLists;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\BodyTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ItemTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ResponseTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PartHeaders;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PositionalMultipart;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ResponseCaseShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ServerSentEvents;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;
use Rasuvaeff\PropertyTesting\OpenApi\RedactionPolicy;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\RequestReproducer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/** Bodies OAS 3.2 reads item by item: sequences, and multipart by position. */
#[Test]
#[Covers(ListBodies::class)]
#[Covers(SequenceBodies::class)]
#[Covers(SequenceWriter::class)]
#[Covers(ServerSentEvents::class)]
#[Covers(ItemLists::class)]
#[Covers(PositionalMultipart::class)]
#[Covers(PartHeaders::class)]
#[Covers(MultipartBodies::class)]
#[Covers(MultipartWriter::class)]
#[Covers(ItemTargets::class)]
#[Covers(BodyTargets::class)]
#[Covers(ResponseTargets::class)]
#[Covers(CaseShape::class)]
#[Covers(ResponseCaseShape::class)]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(ResponseCaseArbitrary::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(NegativeResponseCaseArbitrary::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(ResponseMaterializer::class)]
#[Covers(RequestReproducer::class)]
#[Covers(DocumentExamples::class)]
final class ItemBodiesTest
{
    private const string LINES = 'application/jsonl';

    private const string EVENTS = 'text/event-stream';

    private const string MIXED = 'multipart/mixed';

    private const array ITEM = ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9], 'o' => ['type' => 'object']]];

    private const int DRAWS = 60;

    #[DataProvider('validProvider')]
    public function everyValidCaseSatisfiesTheContract(string $type, array $media): void
    {
        $contract = self::contract([$type => $media]);
        $operation = $contract->operation('POST /x');
        $requests = (new RequestCaseArbitrary())->forOperation($operation);
        $responses = (new ResponseCaseArbitrary())->forOperation($operation, 200);
        $random = new Random(3);
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $case = $requests->generate($random)->value;
            Assert::same(self::messages($contract->validateRequest(self::request($operation, $case))->violations), [], json_encode($case, JSON_THROW_ON_ERROR));
            $case = $responses->generate($random)->value;
            Assert::same(self::messages($contract->validateResponse('POST /x', self::response($operation, $case))->violations), [], json_encode($case, JSON_THROW_ON_ERROR));
        }
    }

    public static function validProvider(): iterable
    {
        foreach ([self::LINES, 'application/x-ndjson', 'application/ndjson', 'application/json-seq', 'application/geo+json-seq'] as $type) {
            yield $type => [$type, ['itemSchema' => self::ITEM]];
        }
        yield 'any items' => [self::LINES, ['itemSchema' => true]];
        yield 'no schema' => [self::LINES, []];
        yield 'a list schema' => [self::LINES, ['schema' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 3, 'items' => self::ITEM]]];
        yield 'a list schema without a type' => [self::LINES, ['schema' => ['items' => self::ITEM]]];
        yield 'a nullable list schema' => [self::LINES, ['schema' => ['type' => ['array', 'null'], 'items' => self::ITEM]]];
        yield 'both schemas' => [self::LINES, ['schema' => ['minItems' => 2, 'items' => ['type' => 'integer', 'minimum' => 3]], 'itemSchema' => ['type' => 'integer', 'maximum' => 5]]];
        yield 'both schemas with a prefix' => [self::LINES, ['schema' => ['prefixItems' => [['type' => 'integer', 'minimum' => 3]], 'items' => true], 'itemSchema' => ['type' => 'integer', 'maximum' => 5]]];
        yield 'the text of a sequence' => [self::LINES, ['schema' => ['type' => 'string', 'minLength' => 3]]];
        yield 'an item with an owner per direction' => [self::LINES, ['itemSchema' => ['type' => 'object', 'required' => ['id', 'secret'], 'properties' => ['id' => ['type' => 'integer', 'readOnly' => true], 'secret' => ['type' => 'string', 'writeOnly' => true]]]]];

        yield 'events of any kind' => [self::EVENTS, ['itemSchema' => []]];
        yield 'events with every field' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'required' => ['event', 'id', 'retry'], 'properties' => ['event' => ['type' => 'string'], 'id' => ['type' => ['string', 'null']], 'retry' => ['type' => 'number', 'exclusiveMinimum' => -5, 'maximum' => 5]]]]];
        yield 'events of several lines' => [self::EVENTS, ['itemSchema' => ['properties' => ['data' => ['enum' => ["two\nlines", '', "\n", ' padded ']]]]]];
        yield 'events told apart by name' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'required' => ['event'], 'oneOf' => [
            ['required' => ['event'], 'properties' => ['event' => ['const' => 'add'], 'data' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}$']]],
            ['required' => ['event'], 'properties' => ['event' => ['const' => 'drop'], 'data' => ['type' => 'string', 'enum' => ['all']]]],
        ]]]];
        yield 'events with fields nobody sends' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'properties' => ['data' => true, 'other' => ['type' => 'string']]]]];
        yield 'events with data by the additional schema' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'maxLength' => 2]]]];
        yield 'events in a list schema' => [self::EVENTS, ['schema' => ['type' => 'array', 'prefixItems' => [['type' => 'object', 'required' => ['event'], 'properties' => ['event' => ['const' => 'hello']]]], 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'minLength' => 1]]]]]];

        yield 'parts of one schema' => [self::MIXED, ['itemSchema' => ['type' => 'integer', 'minimum' => 3]]];
        yield 'parts of any kind' => [self::MIXED, ['itemSchema' => []]];
        yield 'objects as JSON parts' => [self::MIXED, ['itemSchema' => self::ITEM]];
        yield 'nullable parts travel as JSON' => [self::MIXED, ['itemSchema' => ['type' => ['integer', 'null']]]];
        yield 'text of every scalar type' => [self::MIXED, ['schema' => ['prefixItems' => [['type' => 'boolean'], ['type' => 'number'], ['type' => 'string', 'maxLength' => 5], ['type' => 'string', 'format' => 'binary']], 'items' => false]]];
        yield 'a string that reads as another type' => [self::MIXED, ['itemSchema' => ['type' => 'string', 'enum' => ['1', 'true', 'null']]]];
        yield 'encodings by position' => ['multipart/related', [
            'schema' => ['type' => 'array', 'minItems' => 3, 'prefixItems' => [['type' => 'string']]],
            'prefixEncoding' => [['contentType' => 'text/html'], ['contentType' => '*/*, application/json', 'headers' => ['X-N' => ['required' => true, 'schema' => ['type' => 'integer', 'minimum' => 5]], 'X-O' => ['schema' => false]]]],
            'itemEncoding' => ['contentType' => 'image/*, image/png'],
        ]];
        yield 'an encoding without a schema' => [self::MIXED, ['itemEncoding' => ['contentType' => 'image/png']]];
    }

    public function resolvesTheDefinitionsOfRecursiveItems(): void
    {
        $node = ['type' => 'object', 'required' => ['id', 'children'], 'properties' => ['id' => ['type' => 'integer'], 'children' => ['type' => 'array', 'maxItems' => 2, 'items' => ['$ref' => '#/components/schemas/Node']]]];
        $reference = ['$ref' => '#/components/schemas/Node'];
        foreach ([[self::LINES, ['itemSchema' => $reference]], [self::LINES, ['schema' => ['type' => 'array', 'items' => $reference], 'itemSchema' => $reference]], [self::MIXED, ['itemSchema' => $reference]]] as [$type, $media]) {
            $contract = self::contract([$type => $media], ['components' => ['schemas' => ['Node' => $node]]]);
            $operation = $contract->operation('POST /x');
            $cases = (new RequestCaseArbitrary())->forOperation($operation);
            $random = new Random(5);
            for ($draw = 0; $draw < 20; ++$draw) {
                Assert::same(self::messages($contract->validateRequest(self::request($operation, $cases->generate($random)->value))->violations), []);
            }
        }
    }

    #[DataProvider('lengthProvider')]
    public function anEmptySequenceIsAResponseAndNeverARequest(string $type, array $item): void
    {
        $operation = self::contract([$type => ['itemSchema' => $item]], required: true)->operation('POST /x');
        $requests = (new RequestCaseArbitrary())->forOperation($operation);
        $responses = (new ResponseCaseArbitrary())->forOperation($operation, 200);
        $random = new Random(1);
        $lengths = ['request' => [], 'response' => []];
        for ($draw = 0; $draw < 300; ++$draw) {
            $lengths['request'][] = count($requests->generate($random)->value['body']['value']);
            $lengths['response'][] = count($responses->generate($random)->value['body']['value']);
        }

        Assert::same(min($lengths['request']), 1);
        Assert::same(min($lengths['response']), 0);
    }

    public static function lengthProvider(): iterable
    {
        yield 'lines' => [self::LINES, ['type' => 'integer']];
        yield 'events' => [self::EVENTS, ['type' => 'object']];
    }

    #[DataProvider('wireProvider')]
    public function writesTheItems(string $type, mixed $value, string $expected): void
    {
        $operation = self::contract([$type => ['itemSchema' => $type === self::EVENTS ? [] : self::ITEM]])->operation('POST /x');
        $body = ['mediaType' => $type, 'encoding' => 'sequence', 'value' => $value];

        $request = self::request($operation, self::requestCase($body));
        Assert::same((string) $request->getBody(), $expected);
        Assert::same($request->getHeaderLine('Content-Type'), $type);
        Assert::same((string) self::response($operation, self::responseCase($body))->getBody(), $expected);
    }

    public static function wireProvider(): iterable
    {
        yield 'lines' => [self::LINES, [['a' => 1, 'o' => []], [], 'x'], "{\"a\":1,\"o\":{}}\n{}\n\"x\"\n"];
        yield 'no lines' => [self::LINES, [], ''];
        yield 'text sequence' => ['application/json-seq', [['a' => 1], 2.5], "\x1E{\"a\":1}\n\x1E2.5\n"];
        yield 'structured text sequence' => ['Application/Geo+JSON-Seq; q=1', [1], "\x1E1\n"];
        yield 'events' => [self::EVENTS, [['data' => "a\nb", 'retry' => 5, 'event' => 'e', 'id' => ''], ['data' => '']], "event: e\nid: \nretry: 5\ndata: a\ndata: b\n\ndata: \n\n"];
    }

    #[DataProvider('unwritableProvider')]
    public function refusesACaseItCannotWrite(string $type, mixed $value, string $message): void
    {
        $operation = self::contract([self::LINES => [], self::EVENTS => []])->operation('POST /x');
        $body = ['mediaType' => $type, 'encoding' => 'sequence', 'value' => $value];

        Assert::same(self::refusal(static fn() => self::request($operation, self::requestCase($body))), [InvalidCase::class, sprintf($message, 'Request')]);
        Assert::same(self::refusal(static fn() => self::response($operation, self::responseCase($body))), [InvalidCase::class, sprintf($message, 'Response')]);
    }

    public static function unwritableProvider(): iterable
    {
        yield 'no list' => [self::LINES, ['a' => 1], 'A sequence body value must be a list of items'];
        yield 'a scalar' => [self::LINES, 'x', 'A sequence body value must be a list of items'];
        yield 'an undeclared type' => ['application/json-seq', [1], '%s body media type "application/json-seq" is not declared'];
        $events = 'An item of an event stream must be an object of "data" and optional "event", "id" and "retry" that an event can carry';
        foreach ([
            'a scalar event' => 'x', 'no data' => ['event' => 'a'], 'data of another type' => ['data' => 1], 'a CR in data' => ['data' => "a\rb"],
            'a line feed in the name' => ['data' => '', 'event' => "a\nb"], 'a null in the id' => ['data' => '', 'id' => "a\0"], 'a CR in the id' => ['data' => '', 'id' => "a\r"],
            'a negative retry' => ['data' => '', 'retry' => -1], 'a textual retry' => ['data' => '', 'retry' => '5'], 'an unknown field' => ['data' => '', 'x' => 'y'],
        ] as $name => $event) {
            yield $name => [self::EVENTS, [['data' => 'fine'], $event], $events];
        }
    }

    #[DataProvider('refusedProvider')]
    public function refusesWhatItCannotGenerate(string $type, array $media, string $message, bool $isRequestOnly = false): void
    {
        $operation = self::contract([$type => $media])->operation('POST /x');

        Assert::same(self::refusal(static fn() => (new RequestCaseArbitrary())->forOperation($operation)), [UnsupportedGeneration::class, sprintf('Unsupported OpenAPI schema generation for operation "POST /x", request body "%s": %s', $type, $message)]);
        if (!$isRequestOnly) {
            Assert::same(self::refusal(static fn() => (new ResponseCaseArbitrary())->forOperation($operation, 200))[0], UnsupportedGeneration::class);
        }
        Assert::same(array_keys((new RequestCaseArbitrary())->skippedMediaTypes($operation)), [$type]);
    }

    public static function refusedProvider(): iterable
    {
        yield 'an object is no list' => [self::LINES, ['schema' => ['type' => 'object']], 'a body read item by item is a list, which its schema does not admit'];
        yield 'an event is no scalar' => [self::EVENTS, ['itemSchema' => ['type' => 'string']], 'an item of an event stream is an object'];
        yield 'an event without data' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['event' => ['type' => 'string']]]], 'an event always has "data", which the schema of the item does not admit'];
        yield 'an unknown required field' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'required' => ['user']]], 'an event has no field "user", which the schema of the item requires'];
        yield 'an unknown required field of a branch' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'anyOf' => [['required' => ['user']], ['required' => ['event']]]]], 'an event has no field "user", which the schema of the item requires'];
        yield 'numeric data' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'integer']]]], 'the field "data" of an event is read as a string'];
        yield 'a textual retry' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'properties' => ['retry' => ['type' => 'string']]]], 'the field "retry" of an event is read as an integer'];
        yield 'data no event carries' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'string', 'const' => "a\rb"]]]], 'no event its schema admits can be written to an event stream'];
        yield 'a false event' => [self::EVENTS, ['schema' => ['prefixItems' => [false]]], 'the false schema admits no event'];
        yield 'too few parts' => [self::MIXED, ['schema' => ['type' => 'array', 'maxItems' => 0]], 'a multipart body read by position has at least 1 item(s), and its schema admits no list that long'];
        yield 'more parts than the prefix' => [self::MIXED, ['schema' => ['minItems' => 2, 'prefixItems' => [['type' => 'string']], 'items' => false]], 'a multipart body read by position has at least 2 item(s), and its schema admits no list that long'];
        yield 'a list keyword' => [self::MIXED, ['schema' => ['type' => 'array', 'uniqueItems' => true]], '"uniqueItems" of a multipart body read by position is not supported'];
        yield 'a false part' => [self::MIXED, ['schema' => ['prefixItems' => [false]]], 'multipart part 0 has the false schema, which admits no value'];
        yield 'an object as text' => [self::MIXED, ['itemSchema' => ['type' => 'object'], 'itemEncoding' => ['contentType' => 'text/plain']], 'multipart part 0 is sent as "text/plain", so its schema must have one scalar type'];
        yield 'a wildcard alone' => [self::MIXED, ['itemSchema' => [], 'itemEncoding' => ['contentType' => 'image/*']], 'multipart part 0 declares content type "image/*", which names no media type in full'];
        yield 'a false header' => [self::MIXED, ['itemSchema' => [], 'itemEncoding' => ['headers' => ['X-A' => ['required' => true, 'schema' => false]]]], 'multipart property "0" requires header "X-A", whose false schema admits no value'];
    }

    public function aRefusedSequenceIsSkippedBesideAnotherBody(): void
    {
        $content = ['application/json' => ['schema' => ['type' => 'integer']], self::EVENTS => ['itemSchema' => ['type' => 'string']], self::LINES => ['itemSchema' => ['type' => 'integer']]];
        $operation = self::contract($content, required: true)->operation('POST /x');
        $random = new Random(2);
        $seen = [];
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $seen[(new RequestCaseArbitrary())->forOperation($operation)->generate($random)->value['body']['mediaType']] = true;
            $seen['response ' . (new ResponseCaseArbitrary())->forOperation($operation, 200)->generate($random)->value['body']['mediaType']] = true;
        }
        ksort($seen);

        Assert::same(array_keys($seen), ['application/json', self::LINES, 'response application/json', 'response ' . self::LINES]);
        Assert::same((new RequestCaseArbitrary())->skippedMediaTypes($operation), [self::EVENTS => 'Unsupported OpenAPI schema generation: an item of an event stream is an object']);
    }

    public function anOlderDocumentIsGeneratedAsBefore(): void
    {
        $contract = self::contract(['application/json' => ['schema' => ['type' => 'integer']], self::LINES => ['schema' => ['type' => 'array']]], version: '3.1.0');
        $operation = $contract->operation('POST /x');

        Assert::same((new RequestCaseArbitrary())->skippedMediaTypes($operation), [self::LINES => 'media type is not generated']);
        $multipart = self::contract([self::MIXED => ['schema' => ['type' => 'array']]], version: '3.1.0')->operation('POST /x');
        Assert::same(self::refusal(static fn() => (new RequestCaseArbitrary())->forOperation($multipart))[1], 'Unsupported OpenAPI schema generation for operation "POST /x", request body "multipart/mixed": Multipart request body schema must be an object');
    }

    public function partsHaveNoNamesOnTheWire(): void
    {
        $operation = self::contract([self::MIXED => ['itemSchema' => []]])->operation('POST /x');
        $part = ['name' => '0', 'value' => 'YQ==', 'encoding' => 'base64', 'contentType' => 'image/png', 'headers' => ['X-A' => '1']];
        $body = ['mediaType' => self::MIXED, 'encoding' => 'multipart', 'positional' => true, 'boundary' => 'b', 'parts' => [$part]];
        $expected = "--b\r\nContent-Type: image/png\r\nX-A: 1\r\n\r\na\r\n--b--\r\n";

        $response = self::response($operation, self::responseCase($body));
        Assert::same((string) self::request($operation, self::requestCase($body))->getBody(), $expected);
        Assert::same((string) $response->getBody(), $expected);
        Assert::same($response->getHeaderLine('Content-Type'), 'multipart/mixed; boundary=b');
        unset($body['positional']);
        Assert::same((string) self::request($operation, self::requestCase($body))->getBody(), "--b\r\nContent-Disposition: form-data; name=\"0\"; filename=\"0\"\r\nContent-Type: image/png\r\nX-A: 1\r\n\r\na\r\n--b--\r\n");
    }

    /** @param array<string, list<string>> $expected category => the members it is written into */
    #[DataProvider('negativeProvider')]
    public function aBrokenItemIsRefusedWhereItIs(string $type, array $media, array $expected): void
    {
        $contract = self::contract([$type => $media], required: true);
        $operation = $contract->operation('POST /x');
        $negative = (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation);
        $responses = (new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200);
        $undeclared = $responses['undeclared-status'];
        for ($draw = 0, $random = new Random(6); $draw < 10; ++$draw) {
            $result = $contract->validateResponse('POST /x', self::response($operation, $undeclared->generate($random)->value));
            Assert::same($result->violations[0]->code, 'response.status.mismatch');
        }
        unset($negative['missing-required'], $responses['undeclared-status']);
        Assert::same(array_keys($negative), array_map(static fn(string $kind): string => $kind === 'json-syntax' ? $kind : 'body-' . $kind, array_keys($expected)));
        $kinds = array_keys($responses);
        $sorted = array_keys($expected);
        sort($kinds);
        sort($sorted);
        Assert::same($kinds, $sorted);

        $random = new Random(9);
        foreach ($expected as $kind => $members) {
            $seen = [];
            for ($draw = 0; $draw < 30; ++$draw) {
                $case = $negative[$kind === 'json-syntax' ? $kind : 'body-' . $kind]->generate($random)->value;
                $results = [
                    [$case, $contract->validateRequest(self::request($operation, $case))],
                    [$case = $responses[$kind]->generate($random)->value, $contract->validateResponse('POST /x', self::response($operation, $case))],
                ];
                foreach ($results as [$drawn, $result]) {
                    Assert::same($drawn['misuse']['kind'], $kind);
                    $seen[$drawn['misuse']['name']] = true;
                    $path = $kind === 'json-syntax' ? '$' : ($drawn['misuse']['name'] === '$' ? '$[0]' : '$[0].' . $drawn['misuse']['name']);
                    Assert::same(array_values(array_unique(array_map(static fn(Violation $violation): string => $violation->instancePath, $result->violations))), [$path]);
                }
            }
            $names = array_map(strval(...), array_keys($seen));
            sort($names);
            Assert::same($names, $members);
        }
    }

    public static function negativeProvider(): iterable
    {
        $bounded = ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'integer', 'minimum' => 0], 'b' => ['type' => 'string', 'enum' => ['x']]]];

        yield 'members of an item' => [self::LINES, ['itemSchema' => $bounded], ['json-syntax' => ['body'], 'type' => ['a'], 'enum' => ['b'], 'boundary' => ['a']]];
        yield 'a scalar item' => ['application/json-seq', ['schema' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 3]]], ['json-syntax' => ['body'], 'type' => ['$'], 'length' => ['$']]];
        yield 'an item that is a list' => [self::LINES, ['itemSchema' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 2]], ['json-syntax' => ['body'], 'type' => ['$'], 'length' => ['$']]];
        yield 'an event' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'properties' => ['event' => ['type' => 'string', 'const' => 'add'], 'retry' => ['type' => 'integer', 'minimum' => 5], 'data' => ['type' => 'string', 'pattern' => '^[0-9]+$']]]], ['const' => ['event'], 'boundary' => ['retry'], 'pattern' => ['data']]];
        yield 'an item with a prefix before it' => [self::LINES, ['schema' => ['prefixItems' => [['type' => 'integer']], 'items' => $bounded]], ['json-syntax' => ['body']]];
        yield 'a list that stays empty' => [self::LINES, ['itemSchema' => []], ['json-syntax' => ['body']]];
    }

    /** A member the item does not declare, and the media type of the first part. */
    #[DataProvider('firstItemProvider')]
    public function theFirstItemIsBrokenByAMemberOrAPartType(string $mediaType, array $definition, ?string $category, ?string $name): void
    {
        $contract = self::contract([$mediaType => $definition], required: true);
        $operation = $contract->operation('POST /x');
        $categories = array_intersect_key((new NegativeRequestCaseArbitrary())->categoriesForOperation($operation), ['additional-properties' => true, 'part-content-type' => true]);
        $factory = new Psr17Factory();

        Assert::same(array_keys($categories), $category === null ? [] : [$category]);
        foreach ($categories as $arbitrary) {
            for ($seed = 1; $seed <= 15; ++$seed) {
                $case = $arbitrary->generate(new Random($seed))->value;
                $violations = $contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $case))->violations;

                Assert::same($case['misuse'], ['kind' => $category, 'location' => 'body', 'name' => $name]);
                Assert::same(array_values(array_unique(array_map(static fn(Violation $violation): string => $violation->location, $violations))), ['body']);
            }
        }
    }

    public static function firstItemProvider(): iterable
    {
        $closed = ['type' => 'object', 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'integer']]];
        $extra = '__openapi_extra_property__';

        yield 'a closed item' => [self::LINES, ['itemSchema' => $closed], 'additional-properties', $extra];
        yield 'a closed item of a list' => ['application/json-seq', ['schema' => ['type' => 'array', 'items' => $closed]], 'additional-properties', $extra];
        yield 'an open item' => [self::LINES, ['itemSchema' => ['type' => 'object']], null, null];
        yield 'an item that is no object' => [self::LINES, ['itemSchema' => ['type' => 'integer', 'additionalProperties' => false]], null, null];
        yield 'an item with members named by a pattern' => [self::LINES, ['itemSchema' => $closed + ['patternProperties' => ['^_' => ['type' => 'integer']]]], null, null];
        yield 'an item with a prefix before it' => [self::LINES, ['schema' => ['prefixItems' => [['type' => 'integer']], 'items' => $closed]], null, null];
        yield 'items of a list that stays empty' => [self::LINES, ['schema' => ['type' => 'array', 'maxItems' => 0, 'items' => $closed]], null, null];
        yield 'an event' => [self::EVENTS, ['itemSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['data' => ['type' => 'string']]]], null, null];
        yield 'a part with a declared type' => [self::MIXED, ['itemSchema' => ['type' => 'string'], 'itemEncoding' => ['contentType' => 'text/plain']], 'part-content-type', '0'];
        yield 'a prefix part before the others' => [self::MIXED, ['itemSchema' => ['type' => 'string'], 'prefixEncoding' => [['contentType' => 'text/plain']], 'itemEncoding' => ['contentType' => 'text/csv']], 'part-content-type', '0'];
        yield 'a part without a declared type' => [self::MIXED, ['itemSchema' => ['type' => 'string'], 'prefixEncoding' => [[]], 'itemEncoding' => ['contentType' => 'text/csv']], null, null];
        yield 'a part of any type' => [self::MIXED, ['itemSchema' => ['type' => 'string'], 'itemEncoding' => ['contentType' => 'text/*, text/plain']], null, null];
    }

    public function aSequenceNobodyReadsHasNoNegativeCase(): void
    {
        $operation = self::contract([self::LINES => []], required: true)->operation('POST /x');

        Assert::same(array_keys((new NegativeRequestCaseArbitrary())->categoriesForOperation($operation)), ['missing-required']);
        Assert::same(array_keys((new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200)), ['undeclared-status']);
    }

    public function aJsonBodyKeepsTheMisusesBesideASequence(): void
    {
        $content = [self::LINES => ['itemSchema' => self::ITEM], 'application/json' => ['schema' => ['type' => 'object', 'required' => ['z'], 'properties' => ['z' => ['type' => 'integer']]]]];
        $operation = self::contract($content, required: true)->operation('POST /x');
        foreach (['body-type', 'json-syntax'] as $category) {
            Assert::same((new NegativeRequestCaseArbitrary())->categoriesForOperation($operation)[$category]->generate(new Random(1))->value['body']['mediaType'], 'application/json');
        }
        $responses = (new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200);
        Assert::same($responses['type']->generate(new Random(1))->value['misuse']['name'], 'z');
        Assert::same($responses['json-syntax']->generate(new Random(1))->value['body']['mediaType'], 'application/json');
    }

    public function everyMisuseOfAMixedBodyIsBuiltAndRefused(): void
    {
        $object = ['type' => 'object', 'required' => ['z'], 'additionalProperties' => false, 'properties' => ['z' => ['type' => 'integer', 'minimum' => 1]]];
        foreach ([
            'JSON first' => ['application/json' => ['schema' => $object], self::LINES => ['itemSchema' => self::ITEM], self::MIXED => ['itemSchema' => ['type' => 'integer']]],
            'a sequence first' => [self::EVENTS => ['itemSchema' => ['properties' => ['event' => ['type' => 'string', 'enum' => ['x']]]]], self::MIXED => ['itemSchema' => ['type' => 'integer']], 'text/plain' => ['schema' => ['type' => 'string']]],
            'a refused sequence' => [self::EVENTS => ['itemSchema' => ['type' => 'object', 'required' => ['user'], 'properties' => ['event' => ['type' => 'string', 'enum' => ['x']]]]], 'text/plain' => ['schema' => ['type' => 'string']]],
            'a refused sequence before another' => [self::EVENTS => ['itemSchema' => ['type' => 'object', 'required' => ['user'], 'properties' => ['event' => ['type' => 'string', 'enum' => ['x']]]]], self::LINES => ['itemSchema' => self::ITEM]],
            'a form' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'required' => ['f'], 'properties' => ['f' => ['type' => 'string']]], 'encoding' => ['f' => ['contentType' => 'text/plain']]], self::LINES => ['itemSchema' => self::ITEM]],
        ] as $name => $content) {
            $contract = self::contract($content, required: true);
            $operation = $contract->operation('POST /x');
            $random = new Random(12);
            foreach ((new NegativeRequestCaseArbitrary())->categoriesForOperation($operation) as $category => $cases) {
                for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                    Assert::false($contract->validateRequest(self::request($operation, $cases->generate($random)->value))->isValid(), $name . ' ' . $category);
                }
            }
            foreach ((new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200) as $category => $cases) {
                for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                    Assert::false($contract->validateResponse('POST /x', self::response($operation, $cases->generate($random)->value))->isValid(), $name . ' ' . $category);
                }
            }
        }
    }

    public function aMisuseSkipsASequenceNoCaseCarries(): void
    {
        $refused = ['itemSchema' => ['type' => 'object', 'required' => ['user'], 'properties' => ['event' => ['type' => 'string', 'enum' => ['x']]]]];
        $operation = self::contract([self::EVENTS => $refused, 'text/plain' => ['schema' => ['type' => 'string']]], required: true)->operation('POST /x');
        Assert::false(array_key_exists('body-enum', (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation)));
        Assert::false(array_key_exists('enum', (new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200)));

        $operation = self::contract([self::EVENTS => $refused, self::LINES => ['itemSchema' => self::ITEM]], required: true)->operation('POST /x');
        Assert::same((new NegativeRequestCaseArbitrary())->categoriesForOperation($operation)['body-type']->generate(new Random(1))->value['body']['mediaType'], self::LINES);
    }

    public function anUndeclaredStatusTakesTheBodyOfARangeResponse(): void
    {
        $contract = Contract::fromArray(['openapi' => '3.2.0', 'paths' => ['/x' => ['get' => ['responses' => [
            '200' => ['content' => ['application/json' => ['schema' => ['type' => 'integer']]]],
            '2XX' => ['content' => [self::LINES => ['itemSchema' => self::ITEM]]],
        ]]]]]);
        $operation = $contract->operation('GET /x');
        $cases = (new NegativeResponseCaseArbitrary())->undeclaredStatusForOperation($operation, 201);
        $random = new Random(1);
        for ($draw = 0; $draw < 10; ++$draw) {
            $case = $cases->generate($random)->value;
            Assert::false($contract->validateResponse('GET /x', self::response($operation, $case))->isValid());
        }
    }

    public function drawsTheEventsOfAReferencedSchema(): void
    {
        $event = ['type' => 'object', 'required' => ['event'], 'properties' => ['event' => ['type' => 'string'], 'data' => ['type' => 'string', 'maxLength' => 9]]];
        $reference = ['$ref' => '#/components/schemas/Event'];
        foreach ([
            $reference,
            $reference + ['required' => ['id'], 'oneOf' => [['properties' => ['event' => ['const' => 'add']]], ['properties' => ['event' => ['const' => 'drop']]]]],
        ] as $schema) {
            $contract = self::contract([self::EVENTS => ['itemSchema' => $schema]], ['components' => ['schemas' => ['Event' => $event]]], required: true);
            $operation = $contract->operation('POST /x');
            $requests = (new RequestCaseArbitrary())->forOperation($operation);
            $responses = (new ResponseCaseArbitrary())->forOperation($operation, 200);
            $random = new Random(8);
            for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                Assert::same(self::messages($contract->validateRequest(self::request($operation, $requests->generate($random)->value))->violations), []);
                Assert::same(self::messages($contract->validateResponse('POST /x', self::response($operation, $responses->generate($random)->value))->violations), []);
            }
        }
    }

    public function theApplicationReadsPositionalPartsItself(): void
    {
        $contract = self::contract([self::MIXED => ['itemSchema' => ['type' => 'integer']]], required: true);
        $operation = $contract->operation('POST /x');
        $request = self::request($operation, (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(3))->value);
        $factory = new Psr17Factory();
        $handler = new class implements \Psr\Http\Server\RequestHandlerInterface {
            public ?\Psr\Http\Message\ServerRequestInterface $seen = null;

            #[\Override]
            public function handle(\Psr\Http\Message\ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                $this->seen = $request;

                return (new Psr17Factory())->createResponse(204);
            }
        };
        (new Psr15Transport($handler, $factory, streams: $factory, uploadedFiles: $factory))->send($request);

        Assert::same($handler->seen?->getUploadedFiles(), []);
        Assert::same((array) $handler->seen?->getParsedBody(), []);
        Assert::same((string) $handler->seen?->getBody(), (string) $request->getBody());
    }

    #[DataProvider('partShapeProvider')]
    public function refusesAPartWithoutItsMembers(mixed $part): void
    {
        $operation = self::contract([self::MIXED => ['itemSchema' => []]])->operation('POST /x');
        $body = ['mediaType' => self::MIXED, 'encoding' => 'multipart', 'positional' => true, 'boundary' => 'b', 'parts' => [$part]];
        $message = 'A multipart part must carry string "name", "value", "encoding" and "contentType" members and a map of "headers"';

        Assert::same(self::refusal(static fn() => self::request($operation, self::requestCase($body))), [InvalidCase::class, $message]);
        Assert::same(self::refusal(static fn() => self::response($operation, self::responseCase($body))), [InvalidCase::class, $message]);
    }

    public static function partShapeProvider(): iterable
    {
        $part = ['name' => '0', 'value' => 'a', 'encoding' => 'text', 'contentType' => 'text/plain', 'headers' => []];
        yield 'nothing' => [[]];
        yield 'text' => ['a'];
        foreach (array_keys($part) as $member) {
            yield 'no ' . $member => [array_diff_key($part, [$member => true])];
        }
    }

    public function anExampleOfNoSequenceContributesNothing(): void
    {
        $json = ['application/json' => ['schema' => ['type' => 'integer'], 'example' => 5]];
        foreach ([
            'one item' => ['itemSchema' => ['type' => 'object'], 'example' => ['a' => 1]],
            'a named item' => ['itemSchema' => ['type' => 'integer'], 'examples' => ['one' => ['value' => 3]]],
            'no list' => ['schema' => ['type' => 'object'], 'example' => [1]],
        ] as $media) {
            $cases = (new DocumentExamples())->forOperation(self::contract([self::LINES => $media] + $json, required: true)->operation('POST /x'));

            Assert::same(array_map(static fn(array $case): mixed => $case['body']['value'], $cases), ['example' => 5]);
            Assert::same((new DocumentExamples())->forOperation(self::contract([self::LINES => $media, 'application/json' => ['schema' => []]], required: true)->operation('POST /x')), []);
        }
    }

    public function sendsSetCookieLineByLine(): void
    {
        $header = ['required' => true, 'schema' => ['type' => 'array', 'minItems' => 2, 'items' => ['type' => 'string', 'pattern' => '^[a-c]=[0-9]$']]];
        foreach (['3.2.0' => 2, '3.1.0' => 1] as $version => $lines) {
            $contract = Contract::fromArray(['openapi' => $version, 'paths' => ['/x' => ['get' => ['responses' => ['200' => ['headers' => ['Set-Cookie' => $header, 'X-List' => $header]]]]]]]);
            $operation = $contract->operation('GET /x');
            $case = ['operationKey' => 'GET /x', 'status' => 200, 'headers' => ['Set-Cookie' => ['a=1', 'b=2'], 'X-List' => ['a=1', 'b=2']], 'body' => null, 'misuse' => null];
            $response = self::response($operation, $case);

            Assert::same(count($response->getHeader('Set-Cookie')), $lines);
            Assert::same($response->getHeader('X-List'), ['a=1,b=2']);
            Assert::same(self::messages($contract->validateResponse('GET /x', $response)->violations), []);
            $drawn = (new ResponseCaseArbitrary())->forOperation($operation, 200)->generate(new Random(4))->value;
            Assert::same(self::messages($contract->validateResponse('GET /x', self::response($operation, $drawn))->violations), []);
        }
    }

    public function anExampleOfASequenceIsACase(): void
    {
        $items = [['a' => 1, 'id' => 5], ['a' => 2]];
        $media = ['itemSchema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'integer'], 'id' => ['type' => 'integer', 'readOnly' => true]]], 'examples' => [
            'items' => ['dataValue' => $items],
            'text' => ['value' => "{\"a\":3}\n"],
            'wire' => ['serializedValue' => 'x'],
        ]];
        $contract = self::contract([self::LINES => $media]);
        $operation = $contract->operation('POST /x');
        $cases = (new DocumentExamples())->forOperation($operation);

        Assert::same(array_map(static fn(array $case): string => (string) self::request($operation, $case)->getBody(), $cases), ['items' => "{\"a\":1}\n{\"a\":2}\n", 'text' => "{\"a\":3}\n"]);
    }

    public function hidesAMemberOfEveryItem(): void
    {
        $operation = self::contract([self::LINES => ['itemSchema' => ['type' => 'object']]])->operation('POST /x');
        $case = self::requestCase(['mediaType' => self::LINES, 'encoding' => 'sequence', 'value' => [['token' => 'secret-1', 'n' => 1], 'plain', ['token' => 'secret-2']]]);
        $factory = new Psr17Factory();
        $command = (new RequestReproducer(new RequestMaterializer($factory, $factory)))->curl($operation, $case, new RedactionPolicy(bodyPaths: ['token']));

        Assert::false(str_contains($command, 'secret-'));
        Assert::true(str_contains($command, 'plain'));
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extra
     */
    private static function contract(array $content, array $extra = [], string $version = '3.2.0', bool $required = false): Contract
    {
        return Contract::fromArray(['openapi' => $version, 'paths' => ['/x' => ['post' => ['requestBody' => ['required' => $required, 'content' => $content], 'responses' => ['200' => ['content' => $content]]]]]] + $extra);
    }

    /** @param array<string, mixed> $case */
    private static function request(Operation $operation, array $case): \Psr\Http\Message\RequestInterface
    {
        $factory = new Psr17Factory();

        return (new RequestMaterializer($factory, $factory))->materialize($operation, $case);
    }

    /** @param array<string, mixed> $case */
    private static function response(Operation $operation, array $case): \Psr\Http\Message\ResponseInterface
    {
        $factory = new Psr17Factory();

        return (new ResponseMaterializer($factory, $factory))->materialize($operation, $case);
    }

    /** @param array<string, mixed> $body */
    private static function requestCase(array $body): array
    {
        return ['operationKey' => 'POST /x', 'path' => [], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => $body, 'misuse' => null];
    }

    /** @param array<string, mixed> $body */
    private static function responseCase(array $body): array
    {
        return ['operationKey' => 'POST /x', 'status' => 200, 'headers' => [], 'body' => $body, 'misuse' => null];
    }

    /**
     * @param list<Violation> $violations
     * @return list<string>
     */
    private static function messages(array $violations): array
    {
        return array_map(static fn(Violation $violation): string => $violation->instancePath . ' ' . $violation->message, $violations);
    }

    /** @return array{class-string, string} */
    private static function refusal(\Closure $call): array
    {
        try {
            $call();
        } catch (\Throwable $refusal) {
            return [$refusal::class, $refusal->getMessage()];
        }

        return [self::class, 'nothing was refused'];
    }
}
