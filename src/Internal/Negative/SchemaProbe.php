<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\SchemaFacts;

/**
 * Pure schema probes shared by the negative target finders.
 *
 * @internal
 */
final readonly class SchemaProbe
{
    public const int MAX_CONSTRUCTED_LENGTH = 4096;

    /**
     * The largest bound a string is built past. 5000 is what published
     * documents state for almost every string, and one such value in a query
     * still fits the 8000 octets RFC 9110 recommends a server to read.
     */
    public const int MAX_LENGTH_BOUND = 5000;

    /**
     * How long an alternative value may get before the search gives up. A
     * schema whose every short value is enumerated is a schema no short
     * witness contradicts, and a long one says nothing clearer.
     */
    private const int MAX_ALTERNATIVE_LENGTH = 24;

    /**
     * Fixed wire values that provably violate their format under the core
     * validator. `url` is absent deliberately: the backend accepts any string
     * for it, so a format mismatch cannot be promised.
     */
    public const array FORMAT_WITNESSES = [
        'uuid' => 'not-a-uuid',
        'email' => 'not-an-email',
        'ipv4' => 'not-an-ipv4',
        'uri' => ':',
        'uri-reference' => '%',
        'date' => 'not-a-date',
        'date-time' => 'not-a-date-time',
        'hostname' => '-not-a-hostname',
        'ipv6' => 'not-an-ipv6',
        'time' => 'not-a-time',
        'duration' => 'not-a-duration',
    ];

    /**
     * @param array<string, mixed> $schema
     * @return array<array-key, mixed>
     */
    public function declaredTypes(array $schema): array
    {
        if (!array_key_exists('type', $schema)) {
            return [];
        }
        if (is_array($schema['type'])) {
            return $schema['type'];
        }

        return [$schema['type']];
    }

    /** @param array<array-key, mixed> $enum */
    public function isScalarEnum(array $enum): bool
    {
        foreach ($enum as $value) {
            if ($value !== null && !is_scalar($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The witness a single declared type is contradicted by, from the
     * caller's table: a parameter travels as text and a JSON body does not,
     * so the two sides spell their witnesses differently. A union admits
     * every type it lists, so a witness built for one member stays valid
     * under the others: `["string", "null"]` accepts the string `"not-null"`.
     * Only a single declared type can be contradicted.
     *
     * @param array<string, mixed> $schema
     * @param array<string, string|int> $witnesses keyed by JSON type
     * @return list<string|int>
     */
    public function typeWitnesses(array $schema, array $witnesses): array
    {
        $types = array_values($this->declaredTypes($schema));
        if (count($types) !== 1) {
            return [];
        }
        $witness = is_string($types[0]) ? ($witnesses[$types[0]] ?? null) : null;

        return $witness === null ? [] : [$witness];
    }

    /**
     * The marker the side has always produced first, then typed
     * alternatives: a marker string cannot contradict an `enum` of integers
     * without also contradicting the type, and one longer than `maxLength`
     * cannot contradict a string enum without also breaking the length
     * (#102). The marker is the caller's — the parameter and the body sides
     * keep theirs, so their cases stay what they were — lengthened past any
     * value it collides with. `$constMarker` answers `null` for a `const` the
     * side cannot contradict.
     *
     * @param array<string, mixed> $schema
     * @param 'enum'|'const' $keyword
     * @param \Closure(mixed): ?string $constMarker
     * @return list<int|float|bool|string>
     */
    public function finiteCandidates(array $schema, string $keyword, string $enumMarker, \Closure $constMarker): array
    {
        if (!array_key_exists($keyword, $schema)) {
            return [];
        }
        if ($keyword === 'enum') {
            $enum = $schema['enum'] ?? null;
            if (!is_array($enum) || $enum === [] || !$this->isScalarEnum($enum)) {
                return [];
            }
            $forbidden = array_values($enum);
            $marker = $enumMarker;
        } else {
            $marker = $constMarker($schema['const'] ?? null);
            if ($marker === null) {
                return [];
            }
            $forbidden = [$schema['const'] ?? null];
        }
        while (in_array($marker, $forbidden, strict: true)) {
            $marker .= '_';
        }

        return [$marker, ...$this->alternatives($schema, $forbidden)];
    }

    /**
     * The values just outside each declared bound, typed as the schema
     * declares them.
     *
     * Both sides are offered rather than only the first that exists: a bound
     * the schema shares with another keyword may yield no discriminating
     * witness while the other does.
     *
     * @param array<string, mixed> $schema
     * @return list<int|float>
     */
    public function outOfRangeValues(array $schema): array
    {
        $types = $this->declaredTypes($schema);
        $integer = in_array('integer', $types, strict: true);
        if (!$integer && !in_array('number', $types, strict: true)) {
            return [];
        }
        $schema = SchemaFacts::exclusiveBounds($schema, $integer);
        $candidates = [];

        $minimum = $this->numericBound($schema['minimum'] ?? null);
        if ($minimum !== null) {
            if (($schema['exclusiveMinimum'] ?? false) === true) {
                $candidates[] = $minimum;
            } else {
                $below = is_int($minimum) ? ($minimum > PHP_INT_MIN ? $minimum - 1 : null) : $minimum - 1.0;
                if ($below !== null && $below < $minimum) {
                    $candidates[] = $below;
                }
            }
        }

        $maximum = $this->numericBound($schema['maximum'] ?? null);
        if ($maximum !== null) {
            if (($schema['exclusiveMaximum'] ?? false) === true) {
                $candidates[] = $maximum;
            } else {
                $above = is_int($maximum) ? ($maximum < PHP_INT_MAX ? $maximum + 1 : null) : $maximum + 1.0;
                if ($above !== null && $above > $maximum) {
                    $candidates[] = $above;
                }
            }
        }

        $typed = [];
        foreach ($candidates as $candidate) {
            // An integer-typed value must stay an integer on the wire, so a
            // float bound yields no candidate for one.
            if ($integer && !is_int($candidate)) {
                continue;
            }
            $typed[] = $integer ? $candidate : (float) $candidate;
        }

        return $typed;
    }

    /**
     * Strings just outside each declared length bound.
     *
     * A string below `minLength: 1` would materialize as an empty component
     * and change route matching rather than fail the bound, so it is not
     * offered. No keyword is excluded: whether such a string trips something
     * other than the length is decided by {@see WitnessCheck}, not guessed
     * from the schema's other keywords (#102).
     *
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    public function outOfLengthValues(array $schema): array
    {
        if (!in_array('string', $this->declaredTypes($schema), strict: true)) {
            return [];
        }
        $candidates = [];

        $minLength = $this->intBound($schema['minLength'] ?? null);
        if ($minLength !== null && $minLength >= 2 && $minLength <= self::MAX_LENGTH_BOUND) {
            $candidates[] = str_repeat('a', $minLength - 1);
        }

        $maxLength = $this->intBound($schema['maxLength'] ?? null);
        if ($maxLength !== null && $maxLength >= 0 && $maxLength <= self::MAX_LENGTH_BOUND) {
            $candidates[] = str_repeat('a', $maxLength + 1);
        }

        return $candidates;
    }

    /**
     * The fixed wire value that contradicts the declared `format`, if this
     * probe knows one.
     *
     * No keyword is excluded. The witnesses are short fixed strings — the
     * longest, `'not-a-date-time'`, is fifteen characters — so under a
     * realistic `maxLength` one provably violates the format alone, and the
     * old refusal on `minLength`/`maxLength` cost every `format: email` with
     * a length bound its case (#100). Whether the witness trips anything else
     * is decided by {@see WitnessCheck}.
     *
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    public function formatWitnesses(array $schema): array
    {
        if (!isset($schema['format']) || !is_string($schema['format'])) {
            return [];
        }
        $witness = self::FORMAT_WITNESSES[$schema['format']] ?? null;
        if ($witness === null || !in_array('string', $this->declaredTypes($schema), strict: true)) {
            return [];
        }

        return [$witness];
    }

    /**
     * The declared `format` this package holds no witness for, or `null` when
     * the schema declares none or declares one it can disprove.
     *
     * @param array<string, mixed> $schema
     * @return non-empty-string|null
     */
    public function unsupportedFormat(array $schema): ?string
    {
        $format = $schema['format'] ?? null;
        if (!is_string($format) || $format === '' || array_key_exists($format, self::FORMAT_WITNESSES) || $this->isAnnotation($schema, $format)) {
            return null;
        }

        return $format;
    }

    /**
     * Whether the contract reads the format as an annotation on every type
     * the schema declares — a string when it declares none — so that no
     * value contradicts it and its absence of a witness is no gap (#168).
     *
     * @param array<string, mixed> $schema
     */
    public function isAnnotation(array $schema, string $format): bool
    {
        $types = $this->declaredTypes($schema);
        if ($types === []) {
            $types = ['string'];
        }
        foreach (array_keys($types) as $index) {
            if (is_string($types[$index]) && SchemaCheck::assertsFormat($types[$index], $format)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Why no `format` witness is offered, or `null` when one is.
     *
     * The causes are opposite situations for a document owner. A schema
     * that declares no format is not a gap. One that declares a format this
     * package holds no witness for is a gap, and the right response to it is
     * to say so here rather than to edit the schema — which a bare `null`
     * could never tell anyone (#103).
     *
     * @param array<string, mixed> $schema
     */
    public function formatRefusal(array $schema): ?FormatRefusal
    {
        if (!isset($schema['format']) || !is_string($schema['format'])) {
            return FormatRefusal::NotDeclared;
        }
        if (!array_key_exists($schema['format'], self::FORMAT_WITNESSES)) {
            return $this->isAnnotation($schema, $schema['format']) ? FormatRefusal::Annotation : FormatRefusal::Unsupported;
        }
        if (!in_array('string', $this->declaredTypes($schema), strict: true)) {
            return FormatRefusal::NotAString;
        }

        return null;
    }

    /**
     * Values of the schema's declared type that are none of the forbidden
     * ones, shortest first, for the categories that contradict a finite set
     * (`enum`, `const`).
     *
     * A fixed marker string cannot contradict an `enum` of integers without
     * also contradicting the type, and one longer than `maxLength` cannot
     * contradict a string enum without also breaking the length. Offering
     * typed alternatives is what keeps those two categories constructible
     * once the witness has to earn its name (#102).
     *
     * @param array<string, mixed> $schema
     * @param list<mixed> $forbidden
     * @return list<int|float|bool|string>
     */
    public function alternatives(array $schema, array $forbidden): array
    {
        $types = $this->declaredTypes($schema);
        $candidates = [];

        if (in_array('integer', $types, strict: true) || in_array('number', $types, strict: true)) {
            $integer = in_array('integer', $types, strict: true);
            foreach ([0, 1, -1, 2, 7, 42, -99] as $number) {
                $candidates[] = $integer ? $number : (float) $number;
            }
        } elseif (in_array('boolean', $types, strict: true)) {
            $candidates = [false, true];
        } else {
            $minLength = max($this->intBound($schema['minLength'] ?? null) ?? 0, 0);
            $maxLength = $this->intBound($schema['maxLength'] ?? null) ?? self::MAX_ALTERNATIVE_LENGTH;
            if ($maxLength === 0) {
                $candidates[] = '';
            }
            for ($length = max($minLength, 1); $length <= min($maxLength, self::MAX_ALTERNATIVE_LENGTH); ++$length) {
                $candidates[] = str_repeat('a', $length);
                $candidates[] = str_repeat('z', $length);
            }
        }

        return array_values(array_filter($candidates, static fn(mixed $candidate): bool => !in_array($candidate, $forbidden, strict: false)));
    }

    /**
     * The pattern to contradict and the length window a witness for it must
     * stay inside, so the witness fails the pattern rather than a length
     * bound. Whether it also trips `enum`, `const` or `format` is decided by
     * {@see WitnessCheck} rather than refused here (#102).
     *
     * @param array<string, mixed> $schema
     * @return array{pattern: non-empty-string, minLength: int<0, max>, maxLength: int<0, max>}|null
     */
    public function patternConstraints(array $schema): ?array
    {
        if (!in_array('string', $this->declaredTypes($schema), strict: true)) {
            return null;
        }
        $pattern = $schema['pattern'] ?? null;
        if (!is_string($pattern) || $pattern === '') {
            return null;
        }
        $minLength = $this->intBound($schema['minLength'] ?? null) ?? 0;
        $maxLength = $this->intBound($schema['maxLength'] ?? null) ?? self::MAX_CONSTRUCTED_LENGTH;
        if ($minLength < 0 || $maxLength < 0 || $maxLength < $minLength || $minLength > self::MAX_CONSTRUCTED_LENGTH) {
            return null;
        }
        if ($maxLength > self::MAX_CONSTRUCTED_LENGTH) {
            $maxLength = self::MAX_CONSTRUCTED_LENGTH;
        }

        return ['pattern' => $pattern, 'minLength' => $minLength, 'maxLength' => $maxLength];
    }

    private function intBound(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private function numericBound(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        return null;
    }
}
