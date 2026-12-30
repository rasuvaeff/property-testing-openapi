<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile;

use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Probe;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Compiles the supported, constructive subset of composition keywords.
 *
 * @internal
 */
final readonly class CompositionArbitraries
{
    /** A conjunction nested deeper than this is read by its own keywords. */
    private const int CONJUNCTION_DEPTH = 8;

    private UnionBranches $unions;

    public function __construct(
        private SchemaArbitraryCompiler $compiler,
        private SchemaFacts $facts,
        private Definitions $definitions,
    ) {
        $this->unions = new UnionBranches($facts);
    }

    /**
     * @param array<string, mixed> $schema
     * @return null|ArbitraryInterface<mixed>
     */
    public function combinator(array $schema): ?ArbitraryInterface
    {
        foreach (['anyOf', 'oneOf', 'allOf'] as $keyword) {
            if (!array_key_exists($keyword, $schema)) {
                continue;
            }
            $schemas = $this->schemaBranches($schema[$keyword], $keyword);

            if ($keyword === 'allOf') {
                foreach ($schemas as $branch) {
                    if (array_key_exists('unevaluatedProperties', $branch) || array_key_exists('unevaluatedItems', $branch)) {
                        throw UnsupportedGeneration::forSchema('unevaluated keywords inside allOf branches are outside the constructive subset');
                    }
                }
                foreach (['unevaluatedProperties', 'unevaluatedItems'] as $closure) {
                    if (array_key_exists($closure, $schema)) {
                        $schemas[] = [$closure => $schema[$closure]];
                    }
                }
                // Assertions beside `allOf` are one more member of the same
                // conjunction — the shape the contract itself compiles a 3.1
                // `$ref` with siblings into, a hoisted `type` included (#153).
                $siblings = Annotations::strip($schema);
                unset($siblings['allOf'], $siblings['unevaluatedProperties'], $siblings['unevaluatedItems']);
                if ($siblings !== []) {
                    $schemas[] = $siblings;
                }
                [$schemas, $inlined] = $this->inlineReferences($schemas);

                return $this->definitions->inlining($inlined, fn(): ArbitraryInterface => $this->compiler->compile($this->mergeAllOf($schemas)));
            }
            $siblings = $this->assertionsBeside($schema, $keyword);
            if ($siblings !== []) {
                return $this->distributed($keyword, $schemas, $siblings);
            }
            $tagged = false;
            if ($keyword === 'oneOf' && !$this->areDisjoint($schemas) && !($tagged = $this->areTagged($schemas))) {
                $numeric = $this->integerAndNumberBranches($schemas);
                if ($numeric === null) {
                    return $this->separatedOneOf($schemas);
                }

                return $this->numericOneOf($schemas, $numeric[0], $numeric[1]);
            }

            $pairs = [];
            foreach ($schemas as $branch) {
                if ($this->isLeftOut($branch, $schemas)) {
                    continue;
                }

                try {
                    $pairs[] = [1, $this->compiler->compile($branch)];
                } catch (Unproducible) {
                    // The leaf of a recursive def: the branch that would hold
                    // more of it is skipped, the others still choose.
                }
            }
            if ($pairs === []) {
                throw new Unproducible($keyword);
            }
            if ($tagged || ($keyword === 'oneOf' && count(array_filter($schemas, $this->unions->admitsNull(...))) > 1)) {
                // The tag proves a drawn object valid against one branch only;
                // a `null` carries no tag, and two nullable branches both
                // admit it (#185).
                return $this->withoutNull($pairs);
            }

            return Gen::frequency($pairs);
        }

        return null;
    }

    /**
     * `null` is dropped, never judged: the filter terminates because every
     * branch draws something else, which the probe confirms.
     *
     * @param non-empty-list<array{int, ArbitraryInterface<mixed>}> $pairs
     * @return ArbitraryInterface<mixed>
     */
    private function withoutNull(array $pairs): ArbitraryInterface
    {
        $kept = Gen::filter(Gen::frequency($pairs), static fn(mixed $value): bool => $value !== null);
        if (!Probe::yields($kept)) {
            throw UnsupportedGeneration::forSchema('oneOf branches yield only null, which matches every nullable branch');
        }

        return $kept;
    }

    /**
     * The one overlap `oneOf` can carry between branches of different
     * declared types: a single `integer` branch beside a single `number`
     * branch, every other branch disjoint from both. `[$integerIndex,
     * $numberIndex]`, or `null` for any other overlap.
     *
     * @param list<array<string, mixed>> $branches
     * @return null|array{int, int}
     */
    private function integerAndNumberBranches(array $branches): ?array
    {
        $byType = [];
        foreach ($branches as $index => $branch) {
            $types = $this->facts->types($branch['type'] ?? null);
            if ($types === null || count($types) !== 1) {
                return null;
            }
            $byType[$types[0]][] = $index;
        }
        foreach ($byType as $indexes) {
            if (count($indexes) !== 1) {
                return null;
            }
        }
        if (!isset($byType['integer'], $byType['number'])) {
            return null;
        }

        return [$byType['integer'][0], $byType['number'][0]];
    }

    /**
     * `oneOf` over an `integer` and a `number` branch. Every integer is also
     * a number, and JSON Schema reads `1.0` as an integer, so a value is
     * valid only when exactly one branch admits it: a non-integral float, or
     * an integer the number branch's own keywords reject (#121). The number
     * branch is generated without integral values; the integer branch keeps
     * only what the number branch's bounds and multiple refuse. A branch
     * left with nothing is left out, and the union is refused when both are.
     * A number branch that carries a keyword this cannot read is refused,
     * because an integer it may admit cannot be told from one it does not.
     *
     * @param list<array<string, mixed>> $branches
     * @return ArbitraryInterface<mixed>
     */
    private function numericOneOf(array $branches, int $integerIndex, int $numberIndex): ArbitraryInterface
    {
        $number = $branches[$numberIndex];
        foreach (array_keys($number) as $keyword) {
            if (!Annotations::is($keyword) && !in_array($keyword, ['type', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf'], strict: true)) {
                throw UnsupportedGeneration::forSchema(sprintf('oneOf over integer and number cannot read number keyword "%s" to keep the branches apart', $keyword));
            }
        }
        $pairs = [];
        $numeric = 0;
        foreach ($branches as $index => $branch) {
            if ($index === $numberIndex) {
                $kept = Gen::filter($this->compiler->compile($branch), static fn(mixed $value): bool => is_float($value) && floor($value) !== $value);
            } elseif ($index === $integerIndex) {
                $kept = Gen::filter($this->compiler->compile($branch), fn(mixed $value): bool => is_int($value) && !$this->numberBranchAdmits($value, $number));
            } else {
                $pairs[] = [1, $this->compiler->compile($branch)];

                continue;
            }
            if (Probe::yields($kept)) {
                $pairs[] = [1, $kept];
                ++$numeric;
            }
        }
        if ($numeric === 0) {
            throw UnsupportedGeneration::forSchema('oneOf over integer and number admits no value exactly one branch accepts');
        }

        return Gen::frequency($pairs);
    }

    /** @param array<string, mixed> $number */
    private function numberBranchAdmits(int $value, array $number): bool
    {
        $number = SchemaFacts::exclusiveBounds($number, integer: false);
        $minimum = $this->facts->numberBound($number, 'minimum', -INF);
        $maximum = $this->facts->numberBound($number, 'maximum', INF);
        if ($value < $minimum || $value > $maximum) {
            return false;
        }
        if ((($number['exclusiveMinimum'] ?? false) === true && (float) $value === $minimum)
            || (($number['exclusiveMaximum'] ?? false) === true && (float) $value === $maximum)) {
            return false;
        }
        $multiple = $this->positiveNumber($number['multipleOf'] ?? null);

        // The contract's own verdict, never a copy of it: the copy this held
        // was the float rule the contract left in 0.12.1, and it disagreed
        // on 4670 of the integers in ±100000 for `0.7` (#132).
        return $multiple === null || SchemaCheck::isMultipleOf($value, $multiple);
    }

    private function positiveNumber(mixed $value): int|float|null
    {
        return (is_int($value) || is_float($value)) && $value > 0 ? $value : null;
    }

    /**
     * @param array<string, mixed> $schema
     * @return ArbitraryInterface<mixed>
     */
    public function not(array $schema): ArbitraryInterface
    {
        if (!is_array($schema['not']) || ($schema['not'] !== [] && array_is_list($schema['not']))) {
            throw UnsupportedGeneration::forSchema('not must be a schema object');
        }
        /** @var array<string, mixed> $forbidden */
        $forbidden = $schema['not'];
        $this->assertNotSchema($forbidden);
        unset($schema['not']);
        $this->assertNotLeavesAType($schema, $forbidden);
        $source = $this->compiler->compile($schema);
        if (array_key_exists('const', $schema) && array_key_exists('const', $forbidden)
            && $schema['const'] === $forbidden['const']) {
            throw UnsupportedGeneration::forSchema('not excludes the only const value');
        }
        if (array_key_exists('enum', $schema) && is_array($schema['enum'])
            && array_key_exists('enum', $forbidden) && is_array($forbidden['enum'])
            && $this->enumIsFullyExcluded(array_values($schema['enum']), array_values($forbidden['enum']))) {
            throw UnsupportedGeneration::forSchema('not excludes every enum value');
        }

        $emptyTypes = $this->emptyContainerTypes($schema);

        $kept = Gen::filter($source, fn(mixed $value): bool => !$this->matchesNot($value, $forbidden, $emptyTypes));
        if (!Probe::yields($kept)) {
            // `minimum: 0, maximum: 1, not: {enum: [0, 1]}`: a run-time
            // exhaustion is a defect here, so the filter is probed now (#185).
            throw UnsupportedGeneration::forSchema('not excludes every value the source schema can generate');
        }

        return $kept;
    }

    /** @param array<string, mixed> $schema */
    private function assertNotSchema(array $schema): void
    {
        $allowed = ['const' => true, 'enum' => true, 'type' => true];
        foreach (array_keys($schema) as $keyword) {
            if (!isset($allowed[$keyword])) {
                throw UnsupportedGeneration::forSchema(sprintf('not keyword "%s" is outside the supported subset', $keyword));
            }
        }
        if ($schema === [] || (array_key_exists('const', $schema) && array_key_exists('enum', $schema))) {
            throw UnsupportedGeneration::forSchema('not cannot combine const and enum');
        }
        if (array_key_exists('enum', $schema)
            && (!is_array($schema['enum']) || $schema['enum'] === [] || !array_is_list($schema['enum']))
        ) {
            throw UnsupportedGeneration::forSchema('not enum must be a non-empty list');
        }
        if (array_key_exists('type', $schema) && (($types = $this->facts->types($schema['type'])) === null || $types === [])) {
            throw UnsupportedGeneration::forSchema('not type must be a string or list of strings');
        }
        if (array_key_exists('type', $schema)) {
            /** @var list<string> $types */
            $types = $this->facts->types($schema['type']) ?? [];
            foreach ($types as $type) {
                if (!in_array($type, ['array', 'boolean', 'integer', 'null', 'number', 'object', 'string'], strict: true)) {
                    throw UnsupportedGeneration::forSchema(sprintf('not type "%s" is not supported', $type));
                }
            }
        }
    }

    /**
     * A `not` that is a pure type predicate must leave at least one declared
     * (or structurally implied) type of the source, or it rejects every value.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $forbidden
     */
    private function assertNotLeavesAType(array $schema, array $forbidden): void
    {
        if (array_key_exists('const', $forbidden) || array_key_exists('enum', $forbidden)) {
            return;
        }
        $forbiddenTypes = $this->facts->types($forbidden['type'] ?? null) ?? [];
        $sourceTypes = $this->facts->types($schema['type'] ?? null) ?? match (true) {
            array_key_exists('properties', $schema) => ['object'],
            array_key_exists('items', $schema) => ['array'],
            default => null,
        };
        if ($sourceTypes === null || $sourceTypes === []) {
            return;
        }
        foreach ($sourceTypes as $type) {
            $covered = in_array($type, $forbiddenTypes, strict: true) || ($type === 'integer' && in_array('number', $forbiddenTypes, strict: true));
            if (!$covered) {
                return;
            }
        }

        throw UnsupportedGeneration::forSchema('not excludes every value of the declared type');
    }

    /** @param list<mixed> $allowed @param list<mixed> $forbidden */
    private function enumIsFullyExcluded(array $allowed, array $forbidden): bool
    {
        foreach (array_keys($allowed) as $index) {
            if (!in_array($allowed[$index], $forbidden, strict: true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The types an empty PHP array may stand for under the source schema.
     *
     * `[]` is both the empty array and the empty object, so its type comes
     * from the schema that produced it, not from the value (#146). A source
     * that declares only one of the two settles it; otherwise both count.
     *
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function emptyContainerTypes(array $schema): array
    {
        $declared = $this->facts->types($schema['type'] ?? null) ?? match (true) {
            array_key_exists('properties', $schema) => ['object'],
            array_key_exists('items', $schema) => ['array'],
            default => [],
        };
        $array = in_array('array', $declared, strict: true);
        $object = in_array('object', $declared, strict: true);

        return match (true) {
            $array && !$object => ['array'],
            $object && !$array => ['object'],
            default => ['array', 'object'],
        };
    }

    /**
     * @param array<string, mixed> $schema
     * @param list<string> $emptyTypes
     */
    private function matchesNot(mixed $value, array $schema, array $emptyTypes): bool
    {
        if (array_key_exists('const', $schema)) {
            return $value === $schema['const'];
        }
        if (array_key_exists('enum', $schema)) {
            $enumValue = $schema['enum'];
            if (!is_array($enumValue)) {
                throw new \LogicException('not enum predicate has an invalid shape');
            }
            /** @var list<mixed> $enum */
            $enum = array_values($enumValue);

            return in_array($value, $enum, strict: true);
        }
        $types = $this->facts->types($schema['type'] ?? null);
        if ($types === null) {
            throw new \LogicException('not predicate has no supported assertion');
        }
        foreach ($types as $type) {
            if ($value === [] ? in_array($type, $emptyTypes, strict: true) : ($this->valueType($value) === $type || ($type === 'number' && is_int($value)))) {
                return true;
            }
        }

        return false;
    }

    private function valueType(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) && array_is_list($value) => 'array',
            is_array($value) => 'object',
            default => throw new \LogicException('Generated value is not JSON-compatible'),
        };
    }

    /**
     * @param list<array<string, mixed>> $branches
     * @return array<string, mixed>
     */
    public function mergeAllOf(array $branches): array
    {
        $merged = [];
        $required = [];
        $properties = [];
        // allOf is an intersection, so null survives only where every branch
        // admits it; OAS 3.0 spells a branch's silence as `nullable: false`.
        // Branch lists reach here non-empty — schemaBranches() rejects `[]`.
        $nullable = true;
        foreach ($branches as $branch) {
            if (array_key_exists('type', $branch) && array_key_exists('type', $merged) && $branch['type'] !== $merged['type']) {
                $types = $this->typesInCommon($merged['type'], $branch['type']);
                if ($types === null || $types === []) {
                    throw UnsupportedGeneration::forSchema('allOf branches have conflicting types');
                }
                $merged['type'] = $types;
                $branch['type'] = $types;
            }
            if (($branch['nullable'] ?? false) !== true) {
                $nullable = false;
            }
            $merged = $this->mergeKeywords($merged, $branch);
            $required = array_replace($required, $this->requiredOf($branch));
            $properties = $this->mergeProperties($properties, $branch);
        }
        if ($nullable) {
            $merged['nullable'] = true;
        }
        if ($properties !== []) {
            $merged['properties'] = $properties;
        }
        if ($required !== []) {
            $merged['required'] = array_keys($required);
        }
        $this->assertAdditionalPropertiesAdmitSiblings($branches, array_keys($properties));
        if (array_key_exists('prefixItems', $merged)) {
            foreach ($branches as $branch) {
                if (array_key_exists('items', $branch) && ($branch['prefixItems'] ?? []) !== $merged['prefixItems']) {
                    throw UnsupportedGeneration::forSchema('allOf items cannot be moved across sibling prefixItems');
                }
            }
        }

        return $merged;
    }

    /**
     * Every keyword of the branch but `required`, `properties` and
     * `nullable`, which merge by their own rules: a keyword the merged schema
     * lacks is taken, an equal one kept, a differing annotation left as the
     * first one, and a differing bound intersected.
     *
     * @param array<string, mixed> $merged
     * @param array<string, mixed> $branch
     * @return array<string, mixed>
     */
    private function mergeKeywords(array $merged, array $branch): array
    {
        foreach (array_keys($branch) as $key) {
            if (in_array($key, ['required', 'properties', 'nullable'], strict: true)) {
                continue;
            }
            if (array_key_exists($key, $merged) && $merged[$key] !== $branch[$key]) {
                if (Annotations::is($key)) {
                    // An annotation describes; two that differ do not
                    // conflict, and the first one stays (#153).
                    continue;
                }
                $merged[$key] = $key === 'enum' ? $this->commonLiterals($merged[$key], $branch[$key]) : $this->intersectBound($key, $merged[$key], $branch[$key], $merged, $branch);

                continue;
            }
            $merged = array_merge($merged, [$key => $branch[$key]]);
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $branch
     * @return array<string, true> the branch's required names as keys
     */
    private function requiredOf(array $branch): array
    {
        if (!isset($branch['required'])) {
            return [];
        }
        if (!is_array($branch['required']) || !array_is_list($branch['required'])) {
            throw UnsupportedGeneration::forSchema('allOf required must be a list');
        }
        $required = [];
        foreach (array_keys($branch['required']) as $index) {
            /** @var mixed $name */
            $name = $branch['required'][$index];
            if (!is_string($name)) {
                throw UnsupportedGeneration::forSchema('allOf required must contain property names');
            }
            $required[$name] = true;
        }

        return $required;
    }

    /**
     * The branch's properties merged into those of the branches before it: a
     * property both declare is the `allOf` of the two.
     *
     * @param array<string, mixed> $properties
     * @param array<string, mixed> $branch
     * @return array<string, mixed>
     */
    private function mergeProperties(array $properties, array $branch): array
    {
        if (!isset($branch['properties'])) {
            return $properties;
        }
        if (!is_array($branch['properties']) || ($branch['properties'] !== [] && array_is_list($branch['properties']))) {
            throw UnsupportedGeneration::forSchema('allOf properties must be an object');
        }
        /** @var array<string, mixed> $propertyMap */
        $propertyMap = $this->facts->schemaObject($branch['properties'], 'allOf properties must be an object');
        foreach (array_keys($propertyMap) as $name) {
            if (!is_array($propertyMap[$name]) || ($propertyMap[$name] !== [] && array_is_list($propertyMap[$name]))) {
                throw UnsupportedGeneration::forSchema('allOf properties must contain schema objects');
            }
            /** @var array<string, mixed> $property */
            $property = $propertyMap[$name];
            if (isset($properties[$name])) {
                /** @var array<string, mixed> $existing */
                $existing = $properties[$name];
                $properties[$name] = $this->mergeAllOf([$existing, $property]);
            } else {
                $properties[$name] = $property;
            }
        }

        return $properties;
    }

    /**
     * The members both lists carry, in the order of the first.
     *
     * @return non-empty-list<mixed>
     */
    private function commonLiterals(mixed $left, mixed $right): array
    {
        $right = is_array($right) ? array_map(SchemaFacts::literalKey(...), $right) : [];
        $common = array_values(array_filter(
            is_array($left) ? $left : [],
            static fn(mixed $member): bool => SchemaFacts::literalKey($member) !== null && in_array(SchemaFacts::literalKey($member), $right, strict: true),
        ));

        return $common === [] ? throw UnsupportedGeneration::forSchema('allOf constraint "enum" cannot be merged safely') : $common;
    }

    /**
     * Two branches bounding the same quantity from the same side are both
     * met by the tighter bound: `minimum: 1` and `minimum: 5` is `minimum: 5`
     * (#153). Only plain inclusive bounds are intersected — beside an OAS 3.0
     * boolean `exclusiveMinimum`/`exclusiveMaximum` the tighter bound may be
     * the exclusive one, and that stays a refusal.
     *
     * @param array<string, mixed> $merged
     * @param array<string, mixed> $branch
     */
    private function intersectBound(string $key, mixed $current, mixed $candidate, array $merged, array $branch): int|float
    {
        $lower = in_array($key, ['minimum', 'minLength', 'minItems', 'minProperties'], strict: true);
        $upper = in_array($key, ['maximum', 'maxLength', 'maxItems', 'maxProperties'], strict: true);
        $numeric = (is_int($current) || is_float($current)) && (is_int($candidate) || is_float($candidate));
        $exclusive = array_key_exists('exclusiveMinimum', $merged) || array_key_exists('exclusiveMaximum', $merged)
            || array_key_exists('exclusiveMinimum', $branch) || array_key_exists('exclusiveMaximum', $branch);
        if (!$lower && !$upper || !$numeric || $exclusive) {
            throw UnsupportedGeneration::forSchema(sprintf('allOf constraint "%s" cannot be merged safely', $key));
        }

        return $lower ? max($current, $candidate) : min($current, $candidate);
    }

    /**
     * The validator checks every branch on its own, so a branch that bounds
     * additional properties would reject the properties its siblings add.
     *
     * @param list<array<string, mixed>> $branches
     * @param list<string> $names
     */
    private function assertAdditionalPropertiesAdmitSiblings(array $branches, array $names): void
    {
        foreach ($branches as $branch) {
            if (!array_key_exists('additionalProperties', $branch) || $branch['additionalProperties'] === true) {
                continue;
            }
            $declared = $this->facts->schemaObject($branch['properties'] ?? [], 'allOf properties must be an object');
            foreach ($names as $name) {
                if (!array_key_exists($name, $declared)) {
                    throw UnsupportedGeneration::forSchema(sprintf('allOf branch bounding additionalProperties cannot admit sibling property "%s"', $name));
                }
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function schemaBranches(mixed $value, string $keyword): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw UnsupportedGeneration::forSchema(sprintf('%s must be a non-empty list', $keyword));
        }
        $schemas = [];
        foreach (array_keys($value) as $index) {
            /** @var mixed $branchValue */
            $branchValue = $value[$index];
            if (!is_array($branchValue) || ($branchValue !== [] && array_is_list($branchValue))) {
                throw UnsupportedGeneration::forSchema(sprintf('%s branches must be schema objects', $keyword));
            }
            /** @var array<string, mixed> $branch */
            $branch = $branchValue;
            $schemas[] = $branch;
        }

        return $schemas;
    }

    /**
     * A member of a conjunction that is a reference into the schema's
     * `$defs` — the contract's form for a 3.1 `$ref` with asserting siblings
     * — is merged as the def's body: the conjunction is what the generated
     * value has to satisfy, and a reference to a def is that def. The names
     * inlined are reported so a body that puts itself into its own
     * conjunction is refused rather than inlined without end.
     *
     * @param list<array<string, mixed>> $branches
     * @return array{list<array<string, mixed>>, list<string>}
     */
    private function inlineReferences(array $branches): array
    {
        $inlined = [];
        foreach ($branches as $index => $branch) {
            if (array_key_exists('$ref', $branch)) {
                [$name, $body] = $this->definitions->target($branch['$ref']);
                $branches[$index] = $body;
                $inlined[] = $name;
            }
        }

        return [$branches, $inlined];
    }

    /**
     * Whether no value can satisfy two of the branches, knowable from their
     * declared types alone. `integer` and `number` are one class here: every
     * integer is also a number, so a branch of each is not a disjoint pair
     * but an overlap the checked `oneOf` path has to resolve (#121).
     *
     * @param list<array<string, mixed>> $branches
     */
    private function areDisjoint(array $branches): bool
    {
        $seen = [];
        foreach ($branches as $branch) {
            $types = $this->facts->types($branch['type'] ?? null);
            if ($types === null || count($types) !== 1) {
                return false;
            }
            $class = $types[0] === 'integer' ? 'number' : $types[0];
            if (isset($seen[$class])) {
                return false;
            }
            $seen[$class] = true;
        }

        return true;
    }

    /**
     * Whether the branches are objects told apart by one property: a
     * property every branch requires and pins with a `const` or an `enum`,
     * and no two branches admit the same value of (#167). A value drawn from
     * one branch carries one of its own values there, which every other
     * branch rejects — so it is valid against exactly one branch, which is
     * what `oneOf` asks, without a filter. A branch that is a reference into
     * `$defs` is read through it; a branch the property cannot be read off
     * (an `allOf`, a nested `oneOf`) keeps the union refused.
     *
     * @param list<array<string, mixed>> $branches
     */
    private function areTagged(array $branches): bool
    {
        $tags = [];
        foreach ($branches as $index => $branch) {
            if (array_key_exists('$ref', $branch)) {
                $branch = $this->definitions->target($branch['$ref'])[1];
            }
            $tags[$index] = $this->pinnedProperties($branch);
        }
        $candidates = array_keys($tags[0] ?? []);
        foreach ($candidates as $name) {
            $seen = [];
            foreach ($tags as $pinned) {
                if (!array_key_exists($name, $pinned)) {
                    continue 2;
                }
                foreach ($pinned[$name] as $key) {
                    if (isset($seen[$key])) {
                        continue 3;
                    }
                }
                foreach ($pinned[$name] as $key) {
                    $seen[$key] = true;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * The required properties of an object schema that a `const` or an
     * `enum` pins to a finite set of values, by name.
     *
     * @param array<string, mixed> $schema
     * @return array<string, list<string>> the comparable key of each value
     */
    private function pinnedProperties(array $schema): array
    {
        $required = $schema['required'] ?? null;
        $properties = $schema['properties'] ?? null;
        if (!SchemaShape::isObject($schema) || !is_array($required) || !is_array($properties)) {
            return [];
        }
        $pinned = [];
        /** @var mixed $name */
        foreach ($required as $name) {
            if (!is_string($name) || !is_array($properties[$name] ?? null)) {
                continue;
            }
            /** @var array<array-key, mixed> $property */
            $property = $properties[$name];
            $values = array_key_exists('const', $property) ? [$property['const']] : $this->members($property['enum'] ?? null);
            if ($values === null) {
                continue;
            }
            $keys = [];
            /** @var mixed $value */
            foreach ($values as $value) {
                $key = SchemaFacts::literalKey($value);
                if ($key === null) {
                    continue 2;
                }
                $keys[] = $key;
            }
            $pinned[$name] = $keys;
        }

        return $pinned;
    }

    /** @return null|non-empty-list<mixed> */
    private function members(mixed $enum): ?array
    {
        return is_array($enum) && $enum !== [] ? array_values($enum) : null;
    }

    /**
     * A branch that would unfold more definitions past the last level, beside
     * one that would not.
     *
     * @param array<string, mixed> $branch
     * @param list<array<string, mixed>> $branches
     */
    private function isLeftOut(array $branch, array $branches): bool
    {
        return $this->definitions->isSpared($branch)
            && array_filter($branches, fn(array $other): bool => !$this->definitions->isSpared($other)) !== [];
    }

    /**
     * What a union asserts beside its branches. OAS 3.0 reads `nullable` as
     * part of `type`, so without one it says nothing; the directions are read
     * by the object that holds the schema.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function assertionsBeside(array $schema, string $keyword): array
    {
        $siblings = Annotations::strip($schema);
        unset($siblings[$keyword], $siblings['readOnly'], $siblings['writeOnly']);
        if (!array_key_exists('type', $siblings)) {
            unset($siblings['nullable']);
        }

        return $siblings;
    }

    /**
     * A union beside other assertions, as the union of the conjunctions: a
     * value satisfies `{type, properties, anyOf: [a, b]}` exactly when it
     * satisfies the rest together with `a` or with `b`. A branch of another
     * type is left out, since no value satisfies both.
     *
     * @param list<array<string, mixed>> $branches
     * @param array<string, mixed> $siblings
     * @return ArbitraryInterface<mixed>
     */
    private function distributed(string $keyword, array $branches, array $siblings): ArbitraryInterface
    {
        [$branches, $inlined] = $this->inlineReferences($branches);
        $merged = [];
        foreach ($branches as $branch) {
            if ($this->typesInCommon($siblings['type'] ?? null, $branch['type'] ?? null) !== []) {
                $merged[] = $this->mergeAllOf([$siblings, $branch]);
            }
        }
        if ($merged === []) {
            throw UnsupportedGeneration::forSchema(sprintf('%s admits no value of the type declared beside it', $keyword));
        }

        return $this->definitions->inlining($inlined, fn(): ArbitraryInterface => $this->compiler->compile([$keyword => $merged]));
    }

    /**
     * The types two schemas share, `null` when neither declares one: an
     * integer is also a number.
     *
     * @return null|string|list<string>
     */
    private function typesInCommon(mixed $left, mixed $right): string|array|null
    {
        if ($left === $right || $right === null) {
            return is_string($left) ? $left : $this->facts->types($left);
        }
        if ($left === null) {
            return is_string($right) ? $right : $this->facts->types($right);
        }
        $left = $this->facts->types($left) ?? [];
        $right = $this->facts->types($right) ?? [];
        $common = [];
        foreach ([[$left, $right], [$right, $left]] as [$types, $others]) {
            foreach ($types as $type) {
                if (in_array($type, $others, strict: true) || ($type === 'integer' && in_array('number', $others, strict: true))) {
                    $common[$type] = $type;
                }
            }
        }

        return count($common) === 1 ? array_values($common)[0] : array_values($common);
    }

    /**
     * `oneOf` over branches that no single property tells apart: every pair
     * is separated on its own, by a type, a literal, a member the other branch
     * forbids, or a member the other branch requires and this one leaves out
     * ({@see UnionBranches::separation()}). A value of one branch is then
     * refused by every other, which is what `oneOf` asks, without a filter.
     *
     * @param list<array<string, mixed>> $branches
     * @return ArbitraryInterface<mixed>
     */
    private function separatedOneOf(array $branches): ArbitraryInterface
    {
        $views = array_map($this->conjoined(...), $branches);
        $pairs = [];
        $nullable = 0;
        foreach ($branches as $index => $branch) {
            $absent = [];
            foreach ($views as $other => [$view]) {
                if ($other === $index) {
                    continue;
                }
                $names = $this->unions->separation($views[$index][0], $view);
                if ($names === null) {
                    throw UnsupportedGeneration::forSchema('oneOf branches must be provably disjoint');
                }
                $absent = [...$absent, ...$names];
            }
            if ($this->isLeftOut($branch, $branches)) {
                continue;
            }
            [$view, $inlined] = $views[$index];
            $nullable += $this->unions->admitsNull($view) ? 1 : 0;

            try {
                $pairs[] = [1, $absent === []
                    ? $this->compiler->compile($branch)
                    : $this->definitions->inlining($inlined, fn(): ArbitraryInterface => $this->compiler->objectWithout($view, array_values(array_unique($absent))))];
            } catch (Unproducible) {
                // As in any other union, the leaf of a recursive def.
            }
        }
        if ($pairs === []) {
            throw new Unproducible('oneOf');
        }

        // A `null` carries no member to tell it by, and two branches admit it.
        return $nullable > 1 ? $this->withoutNull($pairs) : Gen::frequency($pairs);
    }

    /**
     * The branch with its references and its `allOf` put together, for the
     * proof to read, and the definitions that went into it. A conjunction that
     * cannot be merged is read by what stands beside it.
     *
     * @param array<string, mixed> $branch
     * @return array{array<string, mixed>, list<string>}
     */
    private function conjoined(array $branch, int $depth = 0): array
    {
        [$branches, $inlined] = $this->inlineReferences([$branch]);
        $branch = $branches[0] ?? $branch;
        if (!array_key_exists('allOf', $branch) || $depth > self::CONJUNCTION_DEPTH) {
            return [$branch, $inlined];
        }
        $rest = Annotations::strip($branch);
        unset($rest['allOf']);
        $members = [];
        foreach ($this->schemaBranches($branch['allOf'], 'allOf') as $member) {
            [$member, $names] = $this->conjoined($member, $depth + 1);
            $members[] = $member;
            $inlined = [...$inlined, ...$names];
        }

        try {
            return [$this->mergeAllOf($rest === [] ? $members : [...$members, $rest]), array_values(array_unique($inlined))];
        } catch (UnsupportedGeneration) {
            return [$branch, []];
        }
    }
}
