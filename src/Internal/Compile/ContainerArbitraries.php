<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile;

use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\AnyValue;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Probe;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Compiles the array and object schema sections.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 * @psalm-import-type Subschema from SchemaShape
 */
final readonly class ContainerArbitraries
{
    /**
     * A span this wide no longer fits an integer once the doubles that
     * measure it are rounded: 2^63 less a few ulps (1024 each there).
     */
    private const float UNBOUNDED_SPAN = 9_223_372_036_854_771_712.0;

    private const int MAX_COLLECTION_SIZE = 16;

    public function __construct(
        private SchemaArbitraryCompiler $compiler,
        private SchemaFacts $facts,
        private ?SchemaDirection $direction = null,
    ) {}

    /**
     * @param Schema $schema
     * @return ArbitraryInterface<list<mixed>>
     */
    public function array(array $schema): ArbitraryInterface
    {
        if (array_key_exists('prefixItems', $schema) || array_key_exists('contains', $schema) || array_key_exists('unevaluatedItems', $schema)) {
            return $this->extendedArray($schema);
        }
        $items = $schema['items'] ?? null;
        if (!is_array($items) || ($items !== [] && array_is_list($items))) {
            throw UnsupportedGeneration::forSchema('array items must be a schema object');
        }
        /** @var Schema $items */
        $min = $this->facts->nonNegativeInt($schema, 'minItems', 0);
        $max = $this->facts->budgeted($schema, 'maxItems', $min, self::MAX_COLLECTION_SIZE);
        if ($min > $max) {
            throw UnsupportedGeneration::forSchema('minItems exceeds maxItems or the generation budget');
        }

        try {
            $element = $this->compiler->compile($items);
        } catch (Unproducible $leaf) {
            // The leaf of a recursive def: the array that holds no more of
            // it ends the recursion — where the schema lets it be empty.
            if ($min > 0) {
                throw $leaf;
            }

            return Gen::constant(value: []);
        }
        if (($schema['uniqueItems'] ?? false) !== true) {
            return Gen::arrayOf($element, $min, $max);
        }
        $domain = $this->finiteDomain($items);
        if ($domain !== null && $domain < $min) {
            throw UnsupportedGeneration::forSchema('uniqueItems cannot fill minItems from the finite item domain');
        }

        return Gen::uniqueArrayOf($element, $min, $max);
    }

    /**
     * @param Schema $schema
     * @return ArbitraryInterface<list<mixed>>
     */
    private function extendedArray(array $schema): ArbitraryInterface
    {
        if (($schema['uniqueItems'] ?? false) === true) {
            throw UnsupportedGeneration::forSchema('uniqueItems with prefixItems, contains or unevaluatedItems is outside the constructive subset');
        }
        $prefix = $schema['prefixItems'] ?? [];
        if (!is_array($prefix) || !array_is_list($prefix)) {
            throw UnsupportedGeneration::forSchema('prefixItems must be a list of schemas');
        }
        $min = $this->facts->nonNegativeInt($schema, 'minItems', 0);
        $max = $this->facts->budgeted($schema, 'maxItems', $min, self::MAX_COLLECTION_SIZE);
        $tail = $this->subschema($schema['items'] ?? true, 'items');
        $contains = array_key_exists('contains', $schema) ? $this->subschema($schema['contains'], 'contains') : null;
        $unevaluated = array_key_exists('unevaluatedItems', $schema) ? $this->subschema($schema['unevaluatedItems'], 'unevaluatedItems') : true;
        if ($contains !== null) {
            if ($prefix !== []) {
                throw UnsupportedGeneration::forSchema('contains combined with prefixItems is outside the constructive subset');
            }
            $min = max($min, $this->facts->nonNegativeInt($schema, 'minContains', 1));
            $max = min($max, $this->facts->nonNegativeInt($schema, 'maxContains', self::MAX_COLLECTION_SIZE));
            if ($contains === false || $tail === false) {
                $max = 0;
            }
            // Every emitted element is a witness. This bounded subset avoids
            // predicting which filler values fail the membership schema.
            $tail = $this->intersection($tail, $contains);
        } elseif (!array_key_exists('items', $schema)) {
            $tail = $unevaluated;
        }
        if ($tail === false) {
            $max = min($max, count($prefix));
        }
        $positions = [];
        /** @var mixed $member */
        foreach ($prefix as $index => $member) {
            $position = $this->subschema($member, 'prefixItems');
            if ($position === false) {
                $max = min($max, $index);

                break;
            }
            if ($index >= $max) {
                break;
            }
            $positions[] = $this->compileSubschema($position);
        }
        if ($min > $max) {
            throw UnsupportedGeneration::forSchema('array bounds cannot be met by the constructive prefixItems/contains subset');
        }
        $tailArbitrary = $tail === false ? null : $this->compileSubschema($tail);
        $pairs = [];
        for ($length = $min; $length <= $max; ++$length) {
            $elements = array_slice($positions, 0, $length);
            while (count($elements) < $length) {
                if (!$tailArbitrary instanceof \Rasuvaeff\PropertyTesting\ArbitraryInterface) {
                    throw new \LogicException('Closed tuple exceeds its prefix');
                }
                $elements[] = $tailArbitrary;
            }
            $pairs[] = [1, $elements === [] ? Gen::constant(value: []) : Gen::tuple(...$elements)];
        }

        return Gen::frequency($pairs);
    }

    /** @return Subschema */
    private function subschema(mixed $value, string $keyword): bool|array
    {
        return is_bool($value) ? $value : $this->facts->schemaObject($value, sprintf('%s must be a boolean or schema object', $keyword));
    }

    /**
     * @param Subschema $schema
     * @return ArbitraryInterface<mixed>
     */
    private function compileSubschema(bool|array $schema): ArbitraryInterface
    {
        if ($schema === false) {
            /** @var ArbitraryInterface<mixed> $impossible */
            $impossible = Probe::impossible();

            return $impossible;
        }

        return $schema === true ? $this->additionalValue() : $this->compiler->compile($schema);
    }

    /**
     * @param Subschema $left
     * @param Subschema $right
     * @return Subschema
     */
    private function intersection(bool|array $left, bool|array $right): bool|array
    {
        if ($left === false || $right === false) {
            return false;
        }
        if ($left === true || $left === []) {
            return $right;
        }
        if ($right === true || $right === []) {
            return $left;
        }

        return ['allOf' => [$left, $right]];
    }

    /**
     * The number of distinct values an item schema can take when that number
     * is knowable from its shape alone.
     *
     * @param Schema $items
     */
    private function finiteDomain(array $items): ?int
    {
        if (array_key_exists('const', $items)) {
            return 1;
        }
        if (is_array($items['enum'] ?? null)) {
            /** @var array<array-key, mixed> $enum */
            $enum = $items['enum'];

            return count(array_unique(array_map(serialize(...), $enum)));
        }

        if (($items['type'] ?? null) === 'integer') {
            $items = SchemaFacts::exclusiveBounds($items, integer: true);
        }
        /** @var int|null $rawMinimum */
        $rawMinimum = $items['minimum'] ?? null;
        /** @var int|null $rawMaximum */
        $rawMaximum = $items['maximum'] ?? null;
        if (($items['type'] ?? null) === 'integer' && is_int($rawMinimum) && is_int($rawMaximum)) {
            // An upper bound on the domain, not its size: a multipleOf would
            // thin it further. Enough to refuse `minItems: 3` over `0..1`
            // before a run-time exhaustion does (#123).
            $minimum = $rawMinimum;
            $maximum = $rawMaximum;
            if ((float) $maximum - (float) $minimum >= self::UNBOUNDED_SPAN) {
                // The span would leave the integer range, and such a domain
                // is too large to bound a `uniqueItems` list anyway (#158).
                return null;
            }
            $excluded = ((($items['exclusiveMinimum'] ?? false) === true) ? 1 : 0) + ((($items['exclusiveMaximum'] ?? false) === true) ? 1 : 0);

            return max(0, $maximum - $minimum + 1 - $excluded);
        }

        return match ($items['type'] ?? null) {
            'boolean' => 2,
            'null' => 1,
            default => null,
        };
    }

    /**
     * @param Schema $schema
     * @param list<string> $excluded
     * @return ArbitraryInterface<mixed>
     */
    public function object(array $schema, array $excluded = []): ArbitraryInterface
    {
        $properties = $this->facts->schemaObject($schema['properties'] ?? [], 'object properties must be an object');
        $patterns = $this->facts->schemaObject($schema['patternProperties'] ?? [], 'patternProperties must be an object of schemas');
        $propertyNames = $this->propertyNames($schema);
        [$patterns, $patternArbitraries] = $this->patternKeys($patterns);
        $required = $schema['required'] ?? [];
        if (!is_array($required) || !array_is_list($required)) {
            throw UnsupportedGeneration::forSchema('required must be a list of property names');
        }
        $minProperties = $this->facts->nonNegativeInt($schema, 'minProperties', 0);
        $maxProperties = $this->facts->budgeted($schema, 'maxProperties', $minProperties, self::MAX_COLLECTION_SIZE);
        if ($minProperties > $maxProperties) {
            throw UnsupportedGeneration::forSchema('minProperties exceeds maxProperties or the generation budget');
        }
        /** @var array<string, true> $requiredNames */
        $requiredNames = [];
        foreach ($required as $name) {
            if (!is_string($name)) {
                throw UnsupportedGeneration::forSchema('required must contain property names');
            }
            $requiredNames[$name] = true;
        }
        [$shape, $reserved, $requiredNames] = $this->declaredMembers($properties, $patterns, $propertyNames, $requiredNames, $excluded);
        // The generation budget bounds what the generator adds, not what the
        // document declares: as a cap on declared members it refused an object
        // with more required ones than that, and never drew the optionals past
        // it.
        $declaredMaximum = $this->facts->nonNegativeInt($schema, 'maxProperties', PHP_INT_MAX);
        if (count($requiredNames) > $declaredMaximum) {
            throw UnsupportedGeneration::forSchema('required properties exceed maxProperties');
        }

        $additional = $this->facts->additionalPropertiesSchema($schema);
        if (!array_key_exists('additionalProperties', $schema) && array_key_exists('unevaluatedProperties', $schema)) {
            $additional = $this->subschema($schema['unevaluatedProperties'], 'unevaluatedProperties');
        }
        if ($additional === false && $patternArbitraries === [] && $minProperties > count($shape)) {
            throw UnsupportedGeneration::forSchema('minProperties requires additional properties, but additionalProperties is false');
        }
        // The declared optionals meet the cardinality by construction: an
        // optional past `maxProperties` is left out, an optional needed for
        // `minProperties` is brought in — declared ones first, extras only for
        // what they cannot cover. A filter here drew twelve independent
        // presence choices against `maxProperties: 1` and exhausted three
        // runs in four (#123).
        $declaredFloor = $additional === false ? $minProperties : min($minProperties, count($shape));
        /** @var ArbitraryInterface<array<string, mixed>> $base */
        $base = $shape === []
            ? Gen::constant(value: [])
            : Gen::map(Gen::record($shape), static function (array $values) use ($requiredNames, $declaredFloor, $declaredMaximum): array {
                /** @var array<string, mixed> $typed */
                $typed = [];
                foreach (array_keys($values) as $name) {
                    // `array_replace`, not `array_merge`: the latter renumbers
                    // an integer-like key, which is exactly the name a numeric
                    // property carries.
                    $typed = array_replace($typed, [$name => $values[$name]]);
                }

                return self::objectValues($typed, $requiredNames, $declaredFloor, $declaredMaximum);
            });

        // An explicit `additionalProperties` schema is a member shape of its
        // own and is drawn beside declared properties; only the implicit
        // `true` stays without extras there (#185).
        $explicit = is_array($schema['additionalProperties'] ?? null);
        if (($additional === false && $patternArbitraries === []) || ($minProperties <= 0 && $shape !== [] && $patternArbitraries === [] && !$explicit)) {
            return AnyValue::of($base);
        }
        $entry = $this->extraEntry($this->extraName($patternArbitraries, $shape, $reserved, $propertyNames, $patterns), $patterns, $additional);

        return AnyValue::of(Gen::flatMap($base, fn(array $values): ArbitraryInterface => $this->additionalProperties(
            $values,
            $minProperties,
            $maxProperties,
            $entry,
        )));
    }

    /**
     * The `propertyNames` schema, when there is one: only a `pattern` is
     * generated, anything else is refused.
     *
     * @param Schema $schema
     * @return null|Schema
     */
    private function propertyNames(array $schema): ?array
    {
        if (!array_key_exists('propertyNames', $schema)) {
            return null;
        }
        $propertyNames = $this->facts->schemaObject($schema['propertyNames'], 'propertyNames must be a schema object');
        foreach (array_keys($propertyNames) as $keyword) {
            if ($keyword !== 'pattern') {
                throw UnsupportedGeneration::forSchema(sprintf('propertyNames keyword "%s" is outside the supported generator subset', $keyword));
            }
        }
        if (!$this->isRegex($propertyNames['pattern'] ?? null)) {
            throw UnsupportedGeneration::forSchema('propertyNames pattern is not supported');
        }

        return $propertyNames;
    }

    /**
     * The `patternProperties` schemas, typed, and a name arbitrary per
     * pattern, in declaration order.
     *
     * @param Schema $patterns
     * @return array{array<string, Schema>, list<array{string, ArbitraryInterface<string>}>}
     */
    private function patternKeys(array $patterns): array
    {
        $patternArbitraries = [];
        /** @var array<string, Schema> $typedPatterns */
        $typedPatterns = [];
        foreach ($patterns as $pattern => $patternSchema) {
            if (!is_array($patternSchema) || ($patternSchema !== [] && array_is_list($patternSchema))) {
                throw UnsupportedGeneration::forSchema('patternProperties must contain named schema objects');
            }
            /** @var Schema $patternSchema */
            $typedPatterns[$pattern] = $patternSchema;
            if (!$this->isRegex($pattern)) {
                throw UnsupportedGeneration::forSchema(sprintf('patternProperties key is not supported: %s', $pattern));
            }

            try {
                $key = Gen::stringMatching($pattern);
            } catch (\InvalidArgumentException $exception) {
                throw UnsupportedGeneration::forSchema(sprintf('patternProperties key is not supported: %s', $exception->getMessage()));
            }
            $patternArbitraries[] = [$pattern, $key];
        }

        return [$typedPatterns, $patternArbitraries];
    }

    /**
     * The arbitrary of every declared property this direction sends, each
     * under its own schema and the `patternProperties` its name matches, an
     * optional one behind a presence choice; the names no extra member may
     * take; and the required names left once the other direction's are
     * dropped.
     *
     * @param Schema $properties
     * @param array<string, Schema> $patterns
     * @param null|Schema $propertyNames
     * @param array<string, true> $requiredNames
     * @param list<string> $excluded
     * @return array{array<string, ArbitraryInterface<mixed>>, array<array-key, true>, array<string, true>}
     */
    private function declaredMembers(array $properties, array $patterns, ?array $propertyNames, array $requiredNames, array $excluded): array
    {
        $omitted = $this->direction?->foreignFlag();
        /** @var array<array-key, true> $reserved */
        $reserved = [];
        foreach ($excluded as $name) {
            $reserved[$name] = true;
            if (isset($requiredNames[$name])) {
                throw UnsupportedGeneration::forSchema('dependent schema requires an inactive trigger');
            }
            unset($properties[$name]);
        }
        $shape = [];
        foreach ($properties as $name => $property) {
            if ($propertyNames !== null && !$this->matchesSchema($name, $propertyNames)) {
                throw UnsupportedGeneration::forSchema('propertyNames excludes a declared property');
            }
            if (!is_array($property) || ($property !== [] && array_is_list($property))) {
                throw UnsupportedGeneration::forSchema('object properties must contain named schema objects');
            }
            /** @var Schema $property */
            if ($omitted !== null && ($property[$omitted] ?? false) === true) {
                // Owned by the other direction: never sent, still declared.
                $reserved[$name] = true;
                unset($requiredNames[$name]);

                continue;
            }

            $applicable = [$property];
            foreach ($patterns as $pattern => $patternSchema) {
                if ($this->regexMatches($pattern, $name)) {
                    $applicable[] = $patternSchema;
                }
            }
            $compiled = $this->producible(count($applicable) === 1 ? $property : ['allOf' => $applicable]);
            if (!$compiled instanceof ArbitraryInterface) {
                // The leaf of a recursive def: an optional member that would
                // hold more of it is left out, a required one gives it up.
                if (isset($requiredNames[$name])) {
                    throw new Unproducible($name);
                }
                $reserved[$name] = true;

                continue;
            }
            $shape[$name] = isset($requiredNames[$name]) ? $compiled : $this->optionalProperty($compiled);
        }
        foreach (array_keys($requiredNames) as $name) {
            if (!array_key_exists($name, $shape)) {
                throw UnsupportedGeneration::forSchema('required properties without a schema are not supported');
            }
        }

        return [$shape, $reserved, $requiredNames];
    }

    /**
     * Names a `propertyNames` pattern admits are drawn from that pattern: a
     * lowercase name filtered by `^x-` never matches, and the draw exhausted
     * (#185). Without a pattern, or with one the generator cannot read, the
     * short lowercase names stay the source and the filter still decides.
     *
     * @param null|Schema $propertyNames
     * @return ArbitraryInterface<string>
     */
    private function plainNameSource(?array $propertyNames): ArbitraryInterface
    {
        if (isset($propertyNames['pattern']) && is_string($propertyNames['pattern'])) {
            try {
                /** @var ArbitraryInterface<string> $matching */
                $matching = Gen::stringMatching($propertyNames['pattern']);

                return $matching;
            } catch (\InvalidArgumentException) {
            }
        }

        /** @var ArbitraryInterface<string> $plain */
        $plain = Gen::stringFrom('abcdefghijklmnopqrstuvwxyz', minLength: 1, maxLength: 8);

        return $plain;
    }

    /**
     * The name of a member the document does not declare: one a pattern
     * admits and claims, or — without patterns — a short lowercase name.
     * Never a declared or reserved one, never one `propertyNames` refuses.
     *
     * @param list<array{string, ArbitraryInterface<string>}> $patternArbitraries
     * @param array<string, ArbitraryInterface<mixed>> $shape
     * @param array<array-key, true> $reserved
     * @param null|Schema $propertyNames
     * @param array<string, Schema> $patterns
     * @return ArbitraryInterface<string>
     */
    private function extraName(array $patternArbitraries, array $shape, array $reserved, ?array $propertyNames, array $patterns): ArbitraryInterface
    {
        if ($patternArbitraries === []) {
            /** @var ArbitraryInterface<string> $plain */
            $plain = Gen::map(
                Gen::filter(
                    $this->plainNameSource($propertyNames),
                    fn(string $name): bool => !array_key_exists($name, $shape) && !isset($reserved[$name])
                        && ($propertyNames === null || $this->matchesSchema($name, $propertyNames)),
                ),
                static fn(string $name): string => $name,
            );

            return $plain;
        }

        /** @var ArbitraryInterface<string> $claimed */
        $claimed = Gen::frequency(array_map(
            function (array $entry) use ($shape, $reserved, $propertyNames, $patterns): array {
                /** @var string $pattern */
                [$pattern, $source] = $entry;
                $filtered = Gen::filter($source, function (string $name) use ($pattern, $shape, $reserved, $propertyNames, $patterns): bool {
                    if (array_key_exists($name, $shape) || isset($reserved[$name])) {
                        return false;
                    }
                    if ($propertyNames !== null && !$this->matchesSchema($name, $propertyNames)) {
                        return false;
                    }
                    $matches = [];
                    foreach (array_keys($patterns) as $candidate) {
                        if ($this->regexMatches($candidate, $name)) {
                            $matches[] = $candidate;
                        }
                    }

                    return in_array($pattern, $matches, strict: true);
                });

                return [1, $filtered];
            },
            $patternArbitraries,
        ));
        /** @var ArbitraryInterface<string> $patterned */
        $patterned = Gen::map($claimed, static fn(string $name): string => $name);

        return $patterned;
    }

    /**
     * An undeclared member: its name, and a value of the schema the name
     * answers to.
     *
     * The schema a member answers can depend on the name it lands under —
     * that is what `patternProperties` means — so the name and its value are
     * drawn together. A value arbitrary picked once for the whole map hands
     * every name the value compiled for whichever name came first, and an
     * object where `a` carries the boolean and `z` the string is exactly what
     * then reaches the contract and fails validation.
     *
     * @param ArbitraryInterface<string> $name
     * @param array<string, Schema> $patterns
     * @param Subschema $additional
     * @return ArbitraryInterface<array{0: string, 1: mixed}>
     */
    private function extraEntry(ArbitraryInterface $name, array $patterns, bool|array $additional): ArbitraryInterface
    {
        $value = is_array($additional) && $additional !== []
            ? $this->compiler->compile($additional)
            : $this->additionalValue();

        /** @var ArbitraryInterface<array{0: string, 1: mixed}> $entry */
        $entry = Gen::flatMap($name, function (string $drawn) use ($patterns, $value): ArbitraryInterface {
            $matching = [];
            foreach ($patterns as $pattern => $patternSchema) {
                if ($this->regexMatches($pattern, $drawn)) {
                    $matching[] = $patternSchema;
                }
            }
            $member = $matching === []
                ? $value
                : $this->compiler->compile(['allOf' => $matching]);

            return Gen::map(
                Gen::tuple(Gen::constant(value: $drawn), $member),
                /** @param list<mixed> $pair @return array{0: string, 1: mixed} */
                static fn(array $pair): array => [$pair[0], $pair[1]],
            );
        });

        return $entry;
    }

    /** @param Schema $schema */
    private function matchesSchema(string $value, array $schema): bool
    {
        $pattern = $schema['pattern'] ?? null;

        if ($pattern === null) {
            return true;
        }
        if (!is_string($pattern)) {
            throw UnsupportedGeneration::forSchema('propertyNames pattern must be a string');
        }

        $result = @preg_match("\x07{$pattern}\x07uD", $value);
        if ($result === false) {
            throw UnsupportedGeneration::forSchema('propertyNames pattern is not supported');
        }

        return $result === 1;
    }

    /**
     * A name is matched the way the contract matches it — the delimiter and
     * the `u`/`D` modifiers its validator wraps a pattern in, which
     * {@see \Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\PatternWitness}
     * uses too. A `~` delimiter broke on a pattern holding one, and without
     * `u` a non-ASCII name was measured in bytes (#159).
     */
    private function regexMatches(string $pattern, string $subject): bool
    {
        return @preg_match("\x07{$pattern}\x07uD", $subject) === 1;
    }

    /**
     * Whether PCRE compiles the pattern at all, asked before generation. A
     * pattern that is no string is reported by the caller that reads it.
     */
    private function isRegex(mixed $pattern): bool
    {
        return !is_string($pattern) || @preg_match("\x07{$pattern}\x07uD", '') !== false;
    }

    /** @return ArbitraryInterface<mixed> */
    public function additionalValue(): ArbitraryInterface
    {
        /** @var ArbitraryInterface<mixed> $string */
        $string = Gen::map(Gen::stringOf(0, 8), static fn(string $value): mixed => $value);
        /** @var ArbitraryInterface<mixed> $integer */
        $integer = Gen::map(Gen::intBetween(-1000, 1000), static fn(int $value): mixed => $value);
        /** @var ArbitraryInterface<mixed> $boolean */
        $boolean = Gen::map(Gen::bool(), static fn(bool $value): mixed => $value);
        /** @var ArbitraryInterface<mixed> $null */
        $null = Gen::map(Gen::constant(value: null), static fn(null $value): mixed => $value);

        return Gen::frequency([
            [3, $string],
            [2, $integer],
            [1, $boolean],
            [1, $null],
        ]);
    }

    /**
     * @param array<array-key, mixed> $values
     * @param ArbitraryInterface<array{0: string, 1: mixed}> $entry a member
     *        name drawn together with the value that name declares
     * @return ArbitraryInterface<array<array-key, mixed>>
     */
    private function additionalProperties(
        array $values,
        int $minProperties,
        int $maxProperties,
        ArbitraryInterface $entry,
    ): ArbitraryInterface {
        $missing = max(0, $minProperties - count($values));
        $room = max(0, $maxProperties - count($values));
        if ($room === 0) {
            /** @var ArbitraryInterface<array<array-key, mixed>> $result */
            $result = Gen::map(Gen::constant(value: $values), static fn(array $value): array => $value);

            return $result;
        }

        $extras = Gen::uniqueArrayOf(
            $entry,
            minSize: $missing,
            maxSize: $room,
            /** @param mixed $member */
            by: static function (mixed $member): string {
                if (!is_array($member)) {
                    throw new \LogicException('Generated additional property has an invalid shape');
                }
                $name = $member[0] ?? null;
                if (!is_string($name)) {
                    throw new \LogicException('Generated additional property has an invalid name');
                }

                return $name;
            },
        );

        return Gen::map($extras, static function (array $extra) use ($values): array {
            $typed = [];
            /** @var array{0: string, 1: mixed} $member */
            foreach ($extra as $member) {
                $typed = array_replace($typed, [$member[0] => $member[1]]);
            }

            return array_replace($values, $typed);
        });
    }

    /**
     * An optional property carries a value whether or not it is present, so
     * the cardinality pass can bring an absent one in without a second draw.
     */
    /**
     * The member's arbitrary, or `null` where the member is the leaf of a
     * recursive def and has no value at this depth.
     *
     * @param Schema $schema
     * @return null|ArbitraryInterface<mixed>
     */
    private function producible(array $schema): ?ArbitraryInterface
    {
        try {
            return $this->compiler->compile($schema);
        } catch (Unproducible) {
            return null;
        }
    }

    /**
     * @param ArbitraryInterface<mixed> $compiled
     * @return ArbitraryInterface<mixed>
     */
    private function optionalProperty(ArbitraryInterface $compiled): ArbitraryInterface
    {
        return AnyValue::of(Gen::record(['present' => Gen::bool(), 'value' => $compiled]));
    }

    /**
     * @param array<array-key, mixed> $values
     * @param array<array-key, true> $requiredNames
     * @param int $declaredFloor the member count the declared optionals have
     *        to reach, absent ones brought in in declaration order
     * @param int $maxProperties the member count past which a present
     *        optional is left out, last declared first
     * @return array<array-key, mixed> keyed by member name; a numeric name is
     *         an integer key, because that is the only way PHP can hold it
     */
    private static function objectValues(array $values, array $requiredNames, int $declaredFloor, int $maxProperties): array
    {
        $result = [];
        $absent = [];
        foreach (array_keys($values) as $name) {
            // A numeric property name arrives as an integer key and is kept as
            // one: it normalizes back the moment it is used as an array key,
            // and dropping such a name — which this used to do — took a
            // required property out of the generated object entirely.
            if (isset($requiredNames[$name])) {
                $result = array_replace($result, [$name => $values[$name]]);
                continue;
            }
            $optional = $values[$name];
            if (!is_array($optional) || !array_key_exists('value', $optional)) {
                throw new \LogicException('Generated optional property has an invalid shape');
            }
            if (($optional['present'] ?? false) === true && count($result) < $maxProperties) {
                $result = array_replace($result, [$name => $optional['value']]);
            } else {
                $absent = array_replace($absent, [$name => $optional['value']]);
            }
        }
        foreach (array_keys($absent) as $name) {
            if (count($result) >= $declaredFloor) {
                break;
            }
            $result = array_replace($result, [$name => $absent[$name]]);
        }

        return $result;
    }
}
