<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\DeepObjects;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;
use Rasuvaeff\PropertyTesting\Random;

/**
 * Derives named, corpus-safe valid request cases from the document's own
 * `example`/`examples` declarations so they run before the random phase.
 *
 * Every part of an operation (each parameter, the request body) contributes
 * its named examples (`examples` map, Example Objects with a `value`) and one
 * unnamed example (`example`, then the Schema Object's `example`, then the
 * first entry of the Schema Object's `examples` list). One case is produced
 * per distinct example name across all parts, plus a case named `example`
 * when any part declares an unnamed example. A part without an example under
 * a given name falls back to its unnamed example, then to the value drawn by
 * the deterministic base case (fixed seed, so the set is identical under any
 * `PROPERTY_SEED`).
 *
 * The cases are not validated here: an example that violates its own schema
 * surfaces through the same pre-transport validation as a generated case, as
 * a diagnosable document defect rather than a silently skipped example.
 * An Example Object of an OAS 3.2 document may carry `dataValue` in place of
 * `value`. Example Objects with only `externalValue` or `serializedValue`, and multipart bodies, contribute
 * nothing. A body example shared between directions loses its `readOnly`
 * members, as the request direction of its schema does. Credentials are
 * never part of an example case.
 *
 * @internal Reach it through {@see ContractSuite::exampleCases()}.
 *
 * @psalm-import-type CaseData from ContractSuite
 */
