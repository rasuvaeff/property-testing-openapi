<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

/**
 * What the schemas of one place may say about it, read through `$ref`,
 * `allOf`, `anyOf` and `oneOf` without telling them apart: which types, and
 * which schemas speak of a member. An answer may be too wide, never too
 * narrow — the caller refuses a value by it, and refusing one too many costs
 * a draw where refusing one too few costs an invalid case.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class SchemaBranches
{
    /** @param array<array-key, mixed> $definitions */
    private function __construct(private array $definitions) {}

    /** @param Schema $root */
    public static function of(array $root): self
    {
        return new self(CaseMaps::arrayOf($root['$defs'] ?? null));
    }

    /** @psalm-assert-if-true Schema $value */
    public static function isSchema(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    /**
     * @param list<Schema> $schemas
     * @return array<string, true>
     */
    public function types(array $schemas): array
    {
        $types = [];
        foreach ($this->flatten($schemas) as $schema) {
            foreach (['string', 'integer', 'number', 'boolean', 'array', 'object'] as $type) {
                if (SchemaShape::declares($schema, $type)) {
                    $types[$type] = true;
                }
            }
        }

        return $types;
    }

    /**
     * @param list<Schema> $schemas
     * @return list<Schema>
     */
    public function members(array $schemas, int|string $key): array
    {
        $members = [];
        foreach ($this->flatten($schemas) as $schema) {
            $members = [...$members, ...$this->schemas([
                CaseMaps::arrayOf($schema['properties'] ?? null)[$key] ?? null,
                CaseMaps::arrayOf($schema['prefixItems'] ?? null)[$key] ?? null,
                $schema['items'] ?? null,
                $schema['additionalProperties'] ?? null,
                ...array_values(CaseMaps::arrayOf($schema['patternProperties'] ?? null)),
            ])];
        }

        return $members;
    }

    /**
     * The definition a schema only refers to, when it speaks of scalars and
     * refers to nothing itself: one that can stand in the place of the
     * reference and be narrowed for that place alone. The contract writes the
     * type of the definition beside a repeated reference.
     *
     * @param Schema $schema
     * @return Schema|null
     */
    public function scalarDefinition(array $schema): ?array
    {
        $flat = $this->flatten([$schema]);
        $references = [];
        while ($flat !== [] && isset($flat[0]['$ref']) && array_diff_key($flat[0], ['$ref' => true, 'type' => true]) === []) {
            $references[] = array_shift($flat);
        }
        if ($references === [] || $flat === []) {
            return null;
        }
        $type = [$flat[0]['type'] ?? null];
        $types = $this->types($flat);
        if (array_filter($references, static fn(array $reference): bool => isset($reference['type']) && [$reference['type']] !== $type) !== []
            || isset($types['array']) || isset($types['object'])
            || array_filter($flat, static fn(array $reached): bool => isset($reached['$ref'])) !== []) {
            return null;
        }

        return $flat[0];
    }

    /**
     * Every schema that applies or may apply, a definition once.
     *
     * @param list<Schema> $schemas
     * @return list<Schema>
     */
    private function flatten(array $schemas): array
    {
        $flat = [];
        $followed = [];
        while ($schemas !== []) {
            $schema = array_shift($schemas);
            $flat[] = $schema;
            foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
                $schemas = [...$schemas, ...$this->schemas(CaseMaps::arrayOf($schema[$keyword] ?? null))];
            }
            $name = $this->definitionName($schema['$ref'] ?? null);
            if ($name !== null && !isset($followed[$name])) {
                $followed[$name] = true;
                $schemas = [...$schemas, ...$this->schemas([$this->definitions[$name] ?? null])];
            }
        }

        return $flat;
    }

    private function definitionName(mixed $reference): ?string
    {
        return is_string($reference)
            ? str_replace(['~1', '~0'], ['/', '~'], substr($reference, strlen('#/$defs/')))
            : null;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<Schema>
     */
    private function schemas(array $values): array
    {
        $schemas = [];
        foreach (array_keys($values) as $index) {
            if (self::isSchema($values[$index])) {
                $schemas[] = $values[$index];
            }
        }

        return $schemas;
    }
}
