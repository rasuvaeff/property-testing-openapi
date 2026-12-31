<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceWriter;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Finds the required body the body-side misuse categories invalidate: the JSON
 * body itself, one of its top-level values, or the multipart part whose
 * declared media type one of them contradicts.
 *
 * @internal
 *
 * @psalm-import-type Kind from JsonBodyWitness
 * @psalm-import-type Witness from JsonBodyWitness
 * @psalm-import-type FormBody from FormTargets
 */
final readonly class BodyTargets
{
    public function __construct(
        private SchemaProbe $probe = new SchemaProbe(),
        private JsonBodyWitness $witnesses = new JsonBodyWitness(),
        private RequestSchemas $schemas = new RequestSchemas(),
        private ItemTargets $items = new ItemTargets(),
        private FormTargets $forms = new FormTargets(),
    ) {}

    /**
     * The top-level property of the required JSON body (or its scalar root,
     * named `$`) with a constructible witness for the kind, and the media
     * type the body travels under. The request-direction schema is searched:
     * a `readOnly` property is not part of a request, and the contract drops
     * it before judging one, so a witness written over it would be judged
     * valid (#94).
     *
     * @param Kind $kind
     * Without a JSON body it is the first item of a sequence (OAS 3.2) that
     * carries the value, and without either a scalar member of a form.
     *
     * @return array{mediaType: non-empty-string, targets: non-empty-list<array{name: string, invalid: Witness}>}
     */
    public function bodyWitness(Operation $operation, string $kind): array
    {
        $body = $this->jsonBody($operation);
        if ($body !== null) {
            $targets = $this->witnesses->findAll($this->schemas->effective($body['schema']), $kind, $operation->dialect, SchemaDirection::Request);
            if ($targets !== []) {
                return ['mediaType' => $body['mediaType'], 'targets' => $targets];
            }
        }
        $sequence = $body === null ? $this->sequenceBody($operation) : null;
        if ($sequence !== null) {
            $targets = $this->items->targets($sequence['mediaType'], $sequence['definition'], $kind, $operation->dialect, SchemaDirection::Request);
            if ($targets !== []) {
                return ['mediaType' => $sequence['mediaType'], 'targets' => $targets];
            }
        }

        $form = $this->formBody($operation);
        if ($form !== null) {
            $targets = $this->forms->values($operation, $form, $kind);
            if ($targets !== []) {
                return ['mediaType' => $form['mediaType'], 'targets' => $targets];
            }
        }

        throw new UnsupportedGeneration(sprintf('Operation "%s" has no JSON body value and no form member with a constructible %s mismatch', $operation->key, $kind));
    }

    /** @return array{mediaType: non-empty-string, name: non-empty-string} */
    public function additionalProperty(Operation $operation): array
    {
        $body = $this->jsonBody($operation);
        if ($body !== null
            && in_array('object', $this->probe->declaredTypes($body['schema']), strict: true)
            && ($body['schema']['additionalProperties'] ?? null) === false
        ) {
            return ['mediaType' => $body['mediaType'], 'name' => self::unusedPropertyName($body['schema']['properties'] ?? null)];
        }

        $sequence = $body === null ? $this->sequenceBody($operation) : null;
        $declared = $sequence === null ? null : $this->items->closedItem($sequence['mediaType'], $sequence['definition'], SchemaDirection::Request);
        if ($sequence !== null && $declared !== null) {
            return ['mediaType' => $sequence['mediaType'], 'name' => self::unusedPropertyName($declared)];
        }
        $form = $this->formBody($operation);
        if ($form !== null && $this->forms->isClosed($form)) {
            return ['mediaType' => $form['mediaType'], 'name' => self::unusedPropertyName($form['schema']['properties'] ?? null)];
        }

        throw new UnsupportedGeneration(sprintf('Operation "%s" has no JSON object, item or form in its body rejecting additional properties', $operation->key));
    }

    /**
     * A declared wildcard media type could match the substitute Content-Type,
     * so such operations fail closed.
     *
     * @return array{mediaType: non-empty-string, invalid: non-empty-string}
     */
    public function mediaTypeMismatch(Operation $operation): array
    {
        $body = $this->jsonBody($operation);
        if ($body === null) {
            throw new UnsupportedGeneration(sprintf('Operation "%s" has no JSON body for a media type mismatch', $operation->key));
        }
        $content = $operation->requestBody['content'] ?? null;
        if (!is_array($content)) {
            throw new UnsupportedGeneration('Request body content must be an object');
        }

        return ['mediaType' => $body['mediaType'], 'invalid' => UndeclaredMediaType::beside($content, $operation->key)];
    }

    /**
     * The multipart part whose declared media type a misuse can contradict.
     *
     * `encoding.contentType` is the one body keyword whose neglect is
     * fail-open: a validator that reads it and ignores it accepts every valid
     * case unchanged, so no amount of valid traffic can tell the two apart.
     * Only a part built to carry the wrong media type can — which is why this
     * exists at all (#80).
     *
     * A declared wildcard would match the substitute type, so a part carrying
     * one is skipped for the next declared part rather than ending the search;
     * an operation whose declared parts are all wildcards fails closed rather
     * than promising a contradiction it cannot construct.
     *
     * @return array{property: string, invalid: non-empty-string}
     */
    public function partContentTypeMismatch(Operation $operation): array
    {
        $wildcard = null;
        foreach ($this->multipartEncoding($operation) as $property => $contentType) {
            if (str_contains($contentType, '*')) {
                $wildcard ??= $contentType;

                continue;
            }
            $allowed = array_map(trim(...), explode(',', strtolower($contentType)));
            $invalid = 'application/x-openapi-misuse';
            while (in_array($invalid, $allowed, strict: true)) {
                $invalid .= '-x';
            }

            return ['property' => (string) $property, 'invalid' => $invalid];
        }

        if ($wildcard !== null) {
            throw new UnsupportedGeneration(sprintf('Operation "%s" declares wildcard part content type "%s"; a contradicting one cannot be promised', $operation->key, $wildcard));
        }

        throw new UnsupportedGeneration(sprintf('Operation "%s" has no multipart body declaring a part content type', $operation->key));
    }

    /**
     * The `contentType` each required multipart property declares, in
     * declaration order. A property without one is left out: its part carries
     * whatever media type the schema implies, and contradicting an implied
     * type would be a statement about this generator rather than about the
     * document.
     *
     * A body that can travel as more than one media type declares no single
     * part list to rewrite — which one a valid case carries is a generation
     * choice, not a document fact — so it declares nothing here.
     *
     * A body whose parts are items by position (OAS 3.2) has at least one, so
     * the first is the one to rewrite.
     *
     * @return array<array-key, non-empty-string>
     */
    private function multipartEncoding(Operation $operation): array
    {
        if (($operation->requestBody['required'] ?? false) !== true) {
            return [];
        }
        $content = $operation->requestBody['content'] ?? null;
        if (!is_array($content) || count($content) !== 1) {
            return [];
        }
        /** @var array<array-key, mixed> $content */
        $mediaType = array_key_first($content);
        if (!is_string($mediaType) || !str_starts_with(MediaType::normalize($mediaType), 'multipart/') || !is_array($content[$mediaType])) {
            return [];
        }
        /** @var array<string, mixed> $definition */
        $definition = $content[$mediaType];
        if (ListBodies::isPositional($mediaType, $definition, $operation->dialect)) {
            $first = CaseMaps::arrayOf(CaseMaps::arrayOf($definition['prefixEncoding'] ?? null)[0] ?? $definition['itemEncoding'] ?? null);

            return isset($first['contentType']) && is_string($first['contentType']) && $first['contentType'] !== '' ? [$first['contentType']] : [];
        }
        $encoding = $definition['encoding'] ?? null;
        $schema = $definition['schema'] ?? null;
        if (!is_array($encoding) || !is_array($schema)) {
            return [];
        }
        // Only a required property: the misuse rewrites a part that is already
        // there, and an optional one is absent from most cases — the case
        // would then record a contradiction it does not carry.
        $required = $schema['required'] ?? null;
        if (!is_array($required)) {
            return [];
        }
        $declared = [];
        foreach (array_keys($encoding) as $property) {
            if (!is_string($property) || $property === '' || !is_array($encoding[$property]) || !in_array($property, $required, strict: true)) {
                continue;
            }
            /** @var array<string, mixed> $configuration */
            $configuration = $encoding[$property];
            // `isset()` narrows the offset for static analysis; the two reads
            // after it are the ones that decide.
            if (isset($configuration['contentType']) && is_string($configuration['contentType']) && $configuration['contentType'] !== '') {
                $declared[$property] = $configuration['contentType'];
            }
        }

        return $declared;
    }

    /**
     * The media type a malformed JSON payload is sent under: the JSON body,
     * or without one the first sequence of JSON values the contract reads.
     *
     * @return non-empty-string
     */
    public function jsonSyntax(Operation $operation): string
    {
        $mediaType = $this->jsonBody($operation)['mediaType'] ?? null;
        if ($mediaType !== null) {
            return $mediaType;
        }
        $sequence = $this->sequenceBody($operation);
        if ($sequence !== null && SequenceWriter::isJson($sequence['mediaType'])) {
            return $sequence['mediaType'];
        }

        throw new UnsupportedGeneration(sprintf('Operation "%s" has no JSON body for a malformed JSON case', $operation->key));
    }

    /** @return array{mediaType: non-empty-string, definition: array<array-key, mixed>}|null */
    private function sequenceBody(Operation $operation): ?array
    {
        if (($operation->requestBody['required'] ?? false) !== true) {
            return null;
        }

        return $this->items->sequence($operation->requestBody['content'] ?? null, $operation->dialect, SchemaDirection::Request);
    }

    /**
     * The form a misuse breaks: only where no required JSON body or sequence
     * takes it.
     *
     * @return FormBody|null
     */
    public function formBody(Operation $operation): ?array
    {
        return $this->jsonBody($operation) === null && $this->sequenceBody($operation) === null ? $this->forms->body($operation) : null;
    }

    /** @return array{mediaType: non-empty-string, schema: array<string, mixed>}|null */
    public function jsonBody(Operation $operation): ?array
    {
        if (($operation->requestBody['required'] ?? false) !== true) {
            return null;
        }
        $content = $operation->requestBody['content'] ?? null;
        if (!is_array($content)) {
            return null;
        }
        /** @var array<array-key, mixed> $content */
        foreach ($content as $mediaType => $definition) {
            if (!is_string($mediaType) || $mediaType === '' || !is_array($definition)) {
                continue;
            }
            if (!MediaType::isJson($mediaType)) {
                continue;
            }
            $schema = $definition['schema'] ?? [];
            if (!is_array($schema) || array_is_list($schema)) {
                // A list is not a schema: `true` admits any value and a body
                // under `false` is being sent to be refused, but a list-shaped
                // "schema" is a malformed contract the generator must reject.
                return null;
            }
            /** @var array<string, mixed> $schema */

            return ['mediaType' => $mediaType, 'schema' => $schema];
        }

        return null;
    }

    /** @return non-empty-string */
    public static function unusedPropertyName(mixed $properties): string
    {
        $name = '__openapi_extra_property__';
        if (is_array($properties)) {
            while (array_key_exists($name, $properties)) {
                $name .= '_';
            }
        }

        return $name;
    }
}
