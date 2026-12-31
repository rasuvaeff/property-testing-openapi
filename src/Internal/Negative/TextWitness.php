<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaBranches;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;

/**
 * The invalid values of a schema that is read from text: a parameter, a text
 * query string, a member of a form.
 *
 * A witness is offered, not asserted: every candidate is put to
 * {@see WitnessCheck}, which keeps it only if the schema rejects it and the
 * schema without the category's keywords accepts it (#102).
 *
 * @internal
 *
 * @psalm-import-type Kind from JsonBodyWitness
 */
final readonly class TextWitness
{
    /**
     * The witness of a type is a string that type does not read; a `string`
     * has none.
     */
    private const array TYPE_WITNESSES = [
        'integer' => 'not-an-integer',
        'number' => 'not-a-number',
        'boolean' => 'not-a-boolean',
        'null' => 'not-null',
    ];

    public function __construct(
        private SchemaProbe $probe = new SchemaProbe(),
        private PatternWitness $patterns = new PatternWitness(),
        private WitnessCheck $check = new WitnessCheck(),
    ) {}

    /**
     * The first candidate that breaks the schema by this category alone, as
     * it is written on the wire.
     *
     * @param array<string, mixed> $schema
     * @param Kind $kind
     * @param bool $nonEmpty whether an empty text would be read as something
     *        else than an empty value
     * @param null|\Closure(int|float|bool|string): bool $isSendable
     */
    public function find(array $schema, string $kind, SchemaDialect $dialect, bool $nonEmpty = false, ?\Closure $isSendable = null): ?string
    {
        $candidates = $this->candidates($schema, $kind, $nonEmpty);
        if ($isSendable instanceof \Closure) {
            $candidates = array_values(array_filter($candidates, $isSendable));
        }
        $invalid = $this->check->firstDiscriminating($candidates, $schema, $kind, $dialect, SchemaDirection::Request);

        return $invalid === null ? null : WireValue::of($invalid);
    }

    /**
     * The scalar members of a form that a request may carry.
     *
     * @param array<string, mixed> $schema the form's schema in the request direction
     * @return list<array{member: string, schema: array<string, mixed>}>
     */
    public static function members(array $schema): array
    {
        $found = [];
        /** @var array<array-key, mixed> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach (array_keys($properties) as $member) {
            $property = $properties[$member];
            if ($property === [] || !SchemaBranches::isSchema($property)) {
                continue;
            }
            $property = SchemaShape::container($property);
            if (($property[SchemaDirection::Request->foreignFlag()] ?? false) === true || SchemaShape::isArray($property) || SchemaShape::isObject($property)) {
                continue;
            }
            $found[] = ['member' => (string) $member, 'schema' => $property];
        }

        return $found;
    }

    /**
     * The values worth offering for one schema and category, in preference
     * order: the one the category has always produced first, then the typed
     * alternatives that keep `enum` and `const` constructible where it cannot
     * discriminate.
     *
     * @param array<string, mixed> $schema
     * @param Kind $kind
     * @return list<int|float|bool|string>
     */
    private function candidates(array $schema, string $kind, bool $nonEmpty): array
    {
        return match ($kind) {
            'type' => $this->probe->typeWitnesses($schema, self::TYPE_WITNESSES),
            'enum' => $this->probe->finiteCandidates($schema, 'enum', '__openapi_invalid_enum__', $this->constMarker(...)),
            'const' => $this->probe->finiteCandidates($schema, 'const', '__openapi_invalid_enum__', $this->constMarker(...)),
            'boundary' => $this->probe->outOfRangeValues($schema),
            'length' => $this->probe->outOfLengthValues($schema),
            'format' => $this->probe->formatWitnesses($schema),
            'pattern' => $this->patternCandidates($schema, $nonEmpty),
        };
    }

    /**
     * A wire string for a scalar `const`; text cannot carry `null`.
     */
    private function constMarker(mixed $const): ?string
    {
        if (!is_scalar($const)) {
            return null;
        }

        return is_bool($const) ? 'not-a-const-boolean' : (is_string($const) ? '__openapi_invalid_const__' : 'not-a-const-number');
    }

    /**
     * An empty witness is excluded for a path parameter: it would materialize
     * as an empty template segment and change route matching instead of
     * failing the pattern. So is it for a query string that is one text,
     * where it would be a missing parameter.
     *
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function patternCandidates(array $schema, bool $nonEmpty): array
    {
        $constraints = $this->probe->patternConstraints($schema);
        if ($constraints === null) {
            return [];
        }
        $minLength = $nonEmpty ? max($constraints['minLength'], 1) : $constraints['minLength'];
        $witness = $this->patterns->search($constraints['pattern'], $minLength, $constraints['maxLength']);

        return $witness === null ? [] : [$witness];
    }
}
