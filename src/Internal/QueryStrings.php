<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * The `in: querystring` parameter of OAS 3.2: the whole query string as one
 * value of the media type its `content` declares. It is generated the way a
 * request body of that media type is, and percent-encoded where a body would
 * be sent as it is.
 *
 * A value that is present is never an empty string: PSR-7 cannot tell an
 * empty query from an absent one, and the contract reads both as missing.
 *
 * @internal
 *
 * @psalm-import-type QueryStringData from \Rasuvaeff\PropertyTesting\OpenApi\ContractSuite
 * @psalm-import-type CompiledParameter from Operation
 */
final readonly class QueryStrings
{
    private SchemaArbitraryCompiler $schemas;

    private RequestSchemas $requestSchemas;

    private FormBodies $forms;

    public function __construct()
    {
        $this->schemas = new SchemaArbitraryCompiler(direction: SchemaDirection::Request);
        $this->requestSchemas = new RequestSchemas();
        $this->forms = new FormBodies();
    }

    /**
     * An operation declares at most one, and never beside `in: query`.
     *
     * @return null|CompiledParameter
     */
    public static function declaredBy(Operation $operation): ?array
    {
        foreach ($operation->parameters as $parameter) {
            if ($parameter['in'] === 'querystring') {
                return $parameter;
            }
        }

        return null;
    }

    /** @param CompiledParameter $parameter */
    public static function mediaType(array $parameter): string
    {
        return array_key_first($parameter['content'] ?? [])
            ?? throw new UnsupportedGeneration(sprintf('Querystring parameter "%s" declares no content', $parameter['name']));
    }

    /**
     * @param CompiledParameter $parameter
     * @return array<string, mixed> the Media Type Object of the one entry
     */
    public static function definition(array $parameter): array
    {
        return $parameter['content'][self::mediaType($parameter)] ?? [];
    }

    /** @return 'json'|'form'|'raw' */
    public static function encodingOf(string $mediaType): string
    {
        return match (true) {
            MediaType::isJson($mediaType) => 'json',
            MediaType::normalize($mediaType) === 'application/x-www-form-urlencoded' => 'form',
            default => 'raw',
        };
    }

    /**
     * A value that is sent; whether an optional one is, the caller draws.
     *
     * @return null|ArbitraryInterface<QueryStringData> `null` when the
     *         operation declares no querystring parameter
     */
    public function present(Operation $operation): ?ArbitraryInterface
    {
        $parameter = self::declaredBy($operation);
        if ($parameter === null) {
            return null;
        }

        try {
            return $this->arbitrary($parameter);
        } catch (UnsupportedGeneration $refusal) {
            throw $refusal->inOperation($operation->key, sprintf('querystring parameter "%s"', $parameter['name']));
        }
    }

    /**
     * @param CompiledParameter $parameter
     * @return ArbitraryInterface<QueryStringData>
     */
    private function arbitrary(array $parameter): ArbitraryInterface
    {
        $name = $parameter['name'];
        $mediaType = self::mediaType($parameter);
        $encoding = self::encodingOf($mediaType);
        $definition = self::definition($parameter);
        if (($definition['schema'] ?? null) === false) {
            throw UnsupportedGeneration::forSchema('the false schema admits no value');
        }
        $schema = $this->requestSchemas->effective($parameter['schema']);
        if ($encoding === 'form') {
            $this->assertMemberNames($schema);
        }
        $value = match ($encoding) {
            'json' => $this->schemas->compile($schema),
            'form' => $this->sendable($this->bodyValue($this->forms->arbitrary($mediaType, SchemaShape::nonEmptyPayload($schema), $definition))),
            'raw' => $this->bodyValue(RawBodies::arbitrary($mediaType, $schema, $this->schemas)),
        };

        /** @var ArbitraryInterface<QueryStringData> $present */
        $present = Gen::map($value, static fn(mixed $drawn): array => [
            'name' => $name,
            'mediaType' => $mediaType,
            'encoding' => $encoding,
            'value' => $drawn,
        ]);

        return $present;
    }

    /**
     * PHP keeps a decimal-integer member name as an `int` key, which a form
     * case does not carry ({@see \Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer}).
     *
     * @param array<string, mixed> $schema
     */
    private function assertMemberNames(array $schema): void
    {
        /** @var array<array-key, mixed> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach (array_keys($properties) as $name) {
            if (is_int($name)) {
                throw UnsupportedGeneration::forSchema(sprintf('form member "%d" has a numeric name', $name));
            }
        }
    }

    /**
     * @param ArbitraryInterface<mixed> $body a `BodyData`
     * @return ArbitraryInterface<mixed>
     */
    private function bodyValue(ArbitraryInterface $body): ArbitraryInterface
    {
        return Gen::map($body, static fn(mixed $body): mixed => is_array($body) ? ($body['value'] ?? null) : null);
    }

    /**
     * An empty list or map expands to nothing (RFC 6570), so a form whose
     * every member is one is an empty query.
     *
     * @param ArbitraryInterface<mixed> $form
     * @return ArbitraryInterface<mixed>
     */
    private function sendable(ArbitraryInterface $form): ArbitraryInterface
    {
        $sendable = Gen::filter($form, static fn(mixed $members): bool => is_array($members)
            && array_filter($members, static fn(mixed $member): bool => $member !== []) !== []);
        if (!Probe::yields($sendable)) {
            throw UnsupportedGeneration::forSchema('no value of the form is a non-empty query string');
        }

        return $sendable;
    }
}