final readonly class DocumentExamples
{
    public const string UNNAMED = 'example';

    private const int BASE_SEED = 0;

    private RequestSchemas $requestSchemas;

    public function __construct(
        private RequestCaseArbitrary $cases = new RequestCaseArbitrary(),
    ) {
        $this->requestSchemas = new RequestSchemas();
    }

    /**
     * @return array<string, CaseData> keyed by example name, unnamed first,
     *         then named examples in document order
     */
    public function forOperation(Operation $operation): array
    {
        $parts = $this->parts($operation);
        if ($parts === []) {
            return [];
        }
        /** @var array<array-key, true> $names */
        $names = [];
        $hasUnnamed = false;
        foreach ($parts as $part) {
            $hasUnnamed = $hasUnnamed || $part['unnamed'] !== null;
            foreach (array_keys($part['named']) as $name) {
                $names[$name] = true;
            }
        }
        /** @var CaseData $base */
        $base = $this->cases->forOperation($operation)->generate(new Random(self::BASE_SEED))->value;
        $result = [];
        if ($hasUnnamed) {
            $result[self::UNNAMED] = $this->apply($base, $parts, null);
        }
        foreach (array_keys($names) as $name) {
            $result[(string) $name] = $this->apply($base, $parts, (string) $name);
        }

        return $result;
    }

    /**
     * @return list<array{location: 'path'|'query'|'headers'|'cookies'|'querystring'|'body', name: string, schema: array<string, mixed>, style: string, mediaType: string, encoding: 'json'|'form'|'raw'|'sequence', unnamed: null|array{value: mixed}, named: array<string, array{value: mixed}>}>
     */
    private function parts(Operation $operation): array
    {
        $parts = [];
        $body = $this->bodyPart($operation);
        if ($body !== null) {
            $parts[] = $body;
        }
        foreach ($operation->parameters as $parameter) {
            $isQueryString = $parameter['in'] === 'querystring';
            // A querystring parameter may keep its examples in either place:
            // beside its `content`, or on the Media Type Object inside it.
            $owner = $isQueryString ? array_merge($parameter, array_intersect_key(QueryStrings::definition($parameter), ['example' => true, 'examples' => true])) : $parameter;
            $unnamed = $this->unnamed($owner, $parameter['schema']);
            $named = $this->named($owner['examples'] ?? null, sprintf('parameter "%s"', $parameter['name']), $operation->dialect);
            if ($unnamed === null && $named === []) {
                continue;
            }
            $parts[] = [
                'location' => match ($parameter['in']) {
                    'path' => 'path',
                    'query' => 'query',
                    'header' => 'headers',
                    'cookie' => 'cookies',
                    'querystring' => 'querystring',
                },
                'name' => $parameter['name'],
                'schema' => $parameter['schema'],
                'style' => $parameter['style'],
                'mediaType' => $isQueryString ? QueryStrings::mediaType($parameter) : '',
                'encoding' => $isQueryString ? QueryStrings::encodingOf(QueryStrings::mediaType($parameter)) : 'json',
                'unnamed' => $unnamed,
                'named' => $named,
            ];
        }

        return $parts;
    }

    /**
     * @return null|array{location: 'body', name: string, schema: array<string, mixed>, style: string, mediaType: string, encoding: 'json'|'form'|'sequence', unnamed: null|array{value: mixed}, named: array<string, array{value: mixed}>}
     */
    private function bodyPart(Operation $operation): ?array
    {
        foreach ($operation->requestBody['content'] ?? [] as $mediaType => $definition) {
            $encoding = match (true) {
                MediaType::isJson($mediaType) => 'json',
                MediaType::normalize($mediaType) === 'application/x-www-form-urlencoded' => 'form',
                ListBodies::isSequence($mediaType, $definition, $operation->dialect) => 'sequence',
                default => null,
            };
            // A media type this phase cannot encode, or one carrying no
            // example, says nothing about the entries after it: `content` is a
            // map, and multipart before JSON is an ordering, not a verdict.
            if ($encoding === null) {
                continue;
            }
            $schema = $definition['schema'] ?? [];
            if ($schema === true) {
                $schema = [];
            }
            if ($schema === false) {
                continue;
            }
            $unnamed = $this->unnamed($definition, $schema);
            $named = $this->named($definition['examples'] ?? null, sprintf('request body "%s"', $mediaType), $operation->dialect);
            if ($encoding === 'sequence') {
                // Only a list of items or the text of the whole body is an
                // example of a sequence; one item is not.
                $unnamed = $unnamed !== null && $this->isSequence($unnamed['value']) ? $unnamed : null;
                $named = array_filter($named, fn(array $example): bool => $this->isSequence($example['value']));

                try {
                    $schema = ListBodies::schema($definition);
                } catch (UnsupportedGeneration) {
                    continue;
                }
            }
            if ($unnamed === null && $named === []) {
                continue;
            }

            return [
                'location' => 'body',
                'name' => $mediaType,
                'schema' => $schema,
                'style' => '',
                'mediaType' => $mediaType,
                'encoding' => $encoding,
                'unnamed' => $unnamed,
                'named' => $named,
            ];
        }

        return null;
    }

    private function isSequence(mixed $example): bool
    {
        return is_string($example) || (is_array($example) && array_is_list($example));
    }

    /**
     * @param array<array-key, mixed> $owner
     * @param array<string, mixed> $schema
     * @return null|array{value: mixed}
     */
    private function unnamed(array $owner, array $schema): ?array
    {
        if (array_key_exists('example', $owner)) {
            return ['value' => $owner['example']];
        }
        if (array_key_exists('example', $schema)) {
            return ['value' => $schema['example']];
        }
        if (isset($schema['examples']) && is_array($schema['examples']) && array_is_list($schema['examples']) && $schema['examples'] !== []) {
            return ['value' => $schema['examples'][0]];
        }

        return null;
    }

    /** @return array<string, array{value: mixed}> */
    private function named(mixed $examples, string $owner, SchemaDialect $dialect): array
    {
        if ($examples === null) {
            return [];
        }
        if (!is_array($examples) || array_is_list($examples)) {
            throw new UnsupportedGeneration(sprintf('Examples of %s must be a map of Example Objects', $owner));
        }
        $result = [];
        foreach ($examples as $name => $example) {
            if (!is_array($example)) {
                throw new UnsupportedGeneration(sprintf('Example "%s" of %s must be an Example Object', (string) $name, $owner));
            }
            if (array_key_exists('value', $example)) {
                $result[(string) $name] = ['value' => $example['value']];
            } elseif ($dialect === SchemaDialect::OpenApi32 && array_key_exists('dataValue', $example)) {
                $result[(string) $name] = ['value' => $example['dataValue']];
            }
        }

        return $result;
    }

    /**
     * @param CaseData $base
     * @param list<array{location: 'path'|'query'|'headers'|'cookies'|'querystring'|'body', name: string, schema: array<string, mixed>, style: string, mediaType: string, encoding: 'json'|'form'|'raw'|'sequence', unnamed: null|array{value: mixed}, named: array<string, array{value: mixed}>}> $parts
     * @return CaseData
     */
    private function apply(array $base, array $parts, ?string $name): array
    {
        $case = $base;
        foreach ($parts as $part) {
            $example = $name === null ? $part['unnamed'] : ($part['named'][$name] ?? $part['unnamed']);
            if ($example === null) {
                continue;
            }
            if ($part['location'] === 'body') {
                // A sequence written out as text is the payload itself.
                $encoding = $part['encoding'] === 'sequence' && is_string($example['value']) ? 'raw' : $part['encoding'];
                $case['body'] = ['mediaType' => $part['mediaType'], 'encoding' => $encoding, 'value' => $this->requestSchemas->value($example['value'], $part['schema'])];

                continue;
            }
            if ($part['location'] === 'querystring') {
                if ($part['encoding'] === 'sequence') {
                    throw new \LogicException('A query string is never a sequence');
                }
                if ($part['encoding'] === 'raw' && !is_string($example['value'])) {
                    throw new UnsupportedGeneration(sprintf('Example of parameter "%s" must be a string for media type "%s"', $part['name'], $part['mediaType']));
                }
                $case['querystring'] = ['name' => $part['name'], 'mediaType' => $part['mediaType'], 'encoding' => $part['encoding'], 'value' => $this->requestSchemas->value($example['value'], $part['schema'])];

                continue;
            }
            if ($part['location'] === 'query') {
                $case['query'] = array_merge($case['query'], [$part['name'] => $part['style'] === 'deepObject'
                    ? DeepObjects::wireValue($example['value'])
                    : $this->wireValue($example['value'], $part['schema'], $part['name'])]);

                continue;
            }
            $case[$part['location']] = array_merge($case[$part['location']], [$part['name'] => $this->wireValue($example['value'], $part['schema'], $part['name'])]);
        }

        return $case;
    }

    /**
     * @param array<string, mixed> $schema
     * @return string|list<string>|array<string, string>
     */
    private function wireValue(mixed $value, array $schema, string $parameter): string|array
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(fn(mixed $item): string => $this->scalar($item, $parameter), $value);
            }
            if (($schema['type'] ?? null) === 'array') {
                throw new UnsupportedGeneration(sprintf('Example of parameter "%s" must be a list for an array schema', $parameter));
            }
            $result = [];
            /** @var mixed $item */
            foreach ($value as $key => $item) {
                $result[(string) $key] = $this->scalar($item, $parameter);
            }

            return $result;
        }

        return $this->scalar($value, $parameter);
    }

    private function scalar(mixed $value, string $parameter): string
    {
        return WireValue::of($value)
            ?? throw new UnsupportedGeneration(sprintf('Example of parameter "%s" must be a scalar, a list of scalars, or a map of scalars', $parameter));
    }
}
