<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Finds the parameter (or body) each misuse category invalidates.
 *
 * Only {@see missingRequired()} asks whether a parameter is required: an
 * optional one cannot be omitted into invalidity. Every other category writes
 * an invalid value over a parameter the case then carries, and a present
 * optional parameter is validated against its schema exactly as a required
 * one is (#93) — so those categories consider every parameter, in declaration
 * order.
 *
 * Each method answers with *every* eligible target rather than the first, and
 * the arbitrary draws among them. Returning the first made the choice
 * deterministic and position-based: an operation declaring `per_page` and
 * `page`, both bounded, had all of its `boundary` cases land on `per_page`,
 * and swapping the two entries in the document swapped which bound was ever
 * checked (#99). The list is in declaration order, so shrinking converges on
 * the first eligible target.
 *
 * A witness is offered, not asserted: every candidate is put to
 * {@see WitnessCheck} by {@see TextWitness}, which keeps it only if the schema rejects it and the
 * schema without the category's keywords accepts it. The witness therefore
 * earns the category it is recorded under instead of being assumed to (#102).
 *
 * @internal
 *
 * @psalm-import-type Kind from JsonBodyWitness
 * @psalm-import-type Witness from JsonBodyWitness
 * @psalm-type ValueTarget = array{location: 'path'|'query'|'header'|'cookie', name: string, invalid: string}|array{location: 'querystring', name: string, member: null|string, invalid: Witness}
 */
final readonly class ParameterTargets
{
    public function __construct(
        private SchemaProbe $probe = new SchemaProbe(),
        private TextWitness $witnesses = new TextWitness(),
        private QueryStringTargets $queryStrings = new QueryStringTargets(),
    ) {}

    /**
     * Every required component whose absence the validator can observe. A
     * path parameter is not one: dropping it from the case leaves the
     * template literal in the request target, which is a string like any
     * other to a `string` schema, so the category was generated and the
     * contract accepted a quarter of the "negative" cases (#118).
     *
     * @return non-empty-list<array{location: 'query'|'header'|'cookie'|'querystring'|'body', name: string}>
     */
    public function missingRequired(Operation $operation): array
    {
        $targets = [];
        foreach ($operation->parameters as $parameter) {
            if ($parameter['required'] && $parameter['in'] !== 'path') {
                $targets[] = ['location' => $parameter['in'], 'name' => $parameter['name']];
            }
        }
        if (($operation->requestBody['required'] ?? false) === true) {
            $targets[] = ['location' => 'body', 'name' => 'body'];
        }
        if ($targets === []) {
            throw new UnsupportedGeneration(sprintf('Operation "%s" has no required request component whose absence is observable to invalidate (a path parameter cannot be omitted)', $operation->key));
        }

        return $targets;
    }

    /** @return non-empty-list<ValueTarget> */
    public function typeMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'type', 'has no scalar parameter with a constructible type mismatch');
    }

    /** @return non-empty-list<ValueTarget> */
    public function enumMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'enum', 'has no scalar parameter with a constructible enum mismatch');
    }

    /** @return non-empty-list<ValueTarget> */
    public function constMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'const', 'has no scalar parameter with a constructible const mismatch');
    }

    /** @return non-empty-list<ValueTarget> */
    public function boundaryMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'boundary', 'has no numeric parameter with a constructible boundary mismatch');
    }

    /** @return non-empty-list<ValueTarget> */
    public function lengthMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'length', 'has no string parameter with a constructible length mismatch');
    }

    /** @return non-empty-list<ValueTarget> */
    public function patternMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'pattern', 'has no string parameter with a provable pattern counter-witness');
    }

    /** @return non-empty-list<ValueTarget> */
    public function formatMismatch(Operation $operation): array
    {
        return $this->valueTargets($operation, 'format', 'has no string parameter with a constructible format mismatch');
    }

    /**
     * @param Kind $kind
     * @param non-empty-string $missing
     * @return non-empty-list<ValueTarget>
     */
    private function valueTargets(Operation $operation, string $kind, string $missing): array
    {
        $targets = [];
        foreach ($operation->parameters as $parameter) {
            if ($parameter['in'] === 'querystring') {
                $targets = [...$targets, ...$this->queryStrings->find($operation, $parameter, $kind, fn(array $schema, bool $nonEmpty): ?string => $this->witnesses->find($schema, $kind, $operation->dialect, $nonEmpty))];

                continue;
            }
            // Under `style: cookie` nothing is escaped, and a witness with a
            // `;` in it would be two cookies rather than one invalid value.
            $isSendable = ParameterSchemas::isRawCookie($parameter['in'], $parameter['style']) ? ParameterSchemas::isCookieSafe(...) : null;
            $wire = $this->witnesses->find($parameter['schema'], $kind, $operation->dialect, nonEmpty: $parameter['in'] === 'path', isSendable: $isSendable);
            if ($wire !== null) {
                $targets[] = ['location' => $parameter['in'], 'name' => $parameter['name'], 'invalid' => $wire];
            }
        }
        if ($targets === []) {
            throw new UnsupportedGeneration(sprintf('Operation "%s" %s%s', $operation->key, $missing, $this->unsupportedFormats($operation, $kind)));
        }

        return $targets;
    }

    /**
     * Names the declared formats this package holds no witness for, when the
     * `format` category found nothing.
     *
     * A refusal used to read the same whether the schemas declared no format
     * at all or declared one that cannot be disproved here — and those call
     * for opposite responses: the second is a gap in this package, and the
     * right answer to it is an issue rather than an edit to the document
     * (#103).
     *
     * @param Kind $kind
     */
    private function unsupportedFormats(Operation $operation, string $kind): string
    {
        if ($kind !== 'format') {
            return '';
        }
        $unsupported = [];
        foreach ($operation->parameters as $parameter) {
            $schemas = $parameter['in'] === 'querystring'
                ? array_column($this->queryStrings->textSchemas($parameter), 'schema')
                : [$parameter['schema']];
            foreach ($schemas as $schema) {
                $format = $this->probe->unsupportedFormat($schema);
                if ($format !== null) {
                    $unsupported[$format] = true;
                }
            }
        }
        if ($unsupported === []) {
            return '';
        }

        return sprintf('; no witness is held for format %s', implode(', ', array_map(
            static fn(string $format): string => sprintf('"%s"', $format),
            array_keys($unsupported),
        )));
    }
}
