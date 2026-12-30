<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;

/**
 * Values of `style: deepObject` beyond an object of scalars: the lists, nested
 * objects and unions the contract reads from `name[a][b]=value` pairs since
 * openapi-contract 0.22.0.
 *
 * The wire narrows a schema twice. An empty container has no pair to travel
 * in, so every container gets a member; and a leaf that may be a string or
 * something a string can spell is read as the latter, so a string that spells
 * one is not generated there.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class DeepObjects
{
    private const string NUMBER = '/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?\z/';

    public function __construct(
        private ParameterSchemas $parameters = new ParameterSchemas(),
    ) {}

    /**
     * The schema narrowed to values that have pairs, its `$defs` included.
     *
     * @param Schema $schema
     * @param Schema|null $root the schema that carries the `$defs`, when it is
     *        not `$schema`
     * @return Schema
     */
    public function wireSchema(array $schema, ?array $root = null): array
    {
        $branches = SchemaBranches::of($root ?? $schema);
        $schema = $this->withMembers($this->parameters->forLocation($schema, 'query', 'deepObject'), $branches, isClosed: !isset($schema['allOf']) && !isset($schema['$ref']));
        if (is_array($schema['$defs'] ?? null)) {
            $schema['$defs'] = array_map(
                fn(mixed $definition): mixed => SchemaBranches::isSchema($definition)
                    ? $this->withMembers($this->parameters->forLocation($definition, 'query', 'deepObject'), $branches, isClosed: false)
                    : $definition,
                CaseMaps::arrayOf($schema['$defs']),
            );
        }

        return $schema;
    }

    /**
     * Whether the pairs of a generated value are read back as that value:
     * what the schema cannot promise is a member name, and a string a
     * pattern, a definition or chance brings.
     *
     * @param Schema $schema
     * @param Schema $root the schema that carries the `$defs` of `$schema`
     */
    public function isCarried(mixed $value, array $schema, array $root): bool
    {
        return $this->isRead($value, [$schema], SchemaBranches::of($root));
    }

    /**
     * The value as a case records it: every leaf the text it is sent as.
     *
     * @return string|array<array-key, mixed>
     */
    public static function wireValue(mixed $value): string|array
    {
        if (is_array($value)) {
            return array_map(self::wireValue(...), $value);
        }

        return WireValue::of($value) ?? throw new InvalidCase('A deepObject value holds only scalars, lists and objects');
    }

    /** @param list<Schema> $schemas */
    private function isRead(mixed $value, array $schemas, SchemaBranches $branches): bool
    {
        if (!is_array($value)) {
            $types = $branches->types($schemas);

            // An untyped place reads `null` as the text it is.
            return is_string($value) ? !$this->spellsAnother($value, $types) : $value !== null || $types === [];
        }
        foreach (array_keys($value) as $key) {
            // An empty name appends to a list, and a bracket ends the name.
            if ($key === '' || strpbrk((string) $key, '[]') !== false
                || !$this->isRead($value[$key], $branches->members($schemas, $key), $branches)) {
                return false;
            }
        }

        return $value !== [];
    }

    /** @param array<string, true> $types */
    private function spellsAnother(string $value, array $types): bool
    {
        return ((isset($types['integer']) || isset($types['number'])) && preg_match(self::NUMBER, $value) === 1)
            || (isset($types['boolean']) && in_array($value, ['true', 'false'], strict: true));
    }

    /**
     * @param Schema $schema
     * @param bool $isClosed whether an object that declares its members is kept
     *        to them: an undeclared one says nothing the document asks about.
     *        Not where the schema is one of several that apply together, which
     *        would then refuse the members of the others.
     * @param array<string, true> $beside the types the schemas around this one
     *        speak of at the same place
     * @return Schema
     */
    private function withMembers(array $schema, SchemaBranches $branches, bool $isClosed, array $beside = []): array
    {
        $types = $beside + $branches->types([$schema]);
        $schema = $this->withoutSpelled($this->withScalars($schema, $branches), $types);
        if (SchemaShape::isArray($schema)) {
            $schema['minItems'] = $this->atLeastOne($schema['minItems'] ?? null);
        }
        if (SchemaShape::isObject($schema)) {
            $schema['minProperties'] = $this->atLeastOne($schema['minProperties'] ?? null);
            if ($isClosed && !isset($schema['additionalProperties']) && !isset($schema['patternProperties'])
                && count(CaseMaps::arrayOf($schema['properties'] ?? null)) >= $schema['minProperties']) {
                $schema['additionalProperties'] = false;
            }
        }
        foreach (['items', 'additionalProperties'] as $keyword) {
            if (isset($schema[$keyword])) {
                $schema = array_merge($schema, [$keyword => $this->member($schema[$keyword], $branches)]);
            }
        }
        foreach (['properties', 'patternProperties', 'prefixItems'] as $keyword) {
            if (is_array($schema[$keyword] ?? null)) {
                $schema[$keyword] = array_map(fn(mixed $member): mixed => $this->member($member, $branches), CaseMaps::arrayOf($schema[$keyword]));
            }
        }
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            if (is_array($schema[$keyword] ?? null)) {
                $schema[$keyword] = array_map(fn(mixed $member): mixed => $this->member($member, $branches, $keyword !== 'allOf', $types), CaseMaps::arrayOf($schema[$keyword]));
            }
        }

        return $schema;
    }

    /** @param array<string, true> $beside */
    private function member(mixed $member, SchemaBranches $branches, bool $isClosed = true, array $beside = []): mixed
    {
        return SchemaBranches::isSchema($member) ? $this->withMembers($member, $branches, $isClosed, $beside) : $member;
    }

    /**
     * Puts a scalar definition in the place of a reference to it. A shared
     * definition cannot be narrowed: it may stand beside a number here and
     * alone elsewhere.
     *
     * @param Schema $schema
     * @return Schema
     */
    private function withScalars(array $schema, SchemaBranches $branches): array
    {
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            if (is_array($schema[$keyword] ?? null)) {
                $schema[$keyword] = array_map(function (mixed $member) use ($branches): mixed {
                    $definition = SchemaBranches::isSchema($member) ? $branches->scalarDefinition($member) : null;

                    return $definition === null ? $member : $this->parameters->forLocation($definition, 'query', 'deepObject');
                }, CaseMaps::arrayOf($schema[$keyword]));
            }
        }

        return $schema;
    }

    /**
     * Leaves out the literals no draw may keep. A filter over the whole value
     * would do it too, but a list of such unions exhausts it as it grows.
     *
     * @param Schema $schema
     * @param array<string, true> $types
     * @return Schema
     */
    private function withoutSpelled(array $schema, array $types): array
    {
        $isKept = fn(mixed $literal): bool => !is_string($literal) || !$this->spellsAnother($literal, $types);
        $enum = array_values(array_filter(CaseMaps::arrayOf($schema['enum'] ?? null), $isKept));
        if ($enum !== []) {
            $schema['enum'] = $enum;
        }
        foreach (['anyOf', 'oneOf'] as $keyword) {
            $members = array_values(array_filter(
                CaseMaps::arrayOf($schema[$keyword] ?? null),
                static function (mixed $member) use ($isKept): bool {
                    $member = CaseMaps::arrayOf($member);
                    $literals = array_key_exists('const', $member) ? [$member['const']] : CaseMaps::arrayOf($member['enum'] ?? null);

                    return $literals === [] || array_filter($literals, $isKept) !== [];
                },
            ));
            if ($members !== []) {
                $schema[$keyword] = $members;
            }
        }

        return $schema;
    }

    private function atLeastOne(mixed $minimum): int
    {
        return is_int($minimum) ? max(1, $minimum) : 1;
    }
}
