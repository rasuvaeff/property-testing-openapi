<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Multipart bodies whose parts are items by position (OAS 3.2). A part has
 * no name; its schema and its encoding are the ones at its position, then the
 * ones of the remaining items. Every part names its media type, because that
 * is what the contract reads it by.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 * @psalm-type Part = array{value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}
 */
final readonly class PositionalMultipart
{
    private const array TEXT_TYPES = ['string', 'integer', 'number', 'boolean'];

    private SchemaArbitraryCompiler $schemas;

    private JsonBodyEncoder $json;

    private PartHeaders $headers;

    private SchemaCheck $check;

    public function __construct(private SchemaDirection $direction)
    {
        $this->schemas = new SchemaArbitraryCompiler(direction: $direction);
        $this->json = new JsonBodyEncoder();
        $this->headers = new PartHeaders();
        $this->check = new SchemaCheck();
    }

    /**
     * @param array<array-key, mixed> $definition the Media Type Object
     * @return ArbitraryInterface<mixed> a `BodyData` of `encoding: 'multipart'`
     */
    public function arbitrary(string $mediaType, array $definition, SchemaDialect $dialect): ArbitraryInterface
    {
        $schema = $this->check->effective(ListBodies::schema($definition), $this->direction);
        $prefixEncoding = array_values(CaseMaps::arrayOf($definition['prefixEncoding'] ?? null));
        // RFC 2046 §5.1.1: a multipart entity has at least one part.
        $drawn = ItemLists::arbitrary(
            'a multipart body read by position',
            $schema,
            floor: 1,
            special: count($prefixEncoding),
            item: fn(int $position, mixed $item): ArbitraryInterface => $this->part($position, $item, $prefixEncoding[$position] ?? $definition['itemEncoding'] ?? [], $schema['$defs'] ?? null, $dialect),
        );

        return AnyValue::of(Gen::map($drawn, static function (array $values) use ($mediaType): array {
            $named = [];
            /** @var Part $part */
            foreach ($values as $position => $part) {
                $named[] = ['name' => (string) $position] + $part;
            }

            return [
                'mediaType' => $mediaType,
                'encoding' => 'multipart',
                'positional' => true,
                'boundary' => 'openapi-' . substr(hash('sha256', $mediaType . serialize($named)), 0, 16),
                'parts' => $named,
            ];
        }));
    }

    /** @return ArbitraryInterface<Part> */
    private function part(int $position, mixed $schema, mixed $encoding, mixed $defs, SchemaDialect $dialect): ArbitraryInterface
    {
        if ($schema === false) {
            throw UnsupportedGeneration::forSchema(sprintf('multipart part %d has the false schema, which admits no value', $position));
        }
        $schema = $schema === true ? [] : CaseMaps::schemaObject($schema, 'Array items must be a schema object');
        $encoding = CaseMaps::schemaObject($encoding, 'Multipart encoding must be an object');
        $contentType = $this->contentType($position, $encoding['contentType'] ?? null, $schema);
        $headers = $this->headers->required((string) $position, $encoding['headers'] ?? [], $dialect);
        $value = $this->value($position, $contentType, $schema, $defs);

        /** @var ArbitraryInterface<Part> $part */
        $part = Gen::map($value, static fn(array $written): array => $written + ['contentType' => $contentType, 'headers' => $headers]);

        return $part;
    }

    /**
     * @param Schema $schema
     * @return ArbitraryInterface<array{value: string, encoding: 'text'|'base64'}>
     */
    private function value(int $position, string $contentType, array $schema, mixed $defs): ArbitraryInterface
    {
        if (MediaType::isJson($contentType)) {
            if (is_array($defs)) {
                $schema['$defs'] = $defs;
            }

            return Gen::map($this->schemas->compile($schema), fn(mixed $value): array => ['value' => $this->json->encode($value, $schema), 'encoding' => 'text']);
        }
        if ($this->isBinary($schema) || ($schema === [] && !str_starts_with(MediaType::normalize($contentType), 'text/'))) {
            return Gen::map(Gen::bytes(0, 64), static fn(string $bytes): array => ['value' => base64_encode($bytes), 'encoding' => 'base64']);
        }
        if ($schema === []) {
            $schema = ['type' => 'string'];
        }
        if (!in_array($schema['type'] ?? null, self::TEXT_TYPES, strict: true)) {
            throw UnsupportedGeneration::forSchema(sprintf('multipart part %d is sent as "%s", so its schema must have one scalar type', $position, $contentType));
        }
        // Padding is dropped by multipart parsers in the wild; see
        // MultipartBodies::property().
        $text = Gen::filter($this->schemas->compile($schema), static fn(mixed $value): bool => !is_string($value) || trim($value) === $value);

        return Gen::map($text, static fn(mixed $value): array => [
            'value' => WireValue::of($value) ?? throw new \LogicException('A scalar schema produced a value with no text'),
            'encoding' => 'text',
        ]);
    }

    /**
     * The media type the part is sent under: the first one the encoding
     * names in full, and without one the default of OAS 3.2 for its schema.
     *
     * @param Schema $schema
     */
    private function contentType(int $position, mixed $declared, array $schema): string
    {
        if (!is_string($declared)) {
            return match (true) {
                $this->isBinary($schema) => 'application/octet-stream',
                $schema === [] || in_array($schema['type'] ?? null, self::TEXT_TYPES, strict: true) => 'text/plain',
                default => 'application/json',
            };
        }
        foreach (array_map(trim(...), explode(',', $declared)) as $candidate) {
            if ($candidate === '' || str_contains($candidate, '*')) {
                continue;
            }

            try {
                ParameterSerializer::assertTransmittableHeader('Content-Type', $candidate);
            } catch (InvalidCase $defect) {
                throw UnsupportedGeneration::forSchema(sprintf('multipart part %d: %s', $position, $defect->getMessage()));
            }

            return $candidate;
        }

        throw UnsupportedGeneration::forSchema(sprintf('multipart part %d declares content type "%s", which names no media type in full', $position, $declared));
    }

    /** @param Schema $schema */
    private function isBinary(array $schema): bool
    {
        return ($schema['format'] ?? null) === 'binary' && ($schema['type'] ?? 'string') === 'string';
    }
}
