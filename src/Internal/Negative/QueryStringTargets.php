<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;

/**
 * Finds what a value category can invalidate inside an `in: querystring`
 * parameter: a top-level member of a form or a JSON object, or the whole
 * value when it is a JSON scalar, a JSON list or text.
 *
 * JSON keeps its types, so it takes the witnesses of a JSON body; a form
 * member and text arrive as text, so they take those of a parameter.
 *
 * @internal
 *
 * @psalm-import-type Kind from JsonBodyWitness
 * @psalm-import-type Witness from JsonBodyWitness
 * @psalm-import-type CompiledParameter from Operation
 */
final readonly class QueryStringTargets
{
    public function __construct(
        private JsonBodyWitness $json = new JsonBodyWitness(),
        private RequestSchemas $schemas = new RequestSchemas(),
    ) {}

    /**
     * @param CompiledParameter $parameter
     * @param Kind $kind
     * @param \Closure(array<string, mixed>, bool): ?string $textWitness the wire
     *        witness of a schema read from text, `null` when it has none; the
     *        flag asks for one that is not empty
     * @return list<array{location: 'querystring', name: string, member: null|string, invalid: Witness}>
     *         `member` is `null` for the whole value, which goes under the
     *         parameter's own name
     */
    public function find(Operation $operation, array $parameter, string $kind, \Closure $textWitness): array
    {
        $name = $parameter['name'];
        if (QueryStrings::encodingOf(QueryStrings::mediaType($parameter)) === 'json') {
            return array_map(static function (array $target) use ($name): array {
                $isRoot = $target['name'] === JsonBodyWitness::ROOT;

                return [
                    'location' => 'querystring',
                    'name' => $isRoot ? $name : $target['name'],
                    'member' => $isRoot ? null : $target['name'],
                    'invalid' => $target['invalid'],
                ];
            }, $this->json->findAll($this->schemas->effective($parameter['schema']), $kind, $operation->dialect, SchemaDirection::Request));
        }

        $targets = [];
        foreach ($this->textSchemas($parameter) as ['member' => $member, 'schema' => $schema]) {
            // An empty text is an empty query, which is a missing parameter.
            $invalid = $textWitness($schema, $member === null);
            if ($invalid === null) {
                continue;
            }
            $targets[] = ['location' => 'querystring', 'name' => $member ?? $name, 'member' => $member, 'invalid' => $invalid];
        }

        return $targets;
    }

    /**
     * The schemas of the parameter that are read from text: the whole of a
     * text value, or each scalar member of a form that a request may carry.
     * None for JSON.
     *
     * @param CompiledParameter $parameter
     * @return list<array{member: null|string, schema: array<string, mixed>}>
     */
    public function textSchemas(array $parameter): array
    {
        $encoding = QueryStrings::encodingOf(QueryStrings::mediaType($parameter));
        if ($encoding === 'json') {
            return [];
        }
        $schema = $this->schemas->effective($parameter['schema']);
        if ($encoding === 'raw') {
            return [['member' => null, 'schema' => $schema]];
        }

        return TextWitness::members($schema);
    }

    /**
     * An undeclared member for a closed form or JSON object; `null` when the
     * operation declares no such query string.
     *
     * @return array{location: 'querystring', name: string, member: string, invalid: string|bool}|null
     */
    public function undeclaredMember(Operation $operation): ?array
    {
        $parameter = QueryStrings::declaredBy($operation);
        $encoding = $parameter === null ? 'raw' : QueryStrings::encodingOf(QueryStrings::mediaType($parameter));
        if ($parameter === null || $encoding === 'raw') {
            return null;
        }
        $schema = $this->schemas->effective($parameter['schema']);
        if (!SchemaShape::isObject($schema) || ($schema['additionalProperties'] ?? null) !== false || ($schema['patternProperties'] ?? []) !== []) {
            return null;
        }
        $name = BodyTargets::unusedPropertyName($schema['properties'] ?? null);

        return ['location' => 'querystring', 'name' => $name, 'member' => $name, 'invalid' => $encoding === 'json' ? true : 'true'];
    }

    /** The parameter whose whole value is a JSON text, if the operation declares one. */
    public function jsonParameter(Operation $operation): ?string
    {
        $parameter = QueryStrings::declaredBy($operation);

        return $parameter !== null && QueryStrings::encodingOf(QueryStrings::mediaType($parameter)) === 'json' ? $parameter['name'] : null;
    }
}
