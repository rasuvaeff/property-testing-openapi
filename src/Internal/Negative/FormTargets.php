<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;

/**
 * Finds what a misuse can break in an `application/x-www-form-urlencoded`
 * request body: a scalar member that travels as one pair, or a member the
 * form does not allow.
 *
 * The form does not have to be required: the misuse sends it, and a form that
 * is sent is judged.
 *
 * @internal
 *
 * @psalm-import-type Kind from JsonBodyWitness
 *
 * @psalm-type FormBody = array{mediaType: non-empty-string, schema: array<string, mixed>, definition: array<string, mixed>}
 */
final readonly class FormTargets
{
    public function __construct(
        private TextWitness $witnesses = new TextWitness(),
        private RequestSchemas $schemas = new RequestSchemas(),
    ) {}

    public static function isForm(string $mediaType): bool
    {
        return MediaType::normalize($mediaType) === 'application/x-www-form-urlencoded';
    }

    /**
     * The first form the operation declares, its schema in the request
     * direction.
     *
     * @return FormBody|null
     */
    public function body(Operation $operation): ?array
    {
        $content = $operation->requestBody['content'] ?? null;
        if (!is_array($content)) {
            return null;
        }
        /** @var array<array-key, mixed> $content */
        foreach ($content as $mediaType => $definition) {
            if (!is_string($mediaType) || $mediaType === '' || !is_array($definition) || !self::isForm($mediaType)) {
                continue;
            }
            $schema = $definition['schema'] ?? null;
            if (!is_array($schema) || $schema === [] || array_is_list($schema)) {
                return null;
            }
            /** @var array<string, mixed> $declared */
            $declared = $schema;
            $schema = $this->schemas->effective($declared);

            /** @var array<string, mixed> $definition */
            return SchemaShape::isObject($schema) ? ['mediaType' => $mediaType, 'schema' => $schema, 'definition' => $definition] : null;
        }

        return null;
    }

    /**
     * A member with an `encoding` of its own `style` or `contentType` is left
     * alone: it travels as several pairs, or as a document in another media
     * type, and a text written over it would be refused for that instead.
     *
     * @param FormBody $form
     * @param Kind $kind
     * @return list<array{name: string, invalid: string}>
     */
    public function values(Operation $operation, array $form, string $kind): array
    {
        $encoding = CaseMaps::arrayOf($form['definition']['encoding'] ?? null);
        $targets = [];
        foreach (TextWitness::members($form['schema']) as ['member' => $member, 'schema' => $schema]) {
            $configuration = CaseMaps::arrayOf($encoding[$member] ?? null);
            // A numeric name is an `int` key, which a form cannot write.
            if (is_int(array_key_first([$member => true])) || isset($configuration['contentType']) || ($configuration['style'] ?? 'form') !== 'form') {
                continue;
            }
            $invalid = $this->witnesses->find($schema, $kind, $operation->dialect);
            if ($invalid !== null) {
                $targets[] = ['name' => $member, 'invalid' => $invalid];
            }
        }

        return $targets;
    }

    /**
     * Whether the form refuses a member it does not declare. One that names
     * members by a pattern may admit any name.
     *
     * @param FormBody $form
     */
    public function isClosed(array $form): bool
    {
        return ($form['schema']['additionalProperties'] ?? null) === false && ($form['schema']['patternProperties'] ?? []) === [];
    }
}
