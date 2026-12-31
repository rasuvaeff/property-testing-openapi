<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\AnyValue;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PositionalMultipart;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RawBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ResponseSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaBranches;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;

/**
 * Produces valid, corpus-safe response cases for one compiled operation and
 * one concrete status: the Response Object is the one the contract resolves
 * the status to (exact code, then `NXX`, then `default`), required response
 * headers are always present, optional ones take both branches, and the body
 * is generated from the first JSON media type with `writeOnly` properties
 * left out — or, where the response declares none, sent as it is under its
 * first `text/plain` or `application/octet-stream` media type (`encoding:
 * 'raw'`). A status the document does not declare, a required header
 * without a schema, or a body with neither fail closed.
 *
 * @psalm-import-type PartData from ContractSuite
 * @psalm-type ResponseCaseData = array{
 *     operationKey: string,
 *     status: int,
 *     headers: array<string, string|list<string>>,
 *     body: null|array{mediaType: string, encoding: 'json'|'multipart'|'raw'|'sequence', value?: mixed, boundary?: string, positional?: bool, parts?: list<PartData>},
 *     misuse: null|array{kind: non-empty-string, location: 'status'|'header'|'body', name: string},
 * }
 *
 * @api
 */
final readonly class ResponseCaseArbitrary
{
    private SchemaArbitraryCompiler $schemas;

    private ResponseSchemas $responseSchemas;

    private ParameterSchemas $parameterSchemas;

    private SequenceBodies $sequences;

    private PositionalMultipart $positional;

    public function __construct()
    {
        $this->schemas = new SchemaArbitraryCompiler(direction: SchemaDirection::Response);
        $this->responseSchemas = new ResponseSchemas();
        $this->parameterSchemas = new ParameterSchemas();
        $this->sequences = new SequenceBodies(SchemaDirection::Response);
        $this->positional = new PositionalMultipart(SchemaDirection::Response);
    }

    /**
     * @return ArbitraryInterface<array{
     *     operationKey: string,
     *     status: int,
     *     headers: array<string, string|list<string>>,
     *     body: null|array{mediaType: string, encoding: 'json'|'multipart'|'raw'|'sequence', value?: mixed, boundary?: string, positional?: bool, parts?: list<PartData>},
     *     misuse: null,
     * }>
     */
    public function forOperation(Operation $operation, int $status): ArbitraryInterface
    {
        $definition = $this->definition($operation, $status);
        $arbitrary = Gen::map(Gen::record([
            'headers' => $this->headers($definition, $operation->key, $status),
            'body' => $this->body($definition, $operation->key, $status, $operation->dialect),
        ]), static fn(array $parts): array => [
            'operationKey' => $operation->key,
            'status' => $status,
            'headers' => $parts['headers'],
            'body' => $parts['body'],
            'misuse' => null,
        ]);

        /** @var ArbitraryInterface<array{
         *     operationKey: string,
         *     status: int,
         *     headers: array<string, string|list<string>>,
         *     body: null|array{mediaType: string, encoding: 'json'|'multipart'|'raw'|'sequence', value?: mixed, boundary?: string, positional?: bool, parts?: list<PartData>},
         *     misuse: null,
         * }> $arbitrary */
        return $arbitrary;
    }

    /**
     * @internal {@see NegativeResponseCaseArbitrary} breaks the schema it returns
     *
     * The JSON media type and response-direction schema the body of a status
     * is generated from, or `null` when the Response Object declares no
     * content.
     *
     * @return null|array{mediaType: non-empty-string, schema: array<string, mixed>}
     */
    public function jsonBody(Operation $operation, int $status): ?array
    {
        return $this->jsonMedia(
            $this->definition($operation, $status),
            sprintf('Response for status %d of operation "%s" declares no JSON media type', $status, $operation->key),
        );
    }

    /** @return array<string, mixed> */
    private function definition(Operation $operation, int $status): array
    {
        $selected = $operation->responseFor($status);
        if ($selected === null) {
            throw new UnsupportedGeneration(sprintf('Operation "%s" declares no response for status %d', $operation->key, $status));
        }

        return $selected['definition'];
    }

    /**
     * @param array<string, mixed> $definition
     * @return ArbitraryInterface<mixed>
     */
    private function headers(array $definition, string $operationKey, int $status): ArbitraryInterface
    {
        $headers = $definition['headers'] ?? [];
        if (!is_array($headers)) {
            throw new UnsupportedGeneration('Response headers must be an object');
        }
        $shape = [];
        foreach ($headers as $name => $header) {
            if (!is_string($name) || !is_array($header) || array_is_list($header)) {
                continue;
            }
            $required = ($header['required'] ?? false) === true;
            $schema = $header['schema'] ?? null;
            if (!SchemaBranches::isSchema($schema)) {
                if ($required) {
                    throw new UnsupportedGeneration(sprintf('Required response header "%s" has no schema object', $name));
                }

                continue;
            }
            $schema = SchemaShape::withoutNullBranch($schema);
            // Same wire, same rules as a request header: the rewrite narrows
            // the alphabet to what a field value may carry, and the filter
            // refuses what a `pattern` or a `format` can still put outside it.
            $separator = ParameterSchemas::separatorOf('header', 'simple', $schema);

            try {
                $this->assertScalarHeader($schema, $name);
                $compiled = (new SchemaArbitraryCompiler($separator ?? ''))
                    ->compile($this->parameterSchemas->forLocation($schema, 'header', 'simple'));
            } catch (UnsupportedGeneration $refusal) {
                throw $refusal->inOperation($operationKey, sprintf('response "%d" header "%s"', $status, $name));
            }
            $delimited = $separator === ', ';
            $compiled = Gen::filter($compiled, fn(mixed $value): bool => $this->parameterSchemas->isHeaderSafe($value, $delimited));
            $value = Gen::map($compiled, fn(mixed $value): string|array => $this->headerValue($value, $name));
            // An optional header takes both branches; `null` stands for "absent"
            // because a present header always carries a string value.
            $shape[$name] = $required ? $value : Gen::nullable($value);
        }
        if ($shape === []) {
            return AnyValue::of(Gen::constant([]));
        }

        return AnyValue::of(Gen::map(Gen::record($shape), /** @param array<array-key, mixed> $values */ static function (array $values): array {
            $result = [];
            /** @var mixed $value */
            foreach ($values as $name => $value) {
                if (!is_string($name) || $value === null) {
                    continue;
                }
                if (!is_string($value) && !is_array($value)) {
                    throw new \LogicException('Generated response header has an invalid shape');
                }
                /** @var string|list<string> $value */
                $result[$name] = $value;
            }

            return $result;
        }));
    }

    /**
     * A header carries a scalar or a list of scalars. An object or a nested
     * list is a fact of the schema, refused when the operation is compiled
     * rather than on the first draw that produces one (#156).
     *
     * @param array<string, mixed> $schema
     */
    private function assertScalarHeader(array $schema, string $name): void
    {
        if (SchemaShape::isArray($schema)) {
            if ($this->isContainer($schema['items'] ?? null)) {
                throw UnsupportedGeneration::forSchema(sprintf('Response header "%s" must carry scalar values', $name));
            }

            return;
        }
        if (SchemaShape::isObject($schema)) {
            throw UnsupportedGeneration::forSchema(sprintf('Response header "%s" cannot carry an object value', $name));
        }
    }

    private function isContainer(mixed $schema): bool
    {
        if (!is_array($schema) || ($schema !== [] && array_is_list($schema))) {
            return false;
        }
        /** @var array<string, mixed> $schema */

        return SchemaShape::isArray($schema) || SchemaShape::isObject($schema);
    }

    /** @return string|list<string> */
    private function headerValue(mixed $value, string $name): string|array
    {
        if (is_array($value)) {
            if (!array_is_list($value)) {
                throw new UnsupportedGeneration(sprintf('Response header "%s" cannot carry an object value', $name));
            }

            return array_map(fn(mixed $item): string => $this->scalar($item, $name), $value);
        }

        return $this->scalar($value, $name);
    }

    private function scalar(mixed $value, string $name): string
    {
        return WireValue::of($value)
            ?? throw new UnsupportedGeneration(sprintf('Response header "%s" must carry scalar values', $name));
    }

    /**
     * A body that is not one JSON document: a sequence, parts by position, or
     * raw text; `null` for a media type this package does not generate.
     *
     * @param array<array-key, mixed> $definition
     * @return null|ArbitraryInterface<mixed>
     */
    private function otherBody(string $mediaType, array $definition, SchemaDialect $dialect): ?ArbitraryInterface
    {
        if (ListBodies::isSequence($mediaType, $definition, $dialect)) {
            return $this->sequences->arbitrary($mediaType, $definition);
        }
        if (ListBodies::isPositional($mediaType, $definition, $dialect)) {
            return $this->positional->arbitrary($mediaType, $definition, $dialect);
        }
        if (RawBodies::carries($mediaType) || ListBodies::isSequenceText($mediaType, $definition, $dialect)) {
            return RawBodies::arbitrary($mediaType, $this->rawSchema($mediaType, $definition), $this->schemas);
        }

        return null;
    }

    /**
     * The first JSON media type the Response Object declares, and beside it
     * every media type sent as it is (`text/plain`,
     * `application/octet-stream`, #170), drawn evenly. A raw media type whose
     * schema cannot be generated is skipped where another body can be, and
     * refuses the response only when it is all there is.
     *
     * @param array<string, mixed> $definition
     * @return ArbitraryInterface<mixed>
     */
    private function body(array $definition, string $operationKey, int $status, SchemaDialect $dialect): ArbitraryInterface
    {
        $content = $definition['content'] ?? null;
        if (!is_array($content) || $content === []) {
            return AnyValue::of(Gen::constant(null));
        }
        /** @var list<array{int, ArbitraryInterface<mixed>}> $bodies */
        $bodies = [];
        $media = $this->firstJsonMedia($content);
        if ($media !== null) {
            $mediaType = $media['mediaType'];

            try {
                $compiled = $this->schemas->compile($media['schema']);
            } catch (UnsupportedGeneration $refusal) {
                throw $refusal->inOperation($operationKey, sprintf('response "%d" body "%s"', $status, $mediaType));
            }
            /** @var ArbitraryInterface<mixed> $json */
            $json = Gen::map($compiled, static fn(mixed $value): array => [
                'mediaType' => $mediaType,
                'encoding' => 'json',
                'value' => $value,
            ]);
            $bodies[] = [1, $json];
        }
        $rawRefusal = null;
        foreach ($content as $mediaType => $mediaDefinition) {
            if (!is_string($mediaType) || $mediaType === '' || !is_array($mediaDefinition)) {
                continue;
            }

            try {
                $body = $this->otherBody($mediaType, $mediaDefinition, $dialect);
                if ($body instanceof ArbitraryInterface) {
                    $bodies[] = [1, $body];
                }
            } catch (UnsupportedGeneration $refusal) {
                $rawRefusal ??= $refusal->inOperation($operationKey, sprintf('response "%d" body', $status));
            }
        }
        if ($bodies === []) {
            throw $rawRefusal ?? new UnsupportedGeneration('Response content declares no JSON media type');
        }

        return count($bodies) === 1 ? $bodies[0][1] : Gen::frequency($bodies);
    }

    /**
     * The schema of a media type sent as it is, narrowed to the response.
     *
     * @param array<array-key, mixed> $mediaDefinition
     * @return array<string, mixed>
     */
    private function rawSchema(string $mediaType, array $mediaDefinition): array
    {
        $schema = $mediaDefinition['schema'] ?? [];
        if ($schema === true) {
            $schema = [];
        }
        if (!is_array($schema) || ($schema !== [] && array_is_list($schema))) {
            throw UnsupportedGeneration::forSchema(sprintf('Response "%s" schema must be an object', $mediaType));
        }
        /** @var array<string, mixed> $schema */

        return $this->responseSchemas->effective($schema);
    }

    /**
     * The first JSON media type a Response Object declares, with its schema
     * already narrowed to the response direction; `null` when the Response
     * Object declares no content at all.
     *
     * Content that declares no JSON media type is a fail-closed error, and
     * the caller words it: one of them knows the operation and status, the
     * other has only the Response Object in hand.
     *
     * @param array<string, mixed> $definition
     * @param non-empty-string $missing
     * @return null|array{mediaType: non-empty-string, schema: array<string, mixed>}
     */
    private function jsonMedia(array $definition, string $missing): ?array
    {
        $content = $definition['content'] ?? null;
        if (!is_array($content) || $content === []) {
            return null;
        }

        return $this->firstJsonMedia($content) ?? throw new UnsupportedGeneration($missing);
    }

    /**
     * @param array<array-key, mixed> $content
     * @return null|array{mediaType: non-empty-string, schema: array<string, mixed>}
     */
    private function firstJsonMedia(array $content): ?array
    {
        foreach ($content as $mediaType => $mediaDefinition) {
            if (!is_string($mediaType) || $mediaType === '' || !is_array($mediaDefinition) || !MediaType::isJson($mediaType)) {
                continue;
            }
            $schema = $mediaDefinition['schema'] ?? [];
            if (!is_array($schema) || ($schema !== [] && array_is_list($schema))) {
                throw new UnsupportedGeneration(sprintf('Response "%s" JSON schema must be an object', $mediaType));
            }
            /** @var array<string, mixed> $schema */

            return ['mediaType' => $mediaType, 'schema' => $this->responseSchemas->effective($schema)];
        }

        return null;
    }
}
