<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\AnyValue;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\DeepObjects;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PositionalMultipart;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Presence;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Probe;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RawBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;

/**
 * Produces valid, corpus-safe request cases for one compiled operation.
 *
 * Parameters are generated for the wire: OAS 3.0 `nullable` is dropped
 * (an optional parameter's "null" is its absent branch), and a path
 * parameter never carries an empty string or a `/`/`\` that would leave its
 * template segment after percent-decoding. Request bodies are generated
 * from the request direction of their schema, without `readOnly` members, and
 * so is the `querystring` parameter of OAS 3.2, which is a query string with a
 * media type of its own.
 *
 * @psalm-import-type CaseData from ContractSuite
 * @psalm-import-type QueryStringData from ContractSuite
 *
 * @api
 */
final readonly class RequestCaseArbitrary
{
    private const string NOT_CARRIED = 'Parameter values must be scalar, arrays, or objects with scalar properties';

    private SchemaArbitraryCompiler $schemas;

    /** The body compiler: a request never carries a `readOnly` member. */
    private SchemaArbitraryCompiler $bodySchemas;

    private ParameterSchemas $parameterSchemas;

    private DeepObjects $deepObjects;

    private RequestSchemas $requestSchemas;

    private FormBodies $forms;

    private MultipartBodies $multiparts;

    private SequenceBodies $sequences;

    private PositionalMultipart $positional;

    private QueryStrings $queryStrings;

    public function __construct()
    {
        $this->forms = new FormBodies();
        $this->multiparts = new MultipartBodies();
        $this->sequences = new SequenceBodies(SchemaDirection::Request);
        $this->positional = new PositionalMultipart(SchemaDirection::Request);
        $this->queryStrings = new QueryStrings();
        $this->schemas = new SchemaArbitraryCompiler();
        $this->bodySchemas = new SchemaArbitraryCompiler(direction: SchemaDirection::Request);
        $this->parameterSchemas = new ParameterSchemas();
        $this->deepObjects = new DeepObjects($this->parameterSchemas);
        $this->requestSchemas = new RequestSchemas();
    }

    /** @return ArbitraryInterface<CaseData> */
    public function forOperation(Operation $operation): ArbitraryInterface
    {
        $shape = [
            'path' => $this->location($operation, 'path'),
            'query' => $this->location($operation, 'query'),
            'headers' => $this->location($operation, 'header'),
            'cookies' => $this->location($operation, 'cookie'),
            'body' => $this->body($operation),
        ];
        $queryString = $this->queryStrings->present($operation);
        if ($queryString instanceof ArbitraryInterface) {
            // Drawn only where it is declared: the record of every other
            // operation, and so each of its draws, stays what it was.
            $shape['querystring'] = QueryStrings::declaredBy($operation)['required'] ?? false
                ? Presence::included($queryString)
                : Presence::optional($queryString);
        }
        $arbitrary = Gen::map(Gen::record($shape), static function (array $parts) use ($operation): array {
            /** @var array{included: bool, value?: QueryStringData} $choice */
            $choice = $parts['querystring'] ?? ['included' => false];

            return [
                'operationKey' => $operation->key,
                'path' => $parts['path'],
                'query' => $parts['query'],
                'headers' => $parts['headers'],
                'cookies' => $parts['cookies'],
                'body' => $parts['body'],
                'misuse' => null,
                ...isset($choice['value']) ? ['querystring' => $choice['value']] : [],
            ];
        });

        /** @var ArbitraryInterface<CaseData> $arbitrary */
        return $arbitrary;
    }

    /**
     * @param 'path'|'query'|'header'|'cookie' $location
     * @return ArbitraryInterface<array<string, string|array<array-key, mixed>>>
     */
    private function location(Operation $operation, string $location): ArbitraryInterface
    {
        $shape = [];
        foreach ($operation->parameters as $parameter) {
            if ($parameter['in'] !== $location) {
                continue;
            }
            $separator = ParameterSchemas::separatorOf($location, $parameter['style'], $parameter['schema']);

            try {
                $schema = $this->parameterSchemas->forLocation($parameter['schema'], $location, $parameter['style']);
                $compiled = $this->isFlat($schema) && ($parameter['style'] !== 'deepObject' || SchemaShape::isObject($schema))
                    ? Gen::filter(
                        $this->compilerFor($separator)->compile($parameter['required'] ? SchemaShape::nonEmpty($schema) : $schema),
                        fn(mixed $value): bool => $this->isCarried($value, $schema),
                    )
                    : null;
                if (!$compiled instanceof ArbitraryInterface || ($this->mentionsUnion($schema) && !Probe::yields($compiled))) {
                    if ($parameter['style'] !== 'deepObject') {
                        throw UnsupportedGeneration::forSchema(self::NOT_CARRIED);
                    }
                    $shape[$parameter['name']] = $this->presence($this->deepObject($parameter['schema']), $parameter['required']);

                    continue;
                }
            } catch (UnsupportedGeneration $refusal) {
                throw $refusal->inOperation($operation->key, sprintf('%s parameter "%s"', $location, $parameter['name']));
            }
            if ($location === 'path') {
                $compiled = Gen::filter($compiled, fn(mixed $value): bool => $this->parameterSchemas->isPathSafe($value));
            }
            if ($location === 'header') {
                // Same division of labour as the path: the rewrite narrows the
                // alphabet, this refuses what a `pattern` or a `format` can
                // still put outside an HTTP field value — or, for a list or
                // an object, on its separating comma.
                $delimited = $separator === ', ';
                $compiled = Gen::filter($compiled, fn(mixed $value): bool => $this->parameterSchemas->isHeaderSafe($value, $delimited));
            } elseif (ParameterSchemas::isRawCookie($location, $parameter['style'])) {
                $compiled = Gen::filter($compiled, ParameterSchemas::isCookieSafe(...));
            } elseif ($separator !== null) {
                // The rewrite and the narrowed alphabet construct values
                // without those characters; this only guards what neither can
                // see, a `pattern`, whose alphabet is the pattern's own.
                $compiled = Gen::filter($compiled, fn(mixed $value): bool => $this->parameterSchemas->isSeparatorSafe($value, $separator));
            }
            if (($location === 'path' || $location === 'header' || ParameterSchemas::isRawCookie($location, $parameter['style'])) && $this->mentionsPattern($schema) && !Probe::yields($compiled)) {
                // The rewrite cannot see inside a pattern; the filter above
                // can, and a pattern none of whose strings survives the wire
                // is refused here, by name, instead of exhausting mid-run.
                throw UnsupportedGeneration::forSchema(sprintf('no value the pattern admits can be carried by a %s', match ($location) {
                    'path' => 'template segment',
                    'cookie' => 'cookie',
                    default => 'field value',
                }))
                    ->inOperation($operation->key, sprintf('%s parameter "%s"', $location, $parameter['name']));
            }
            $value = Gen::map(
                $compiled,
                fn(mixed $value): string|array => $this->wireValue($value, $schema),
            );
            $shape[$parameter['name']] = $this->presence($value, $parameter['required']);
        }
        if ($shape === []) {
            return Gen::constant([]);
        }

        return Gen::map(Gen::record($shape), fn(array $values): array => $this->includedValues($values));
    }

    /**
     * @param ArbitraryInterface<string|array<array-key, mixed>> $value
     * @return ArbitraryInterface<array{included: bool, value?: string|array<array-key, mixed>}>
     */
    private function presence(ArbitraryInterface $value, bool $isRequired): ArbitraryInterface
    {
        return $isRequired ? Presence::included($value) : Presence::optional($value);
    }

    /**
     * A `deepObject` value that is more than an object of scalars.
     *
     * @param array<string, mixed> $schema
     * @return ArbitraryInterface<string|array<array-key, mixed>>
     */
    private function deepObject(array $schema): ArbitraryInterface
    {
        $wire = $this->deepObjects->wireSchema($schema);
        $compiled = Gen::filter($this->schemas->compile($wire), fn(mixed $value): bool => $this->deepObjects->isCarried($value, $wire, $wire));
        if (!Probe::yields($compiled)) {
            throw UnsupportedGeneration::forSchema('no value of the schema can be written as deepObject pairs');
        }

        return Gen::map($compiled, DeepObjects::wireValue(...));
    }

    /** @param array<string, mixed> $schema */
    private function mentionsPattern(array $schema): bool
    {
        return str_contains(json_encode($schema, JSON_THROW_ON_ERROR), '"pattern"');
    }

    /**
     * A delimited style cannot escape its own separator, so no generated
     * string may carry one — the compiler is built with that character out of
     * its alphabet rather than the value being filtered afterwards. Built per
     * parameter: `location()` runs once while the generator is assembled, not
     * once per case.
     */
    private function compilerFor(?string $separator): SchemaArbitraryCompiler
    {
        return $separator === null ? $this->schemas : new SchemaArbitraryCompiler($separator);
    }

    /**
     * The request media types of the operation that {@see forOperation()}
     * never draws, each with the reason: one this package does not generate,
     * or a raw body whose schema it refuses beside another media type. What
     * an {@see OperationCoverage} report lists as skipped (#185).
     *
     * @return array<string, string>
     */
    public function skippedMediaTypes(Operation $operation): array
    {
        $content = $operation->requestBody['content'] ?? null;
        if (!is_array($content)) {
            return [];
        }
        $skipped = [];
        foreach ($content as $mediaType => $definition) {
            $normalized = MediaType::normalize($mediaType);
            if ($this->isSkippable($mediaType, $definition, $operation->dialect)) {
                if (($definition['schema'] ?? null) === false) {
                    continue;
                }

                try {
                    $this->skippableBody($mediaType, $definition, $operation->dialect);
                } catch (UnsupportedGeneration $refusal) {
                    $skipped[$mediaType] = $refusal->getMessage();
                }

                continue;
            }
            if (!MediaType::isJson($mediaType) && $normalized !== 'application/x-www-form-urlencoded' && !str_starts_with($normalized, 'multipart/')) {
                $skipped[$mediaType] = 'media type is not generated';
            }
        }

        return $skipped;
    }

    /** @return ArbitraryInterface<mixed> */
    private function body(Operation $operation): ArbitraryInterface
    {
        if ($operation->requestBody === []) {
            return AnyValue::of(Gen::constant(null));
        }
        $content = $operation->requestBody['content'] ?? null;
        if (!is_array($content)) {
            throw UnsupportedGeneration::forSchema('Request body content must be an object')->inOperation($operation->key, 'request body');
        }
        /** @var list<array{int, ArbitraryInterface<mixed>}> $bodies */
        $bodies = [];
        $rawRefusal = null;
        foreach ($content as $mediaType => $definition) {
            // A media type without a schema, or with the `true` schema, admits
            // any value — the contract reads both as unconstrained. Only the
            // `false` schema admits nothing, and nothing can be generated for it.
            $schema = $definition['schema'] ?? [];
            if ($schema === true) {
                $schema = [];
            }
            if ($schema === false) {
                throw UnsupportedGeneration::forSchema('the false schema admits no value')->inOperation($operation->key, sprintf('request body "%s"', $mediaType));
            }
            $normalized = MediaType::normalize($mediaType);
            $schema = $this->requestSchemas->effective($schema);

            /** @var array<string, mixed> $definition */
            if ($this->isSkippable($mediaType, $definition, $operation->dialect)) {
                // A body sent as it is (`text/plain`, `application/octet-stream`)
                // is drawn beside every other media type the operation offers
                // (#170). One whose schema is not a string schema is skipped
                // there, as an unrecognised media type is, and refuses the
                // operation only when nothing else can be generated. So is a
                // body OAS 3.2 reads item by item.
                try {
                    $bodies[] = [1, $this->skippableBody($mediaType, $definition, $operation->dialect)];
                } catch (UnsupportedGeneration $refusal) {
                    $rawRefusal ??= $refusal->inOperation($operation->key, sprintf('request body "%s"', $mediaType));
                }

                continue;
            }

            try {
                $body = $this->bodyArbitrary($mediaType, $normalized, $schema, $definition, $operation->dialect, ($operation->requestBody['required'] ?? false) === true);
            } catch (UnsupportedGeneration $refusal) {
                throw $refusal->inOperation($operation->key, sprintf('request body "%s"', $mediaType));
            }
            if ($body instanceof ArbitraryInterface) {
                $bodies[] = [1, $body];
            }
        }
        if ($bodies === [] && $rawRefusal instanceof \Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration) {
            throw $rawRefusal;
        }
        if ($bodies === []) {
            throw UnsupportedGeneration::forSchema('Request body has no supported media type')->inOperation($operation->key, 'request body');
        }

        // Every declared media type this package can generate, not the first
        // one it recognises: a body offering `application/json` beside anything
        // else was only ever exercised through one of them.
        $body = count($bodies) === 1 ? $bodies[0][1] : Gen::frequency($bodies);

        if (($operation->requestBody['required'] ?? false) === true) {
            return $body;
        }

        // The body arbitrary already carries the exact case shape, so the
        // optional form picks between it and no body at all rather than
        // wrapping it and reading the shape back — which is what dropped
        // multipart, the one encoding that carries parts instead of a value.
        return Gen::nullable($body);
    }

    /**
     * Whether a refusal of the media type skips it beside another one.
     *
     * @param array<array-key, mixed> $definition
     */
    private function isSkippable(string $mediaType, array $definition, SchemaDialect $dialect): bool
    {
        return RawBodies::carries($mediaType)
            || ListBodies::isSequence($mediaType, $definition, $dialect)
            || ListBodies::isSequenceText($mediaType, $definition, $dialect)
            || ListBodies::isPositional($mediaType, $definition, $dialect);
    }

    /**
     * @param array<array-key, mixed> $definition
     * @return ArbitraryInterface<mixed>
     */
    private function skippableBody(string $mediaType, array $definition, SchemaDialect $dialect): ArbitraryInterface
    {
        if (ListBodies::isSequence($mediaType, $definition, $dialect)) {
            return $this->sequences->arbitrary($mediaType, $definition);
        }
        if (ListBodies::isPositional($mediaType, $definition, $dialect)) {
            return $this->positional->arbitrary($mediaType, $definition, $dialect);
        }
        /** @var array<string, mixed> $schema */
        $schema = is_array($definition['schema'] ?? null) ? $definition['schema'] : [];

        return RawBodies::arbitrary($mediaType, $this->requestSchemas->effective($schema), $this->bodySchemas);
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $definition
     * @return null|ArbitraryInterface<mixed> `null` for a media type this
     *         package does not generate
     */
    private function bodyArbitrary(string $mediaType, string $normalized, array $schema, array $definition, SchemaDialect $dialect, bool $required): ?ArbitraryInterface
    {
        // A form or multipart body with no members is an empty payload, which
        // the contract reads as no body at all: a required one is generated
        // with at least one member (#185). An empty JSON object is a value.
        if ($required && !MediaType::isJson($mediaType)) {
            $schema = SchemaShape::nonEmptyPayload($schema);
        }
        if (MediaType::isJson($mediaType)) {
            /** @var ArbitraryInterface<mixed> $json */
            $json = Gen::map($this->bodySchemas->compile($schema), static fn(mixed $value): array => [
                'mediaType' => $mediaType,
                'encoding' => 'json',
                'value' => $value,
            ]);

            return $json;
        }
        if ($normalized === 'application/x-www-form-urlencoded') {
            return $this->forms->arbitrary($mediaType, $schema, $definition);
        }
        if (str_starts_with($normalized, 'multipart/')) {
            return $this->multiparts->arbitrary($mediaType, $schema, $definition, $dialect);
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, string|array<array-key, mixed>>
     */
    private function includedValues(array $values): array
    {
        $result = [];
        foreach ($values as $name => $choice) {
            if (!is_string($name) || !is_array($choice) || !array_key_exists('included', $choice) || !is_bool($choice['included'])) {
                throw new \LogicException('Generated parameter choice has an invalid shape');
            }
            if (!$choice['included']) {
                continue;
            }
            if (!array_key_exists('value', $choice)) {
                throw new \LogicException('Included parameter value is missing');
            }
            $result[$name] = $this->parameterValue($choice['value']);
        }

        return $result;
    }

    /** @return string|array<array-key, mixed> */
    private function parameterValue(mixed $value): string|array
    {
        if (!is_string($value) && !is_array($value)) {
            throw new \LogicException('Included parameter value has an invalid shape');
        }

        return $value;
    }

    /**
     * A parameter value travels as text: a list of scalars or an object of
     * scalars at most. Whether a schema nests deeper is a fact of the
     * document, so it is decided when the operation is compiled, not on the
     * draw that first produces a nested value (#156). `deepObject` is the one
     * style that writes such a value.
     *
     * @param array<string, mixed> $schema
     */
    private function isFlat(array $schema): bool
    {
        return !match (true) {
            SchemaShape::isArray($schema) => $this->isNested($schema['items'] ?? null) || $this->anyNested($schema['prefixItems'] ?? null),
            SchemaShape::isObject($schema) => $this->anyNested($schema['properties'] ?? null)
                || $this->isNested($schema['additionalProperties'] ?? null)
                || $this->anyNested($schema['patternProperties'] ?? null),
            default => false,
        };
    }

    private function anyNested(mixed $members): bool
    {
        if (!is_array($members)) {
            return false;
        }
        foreach (array_keys($members) as $key) {
            if ($this->isNested($members[$key])) {
                return true;
            }
        }

        return false;
    }

    private function isNested(mixed $member): bool
    {
        if (!is_array($member) || ($member !== [] && array_is_list($member))) {
            return false;
        }
        /** @var array<string, mixed> $member */

        return SchemaShape::isArray($member) || SchemaShape::isObject($member);
    }

    /**
     * Whether the wire form the contract reads for this schema holds the
     * value. It reads a schema that names no container type as one scalar, so
     * a union such as `oneOf: [{string}, {array}]` is generated by its scalar
     * branches: the list it admits has no spelling the contract would read.
     *
     * @param array<string, mixed> $schema
     */
    private function isCarried(mixed $value, array $schema): bool
    {
        if (!is_array($value)) {
            return WireValue::of($value) !== null;
        }
        if ((!SchemaShape::isArray($schema) || !array_is_list($value)) && !SchemaShape::isObject($schema)) {
            return false;
        }

        return array_filter($value, static fn(mixed $member): bool => WireValue::of($member) === null) === [];
    }

    /** @param array<string, mixed> $schema */
    private function mentionsUnion(array $schema): bool
    {
        return !isset($schema['type']) || preg_match('/"(?:anyOf|oneOf|allOf|\$ref)"/', json_encode($schema, JSON_THROW_ON_ERROR)) === 1;
    }

    /** @param array<string, mixed> $schema */
    private function wireValue(mixed $value, array $schema): string|array
    {
        // The value, not the schema, decides: a 3.1 type union such as
        // `['string', 'array']` draws either member (#185).
        if (SchemaShape::isArray($schema) && is_array($value) && array_is_list($value)) {
            return array_map($this->scalar(...), $value);
        }
        if (SchemaShape::isObject($schema) && is_array($value)) {
            /** @var array<array-key, mixed> $value */
            $result = [];
            foreach (array_keys($value) as $key) {
                $result[(string) $key] = $this->scalar($value[$key]);
            }

            return $result;
        }

        return $this->scalar($value);
    }

    private function scalar(mixed $value): string
    {
        return WireValue::of($value)
            ?? throw new \LogicException('A parameter value with no text passed the filter');
    }
}
