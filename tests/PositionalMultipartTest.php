<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PartHeaders;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PositionalMultipart;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(PositionalMultipart::class)]
#[Covers(PartHeaders::class)]
final class PositionalMultipartTest
{
    public function namesThePartsByPosition(): void
    {
        $body = self::draw(['schema' => ['minItems' => 2, 'maxItems' => 2, 'items' => ['type' => 'integer', 'enum' => [7]]]]);

        Assert::same($body['encoding'], 'multipart');
        Assert::same($body['positional'], expected: true);
        Assert::same(preg_match('/^openapi-[0-9a-f]{16}\z/', $body['boundary']), 1);
        Assert::same($body['parts'], [
            ['name' => '0', 'value' => '7', 'encoding' => 'text', 'contentType' => 'text/plain', 'headers' => []],
            ['name' => '1', 'value' => '7', 'encoding' => 'text', 'contentType' => 'text/plain', 'headers' => []],
        ]);
    }

    /**
     * @param array<string, mixed>|bool $schema
     * @param array<string, mixed> $encoding
     */
    #[DataProvider('partProvider')]
    public function sendsAPartAsItsSchemaAndEncodingSay(array|bool $schema, array $encoding, string $contentType, string $written): void
    {
        for ($seed = 0; $seed < 20; ++$seed) {
            $part = self::draw(['schema' => ['type' => 'array', 'maxItems' => 1, 'items' => $schema], 'itemEncoding' => $encoding], $seed)['parts'][0];

            Assert::same([$part['contentType'], $part['encoding']], [$contentType, $written]);
        }
    }

    public static function partProvider(): iterable
    {
        yield 'a string' => [['type' => 'string'], [], 'text/plain', 'text'];
        yield 'a boolean' => [['type' => 'boolean'], [], 'text/plain', 'text'];
        yield 'anything' => [[], [], 'text/plain', 'text'];
        yield 'true' => [true, [], 'text/plain', 'text'];
        yield 'a binary string' => [['type' => 'string', 'format' => 'binary'], [], 'application/octet-stream', 'base64'];
        yield 'a binary value' => [['format' => 'binary'], [], 'application/octet-stream', 'base64'];
        yield 'binary of another type' => [['type' => 'integer', 'format' => 'binary'], [], 'text/plain', 'text'];
        yield 'an object' => [['type' => 'object'], [], 'application/json', 'text'];
        yield 'a union' => [['type' => ['string', 'null']], [], 'application/json', 'text'];
        yield 'a named type' => [['type' => 'string'], ['contentType' => 'text/*, text/html; charset=utf-8, text/xml'], 'text/html; charset=utf-8', 'text'];
        yield 'an empty entry' => [['type' => 'string'], ['contentType' => ', text/html'], 'text/html', 'text'];
        yield 'a string as an image' => [['type' => 'string'], ['contentType' => 'image/svg+xml'], 'image/svg+xml', 'text'];
        yield 'bytes as text' => [['type' => 'string', 'format' => 'binary'], ['contentType' => 'text/csv'], 'text/csv', 'base64'];
        yield 'anything as an image' => [[], ['contentType' => 'image/png'], 'image/png', 'base64'];
        yield 'anything as text' => [[], ['contentType' => 'Text/CSV'], 'Text/CSV', 'text'];
        yield 'anything as JSON' => [[], ['contentType' => 'application/json'], 'application/json', 'text'];
    }

    public function keepsTheEmptyObjectsOfAJsonPart(): void
    {
        $schema = ['type' => 'object', 'required' => ['o'], 'additionalProperties' => false, 'properties' => ['o' => ['$ref' => '#/$defs/O']]];
        $body = self::draw(['schema' => ['$defs' => ['O' => ['type' => 'object', 'maxProperties' => 0]], 'items' => $schema]]);

        Assert::same($body['parts'][0]['value'], '{"o":{}}');
    }

    public function neverPadsATextPart(): void
    {
        $seen = [];
        for ($seed = 0; $seed < 30; ++$seed) {
            $seen[self::draw(['itemSchema' => ['type' => 'string', 'enum' => [' a', 'b', 'c ']]], $seed)['parts'][0]['value']] = true;
        }

        Assert::same(array_keys($seen), ['b']);
    }

    public function sendsTheHeadersOfItsPosition(): void
    {
        $header = static fn(array $schema, bool $required = true): array => ['required' => $required, 'schema' => $schema];
        $body = self::draw([
            'schema' => ['minItems' => 2, 'items' => ['type' => 'string']],
            'prefixEncoding' => [['headers' => ['X-O' => $header(['type' => 'string'], required: false), 'X-N' => $header(['type' => 'integer', 'enum' => [3]]), 'X-L' => $header(['type' => 'array', 'items' => ['type' => 'string']])]]],
            'itemEncoding' => ['headers' => ['X-R' => $header(['type' => 'string', 'enum' => ['r']])]],
        ]);

        Assert::same($body['parts'][0]['headers'], ['X-N' => '3', 'X-L' => 'x-openapi']);
        Assert::same($body['parts'][1]['headers'], ['X-R' => 'r']);
    }

    /** @param array<string, mixed> $encoding */
    #[DataProvider('refusedProvider')]
    public function refusesAPartNoHeaderCanDescribe(array $encoding, string $message): void
    {
        $refusal = null;

        try {
            self::draw(['itemSchema' => [], 'itemEncoding' => $encoding]);
        } catch (UnsupportedGeneration $refusal) {
        }

        Assert::true(str_starts_with($refusal?->getMessage() ?? '', 'Unsupported OpenAPI schema generation: ' . $message));
    }

    public static function refusedProvider(): iterable
    {
        yield 'a broken type' => [['contentType' => "text/a\nb"], 'multipart part 0: '];
        yield 'a header no value fits' => [['headers' => ['X-A' => ['required' => true, 'schema' => ['type' => 'string', 'enum' => [' ']]]]], 'multipart property "0" requires header "X-A"'];
        yield 'a header with a false schema' => [['headers' => ['X-A' => ['required' => true, 'schema' => false]]], 'multipart property "0" requires header "X-A", whose false schema'];
    }

    /** @param array<string, mixed> $definition */
    private static function draw(array $definition, int $seed = 1): array
    {
        return (new PositionalMultipart(SchemaDirection::Request))->arbitrary('multipart/mixed', $definition, SchemaDialect::OpenApi32)->generate(new Random($seed))->value;
    }
}
