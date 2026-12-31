<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ConstructibleCategories;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\BodyTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\FormTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ItemTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\JsonBodyWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ParameterTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\QueryStringTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\SentBody;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;

/**
 * Produces invalid request cases through constructive, corpus-safe mutations.
 *
 * The generated value remains corpus-safe; `misuse` identifies the deliberate
 * invalidation and is never interpreted as a secret or a PSR-7 object.
 *
 * @psalm-import-type BodyData from ContractSuite
 * @psalm-import-type CaseData from ContractSuite
 * @psalm-import-type QueryStringData from ContractSuite
 * @psalm-import-type ValueTarget from ParameterTargets
 * @psalm-import-type Kind from JsonBodyWitness
 * @psalm-type CoverageData = array{
 *     covered: list<array{kind: non-empty-string, location: string, name: string}>,
 *     skipped: list<array{kind: non-empty-string, side: 'request'|'parameter'|'body', reason: string}>,
 * }
 * @psalm-import-type Witness from JsonBodyWitness
 *
 * Every arbitrary here yields the exported `CaseData` with `misuse` set to
 * one of: `missing-required`, `type`, `enum`, `const`, `boundary`, `length`,
 * `format`, `pattern`, `additional-properties`, `media-type`,
 * `part-content-type`, `json-syntax`, located in `path`, `query`, `header`,
 * `cookie`, `querystring` or `body`. Under `querystring` (OAS 3.2) the name is
 * the top-level member that was broken, or the parameter's own name when the
 * whole value was.
 *
 * @api
 */
final readonly class NegativeRequestCaseArbitrary
{
    /**
     * The case key each parameter location writes to. Every misuse that
     * targets a parameter goes through this map, so a location can only be
     * mishandled in one place.
     */
    private const array CASE_KEYS = [
        'path' => 'path',
        'query' => 'query',
        'header' => 'headers',
        'cookie' => 'cookies',
    ];

    private ParameterTargets $parameterTargets;

    private BodyTargets $bodyTargets;

    private QueryStringTargets $queryStringTargets;

    private QueryStrings $queryStrings;

    private FormBodies $forms;

    public function __construct(
        private RequestCaseArbitrary $valid = new RequestCaseArbitrary(),
    ) {
        $this->parameterTargets = new ParameterTargets();
        $this->bodyTargets = new BodyTargets();
        $this->queryStringTargets = new QueryStringTargets();
        $this->queryStrings = new QueryStrings();
        $this->forms = new FormBodies();
    }

    /**
     * Drops one required parameter, or the whole required body.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function forOperation(Operation $operation): ArbitraryInterface
    {
        $targets = $this->parameterTargets->missingRequired($operation);

        return $this->overTargets($this->valid->forOperation($operation), $targets, static function (array $target): \Closure {
            /** @var array{location: 'path'|'query'|'header'|'cookie'|'querystring'|'body', name: string} $target */
            $location = $target['location'];
            $name = $target['name'];

            return static function (array $case) use ($location, $name): array {
                /** @var CaseData $case */
                if ($location === 'body') {
                    $case['body'] = null;
                } elseif ($location === 'querystring') {
                    unset($case['querystring']);
                } else {
                    unset($case[self::CASE_KEYS[$location]][$name]);
                }
                $case['misuse'] = ['kind' => 'missing-required', 'location' => $location, 'name' => $name];

                return $case;
            };
        });
    }

    /**
     * Replaces one scalar parameter with a wire value that cannot satisfy its
     * integer, number, boolean, or null schema type.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function typeMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('type', $operation, $this->parameterTargets->typeMismatch($operation));
    }

    /**
     * Replaces one scalar parameter with a value absent from its finite
     * enum.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function enumMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('enum', $operation, $this->parameterTargets->enumMismatch($operation));
    }

    /**
     * Replaces one scalar parameter with a value other than the single one
     * its `const` admits.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function constMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('const', $operation, $this->parameterTargets->constMismatch($operation));
    }

    /**
     * Replaces one numeric parameter with a wire value just outside its
     * `minimum`/`maximum` bound, honouring exclusive bounds, boolean or numeric.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function boundaryMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('boundary', $operation, $this->parameterTargets->boundaryMismatch($operation));
    }

    /**
     * Replaces one string parameter with a wire value whose length falls
     * just outside its `minLength`/`maxLength` bound.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function lengthMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('length', $operation, $this->parameterTargets->lengthMismatch($operation));
    }

    /**
     * Replaces one string parameter with a wire value that provably violates
     * its asserted `format`.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function formatMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('format', $operation, $this->parameterTargets->formatMismatch($operation));
    }

    /**
     * Replaces one string parameter with a searched wire value that provably
     * fails its `pattern`; the pattern itself is the oracle, and an exhausted
     * search budget fails closed.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function patternMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->parameter('pattern', $operation, $this->parameterTargets->patternMismatch($operation));
    }

    /**
     * Adds one undeclared property to a JSON object body whose schema
     * sets `additionalProperties: false`.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function additionalPropertyForOperation(Operation $operation): ArbitraryInterface
    {
        $sent = SentBody::of($operation);

        try {
            $target = $this->bodyTargets->additionalProperty($sent);
        } catch (UnsupportedGeneration $refusal) {
            return $this->parameter('additional-properties', $operation, [$this->queryStringTargets->undeclaredMember($operation) ?? throw $refusal]);
        }
        $name = $target['name'];
        if (FormTargets::isForm($target['mediaType'])) {
            return $this->formMisuse($operation, 'additional-properties', [['name' => $name, 'invalid' => 'true']]);
        }
        if (!MediaType::isJson($target['mediaType'])) {
            return $this->itemWitness($sent, 'additional-properties', $target['mediaType'], [['name' => $name, 'invalid' => true]]);
        }

        return $this->mutateJsonBody($sent, $target['mediaType'], static function (array $case) use ($name): array {
            $body = $case['body'];
            $value = $body['value'] ?? null;
            if ($body === null || !is_array($value)) {
                throw new \LogicException('Required JSON object body expected for an additional property misuse');
            }
            $value[$name] = true;
            $case['body'] = ['mediaType' => $body['mediaType'], 'encoding' => 'json', 'value' => $value];
            $case['misuse'] = ['kind' => 'additional-properties', 'location' => 'body', 'name' => $name];

            return $case;
        }, withMembers: true);
    }

    /**
     * Keeps the schema-valid JSON body but sends it under an undeclared
     * Content-Type, so the media type is the only deviation.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function mediaTypeMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        $operation = SentBody::of($operation);
        $target = $this->bodyTargets->mediaTypeMismatch($operation);
        $invalid = $target['invalid'];

        return $this->mutateJsonBody($operation, $target['mediaType'], static function (array $case) use ($invalid): array {
            $body = $case['body'];
            if ($body === null) {
                throw new \LogicException('Required JSON body expected for a media type misuse');
            }
            $case['body'] = ['mediaType' => $invalid, 'encoding' => 'json', 'value' => $body['value'] ?? null];
            $case['misuse'] = ['kind' => 'media-type', 'location' => 'body', 'name' => 'body'];

            return $case;
        });
    }

    /**
     * Keeps the multipart body valid and sends one part under a media type its
     * `encoding.contentType` does not allow, so the part's declared type is
     * the only deviation.
     *
     * This is the only misuse that can see a validator reading
     * `encoding.contentType` and ignoring it: neglecting the keyword is
     * fail-open, so every valid case passes either way (#80).
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function partContentTypeMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        $operation = SentBody::of($operation);
        $target = $this->bodyTargets->partContentTypeMismatch($operation);
        $property = $target['property'];
        $invalid = $target['invalid'];

        return $this->mutate($operation, static function (array $case) use ($property, $invalid): array {
            $body = $case['body'];
            if ($body === null || !isset($body['parts'])) {
                throw new \LogicException('Required multipart body expected for a part content type misuse');
            }
            $parts = [];
            foreach ($body['parts'] as $part) {
                if ($part['name'] === $property) {
                    $part['contentType'] = $invalid;
                }
                $parts[] = $part;
            }
            $body['parts'] = $parts;
            $case['body'] = $body;
            $case['misuse'] = ['kind' => 'part-content-type', 'location' => 'body', 'name' => $property];

            return $case;
        });
    }

    /**
     * Replaces the JSON body with a deliberately malformed raw JSON
     * payload under the declared media type.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function malformedJsonForOperation(Operation $operation): ArbitraryInterface
    {
        try {
            $mediaType = $this->bodyTargets->jsonSyntax(SentBody::of($operation));
        } catch (UnsupportedGeneration $refusal) {
            return $this->malformedQueryString($operation, $this->queryStringTargets->jsonParameter($operation) ?? throw $refusal);
        }
        $operation = SentBody::of($operation);

        // Unfiltered, unlike the other two body mutations (#97): this one
        // replaces the body wholesale and never reads the valid case's
        // `value`, so a draw that carried a multipart or form body is as good
        // a base as a JSON one. Filtering would discard most draws of a
        // multi-media-type body for nothing.
        return $this->mutate($operation, static function (array $case) use ($mediaType): array {
            $case['body'] = ['mediaType' => $mediaType, 'encoding' => 'raw', 'value' => '{"malformed":'];
            $case['misuse'] = ['kind' => 'json-syntax', 'location' => 'body', 'name' => 'body'];

            return $case;
        });
    }

    /** @return ArbitraryInterface<CaseData> */
    private function malformedQueryString(Operation $operation, string $name): ArbitraryInterface
    {
        /** @var ArbitraryInterface<CaseData> $mutated */
        $mutated = Gen::map($this->withQueryString($operation), static function (array $case) use ($name): array {
            /** @var CaseData $case */
            $queryString = $case['querystring'] ?? throw new \LogicException('A querystring misuse needs a querystring value');
            $case['querystring'] = array_replace($queryString, ['encoding' => 'raw', 'value' => '{"malformed":']);
            $case['misuse'] = ['kind' => 'json-syntax', 'location' => 'querystring', 'name' => $name];

            return $case;
        });

        return $mutated;
    }

    /**
     * Replaces one top-level value of the JSON body with one that
     * cannot satisfy its single declared schema type.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyTypeMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('type', $operation);
    }

    /**
     * Replaces one top-level value of the JSON body with a value
     * absent from its finite scalar enum.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyEnumMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('enum', $operation);
    }

    /**
     * Replaces one top-level value of the JSON body with a value
     * other than the single one its `const` admits.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyConstMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('const', $operation);
    }

    /**
     * Replaces one top-level numeric value of the JSON body with one
     * just outside its `minimum`/`maximum` bound, honouring exclusive bounds,
     * boolean or numeric.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyBoundaryMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('boundary', $operation);
    }

    /**
     * Replaces one top-level string or array value of the JSON body
     * with one whose length falls just outside its `minLength`/`maxLength` or
     * `minItems`/`maxItems` bound.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyLengthMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('length', $operation);
    }

    /**
     * Replaces one top-level string value of the JSON body with a
     * fixed witness that provably violates its asserted `format`.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyFormatMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('format', $operation);
    }

    /**
     * Replaces one top-level string value of the JSON body with a
     * searched witness that provably fails its `pattern`; the pattern itself
     * is the oracle, and an exhausted search budget fails closed.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function bodyPatternMismatchForOperation(Operation $operation): ArbitraryInterface
    {
        return $this->bodyWitness('pattern', $operation);
    }

    /**
     * Writes one body target's invalid value over the top-level JSON property
     * it names (or over the scalar root, named `$`) and records the kind with
     * `location: 'body'`.
     *
     * Built on the valid cases that carry the JSON media type the target was
     * found under: a body declared under several media types is generated
     * under each of them, and only the JSON one has the value to overwrite.
     *
     * @param Kind $kind
     * @return ArbitraryInterface<CaseData>
     */
    private function bodyWitness(string $kind, Operation $operation): ArbitraryInterface
    {
        $sent = SentBody::of($operation);
        $found = $this->bodyTargets->bodyWitness($sent, $kind);
        $mediaType = $found['mediaType'];
        if (FormTargets::isForm($mediaType)) {
            return $this->formMisuse($operation, $kind, $found['targets']);
        }
        if (!MediaType::isJson($mediaType)) {
            return $this->itemWitness($sent, $kind, $mediaType, $found['targets']);
        }

        return $this->overTargets($this->jsonCases($sent, $mediaType, withMembers: $this->namesMember($found['targets'])), $found['targets'], static function (array $target) use ($kind): \Closure {
            /** @var array{name: string, invalid: Witness} $target */
            $name = $target['name'];
            $invalid = $target['invalid'];

            return static function (array $case) use ($kind, $name, $invalid): array {
                /** @var CaseData $case */
                $body = $case['body'];
                if ($body === null) {
                    throw new \LogicException('Required JSON body expected for a body witness misuse');
                }
                if ($name === JsonBodyWitness::ROOT) {
                    $value = $invalid;
                } else {
                    /** @var array<array-key, mixed>|null $members */
                    $members = $body['value'] ?? null;
                    if (!is_array($members)) {
                        throw new \LogicException('Required JSON body value expected for a property misuse');
                    }
                    if (array_is_list($members) && $members !== []) {
                        throw new \LogicException('Required JSON object body expected for a property misuse');
                    }
                    // `array_replace()` rather than an element write: it keeps
                    // a numeric-string property name (`'12'`) the int key PHP
                    // gave it, in the position the valid case put it.
                    $value = array_replace($members, [$name => $invalid]);
                }
                $case['body'] = ['mediaType' => $body['mediaType'], 'encoding' => 'json', 'value' => $value];
                $case['misuse'] = ['kind' => $kind, 'location' => 'body', 'name' => $name];

                return $case;
            };
        });
    }

    /**
     * Writes one target over a member of a form.
     *
     * The form is drawn beside the valid case rather than taken from it: an
     * optional one is absent from half of them, and an operation may offer
     * another media type.
     *
     * @param Kind|'additional-properties' $kind
     * @param non-empty-list<array{name: string, invalid: Witness}> $targets
     * @return ArbitraryInterface<CaseData>
     */
    private function formMisuse(Operation $operation, string $kind, array $targets): ArbitraryInterface
    {
        $form = $this->bodyTargets->formBody(SentBody::of($operation));
        if ($form === null) {
            throw new \LogicException('Form body expected for a form misuse');
        }

        // The valid case first: it refuses a form that cannot be generated, by name.
        $valid = $this->valid->forOperation($operation);
        $body = $this->forms->arbitrary($form['mediaType'], $form['schema'], $form['definition']);
        /** @var ArbitraryInterface<CaseData> $cases */
        $cases = Gen::map(Gen::record(['case' => $valid, 'form' => $body]), static function (array $draw): array {
            /** @var array{case: CaseData, form: BodyData} $draw */
            return array_replace($draw['case'], ['body' => $draw['form']]);
        });

        return $this->overTargets($cases, $targets, static function (array $target) use ($kind): \Closure {
            /** @var array{name: string, invalid: Witness} $target */
            return static function (array $case) use ($kind, $target): array {
                /** @var CaseData $case */
                $body = $case['body'] ?? throw new \LogicException('Form body expected for a form misuse');
                $case['body'] = array_replace($body, ['value' => array_replace(CaseMaps::arrayOf($body['value'] ?? null), [$target['name'] => $target['invalid']])]);
                $case['misuse'] = ['kind' => $kind, 'location' => 'body', 'name' => $target['name']];

                return $case;
            };
        });
    }

    /**
     * The same misuse inside the first item of a sequence body (OAS 3.2),
     * built on the valid cases that carry the sequence.
     *
     * @param Kind|'additional-properties' $kind
     * @param non-empty-list<array{name: string, invalid: Witness}> $targets
     * @return ArbitraryInterface<CaseData>
     */
    private function itemWitness(Operation $operation, string $kind, string $mediaType, array $targets): ArbitraryInterface
    {
        // One object or none: the targets of one body are its properties, or
        // its scalar root alone.
        $name = $targets[0]['name'];
        $cases = Gen::filter($this->valid->forOperation($operation), static fn(array $case): bool => ItemTargets::admits($case['body'] ?? null, $mediaType, $name));

        return $this->overTargets($cases, $targets, static function (array $target) use ($kind): \Closure {
            /** @var array{name: string, invalid: Witness} $target */
            return static function (array $case) use ($kind, $target): array {
                /** @var CaseData $case */
                $body = $case['body'];
                if ($body === null) {
                    throw new \LogicException('Required sequence body expected for an item misuse');
                }
                $case['body'] = array_replace($body, ['value' => ItemTargets::written(CaseMaps::arrayOf($body['value'] ?? null), $target['name'], $target['invalid'])]);
                $case['misuse'] = ['kind' => $kind, 'location' => 'body', 'name' => $target['name']];

                return $case;
            };
        });
    }

    /**
     * Writes one target's invalid wire value over the parameter it names.
     * Every parameter misuse differs only in the `kind` it records, so they
     * all come through here rather than restating the location handling.
     *
     * The write is an assignment, not a replacement: an optional parameter
     * the valid case left out is carried by the negative one, which is what
     * lets every category target optional parameters at all (#93).
     *
     * @param Kind|'additional-properties' $kind
     * @param non-empty-list<ValueTarget> $targets
     * @return ArbitraryInterface<CaseData>
     */
    private function parameter(string $kind, Operation $operation, array $targets): ArbitraryInterface
    {
        return $this->overTargets($this->withQueryString($operation), $targets, static function (array $target) use ($kind): \Closure {
            /** @var ValueTarget $target */
            return static function (array $case) use ($kind, $target): array {
                /** @var CaseData $case */
                $broken = self::withInvalid($case, $target);
                $broken['misuse'] = ['kind' => $kind, 'location' => $target['location'], 'name' => $target['name']];

                return $broken;
            };
        });
    }

    /**
     * The valid cases, each sending the querystring parameter where the
     * operation declares one. The other maps take an invalid value for a
     * parameter the case left out; a member of a query string needs the value
     * around it.
     *
     * @return ArbitraryInterface<CaseData>
     */
    private function withQueryString(Operation $operation): ArbitraryInterface
    {
        $valid = $this->valid->forOperation($operation);
        $present = $this->queryStrings->present($operation);
        if (!$present instanceof ArbitraryInterface) {
            return $valid;
        }

        /** @var ArbitraryInterface<CaseData> $carrying */
        $carrying = Gen::map(Gen::record(['case' => $valid, 'querystring' => $present]), static function (array $draw): array {
            /** @var array{case: CaseData, querystring: QueryStringData} $draw */
            return array_merge($draw['case'], ['querystring' => $draw['querystring']]);
        });

        return $carrying;
    }

    /**
     * @param CaseData $case
     * @param ValueTarget $target
     * @return CaseData
     */
    private static function withInvalid(array $case, array $target): array
    {
        $location = $target['location'];
        $invalid = $target['invalid'];
        if ($location === 'querystring' && isset($case['querystring'])) {
            $case['querystring'] = self::queryStringWith($case['querystring'], $target['member'] ?? null, $invalid);

            return $case;
        }
        if ($location === 'querystring' || !is_string($invalid)) {
            throw new \LogicException('A querystring misuse needs a querystring value, and any other parameter misuse a wire string');
        }
        if ($location === 'query') {
            $case['query'][$target['name']] = $invalid;

            return $case;
        }
        $case[self::CASE_KEYS[$location]][$target['name']] = $invalid;

        return $case;
    }

    /**
     * @param QueryStringData $queryString
     * @param Witness $invalid
     * @return QueryStringData
     */
    private static function queryStringWith(array $queryString, ?string $member, int|float|bool|string|array $invalid): array
    {
        if ($member === null) {
            return array_replace($queryString, ['value' => $invalid]);
        }

        // `array_replace()` keeps a numeric member name in its place. A JSON
        // value that is not an object (`null` under a type union) has no
        // members to keep.
        $members = is_array($queryString['value']) ? $queryString['value'] : [];

        return array_replace($queryString, ['value' => array_replace($members, [$member => $invalid])]);
    }

    /**
     * Every misuse this operation admits, and the reason for each one it does
     * not — without drawing anything.
     *
     * Whether a category is constructible is a pure function of the document,
     * and until this existed the only way to find out was to sample: build
     * `negativeCases()`, draw a few hundred times and tally `misuse`. That
     * works, but it cannot prove a negative — a category absent from 300 draws
     * might appear at 10 000 — and it cannot say *why* one is absent.
     *
     * The gap mattered exactly where the information was needed. A hand-written
     * test asserting `per_page > maximum` → 422 was deleted twice in one
     * document on the premise that the negative phase built that case itself.
     * It did not, both deletions passed review, and the suite stayed green
     * either way: a green suite looks identical whether a category is
     * generating and the application is correctly rejecting, or the category
     * was never constructed. `assertSame($expected, $suite->negativeCoverage())`
     * fails the moment such a deletion lands (#101).
     *
     * @return CoverageData
     */
    public function coverageForOperation(Operation $operation): array
    {
        $covered = [];
        $skipped = [];
        foreach ($this->categories($operation) as ['kind' => $kind, 'side' => $side, 'find' => $find, 'build' => $build]) {
            try {
                // Built, not only found: a target the category cannot draw a
                // case for is not exercised, and reporting it covered was the
                // claim #185 retracts.
                $build();
                foreach ($find() as $target) {
                    $covered[] = ['kind' => $kind, 'location' => $target['location'], 'name' => $target['name']];
                }
            } catch (UnsupportedGeneration $refusal) {
                $skipped[] = ['kind' => $kind, 'side' => $side, 'reason' => $refusal->getMessage()];
            }
        }

        return ['covered' => $covered, 'skipped' => $skipped];
    }

    /**
     * Every negative category the operation supports constructively, keyed
     * by its name, in the order {@see anyForOperation()} weights them. A
     * category the document gives no target is absent; why it is absent is
     * what {@see coverageForOperation()} reports.
     *
     * The key is the misuse kind for the categories over the request as a
     * whole and over the parameters (`missing-required`, `type`, `enum`,
     * `const`, `boundary`, `length`, `format`, `pattern`), the kind for the
     * body-level ones (`additional-properties`, `media-type`,
     * `part-content-type`, `json-syntax`), and `body-` plus the kind for the
     * seven body value categories (`body-type` … `body-pattern`), whose
     * `misuse.kind` is the same as their parameter twins' (#164).
     *
     * @return array<non-empty-string, ArbitraryInterface<CaseData>>
     */
    public function categoriesForOperation(Operation $operation): array
    {
        return ConstructibleCategories::built(array_map(
            static fn(array $category): \Closure => $category['build'],
            $this->categories($operation),
        ));
    }

    /**
     * Weighted choice among every category of {@see categoriesForOperation()},
     * each with the same weight; an operation with no constructible category
     * fails closed with {@see UnsupportedGeneration}. This is the union
     * {@see ContractSuite::negativeCases()} draws from.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function anyForOperation(Operation $operation): ArbitraryInterface
    {
        return ConstructibleCategories::union(
            $this->categoriesForOperation($operation),
            sprintf('Operation "%s" supports no constructible negative case category', $operation->key),
        );
    }

    /**
     * The one registry of negative categories: each one's key, its kind and
     * side, the finder that decides whether it is constructible, and the
     * arbitrary that builds it. The order is the weighting order of
     * {@see anyForOperation()} — draws depend on it, so a new category is
     * appended, never inserted (#164).
     *
     * The finders are the ones the arbitraries use, so a category listed as
     * covered is one an arbitrary can build and a category listed as skipped
     * carries the refusal an arbitrary would have thrown.
     *
     * A category is identified by its kind *and* its side: `format` names one
     * category over the parameters and another over the body, and a refusal
     * that did not say which would be unreadable.
     *
     * @return array<non-empty-string, array{
     *     kind: non-empty-string,
     *     side: 'request'|'parameter'|'body',
     *     find: \Closure(): list<array{location: string, name: string}>,
     *     build: \Closure(): ArbitraryInterface<CaseData>,
     * }>
     */
    private function categories(Operation $operation): array
    {
        $body = static fn(string $name): array => [['location' => 'body', 'name' => $name]];

        return [
            'missing-required' => [
                'kind' => 'missing-required',
                'side' => 'request',
                'find' => fn(): array => $this->located($this->parameterTargets->missingRequired($operation)),
                'build' => fn(): ArbitraryInterface => $this->forOperation($operation),
            ],
            'type' => $this->parameterCategory('type', fn(): array => $this->parameterTargets->typeMismatch($operation), fn(): ArbitraryInterface => $this->typeMismatchForOperation($operation)),
            'enum' => $this->parameterCategory('enum', fn(): array => $this->parameterTargets->enumMismatch($operation), fn(): ArbitraryInterface => $this->enumMismatchForOperation($operation)),
            'const' => $this->parameterCategory('const', fn(): array => $this->parameterTargets->constMismatch($operation), fn(): ArbitraryInterface => $this->constMismatchForOperation($operation)),
            'boundary' => $this->parameterCategory('boundary', fn(): array => $this->parameterTargets->boundaryMismatch($operation), fn(): ArbitraryInterface => $this->boundaryMismatchForOperation($operation)),
            'length' => $this->parameterCategory('length', fn(): array => $this->parameterTargets->lengthMismatch($operation), fn(): ArbitraryInterface => $this->lengthMismatchForOperation($operation)),
            'format' => $this->parameterCategory('format', fn(): array => $this->parameterTargets->formatMismatch($operation), fn(): ArbitraryInterface => $this->formatMismatchForOperation($operation)),
            'pattern' => $this->parameterCategory('pattern', fn(): array => $this->parameterTargets->patternMismatch($operation), fn(): ArbitraryInterface => $this->patternMismatchForOperation($operation)),
            'additional-properties' => [
                'kind' => 'additional-properties',
                'side' => 'body',
                'find' => function () use ($operation, $body): array {
                    try {
                        return $body($this->bodyTargets->additionalProperty(SentBody::of($operation))['name']);
                    } catch (UnsupportedGeneration $refusal) {
                        return $this->located([$this->queryStringTargets->undeclaredMember($operation) ?? throw $refusal]);
                    }
                },
                'build' => fn(): ArbitraryInterface => $this->additionalPropertyForOperation($operation),
            ],
            'media-type' => [
                'kind' => 'media-type',
                'side' => 'body',
                'find' => function () use ($operation, $body): array {
                    $this->bodyTargets->mediaTypeMismatch(SentBody::of($operation));

                    return $body('body');
                },
                'build' => fn(): ArbitraryInterface => $this->mediaTypeMismatchForOperation($operation),
            ],
            'part-content-type' => [
                'kind' => 'part-content-type',
                'side' => 'body',
                'find' => fn(): array => $body($this->bodyTargets->partContentTypeMismatch(SentBody::of($operation))['property']),
                'build' => fn(): ArbitraryInterface => $this->partContentTypeMismatchForOperation($operation),
            ],
            'json-syntax' => [
                'kind' => 'json-syntax',
                'side' => 'body',
                'find' => function () use ($operation, $body): array {
                    try {
                        $this->bodyTargets->jsonSyntax(SentBody::of($operation));
                    } catch (UnsupportedGeneration $refusal) {
                        return [['location' => 'querystring', 'name' => $this->queryStringTargets->jsonParameter($operation) ?? throw $refusal]];
                    }

                    return $body('body');
                },
                'build' => fn(): ArbitraryInterface => $this->malformedJsonForOperation($operation),
            ],
            'body-type' => $this->bodyValueCategory($operation, 'type', fn(): ArbitraryInterface => $this->bodyTypeMismatchForOperation($operation)),
            'body-enum' => $this->bodyValueCategory($operation, 'enum', fn(): ArbitraryInterface => $this->bodyEnumMismatchForOperation($operation)),
            'body-const' => $this->bodyValueCategory($operation, 'const', fn(): ArbitraryInterface => $this->bodyConstMismatchForOperation($operation)),
            'body-boundary' => $this->bodyValueCategory($operation, 'boundary', fn(): ArbitraryInterface => $this->bodyBoundaryMismatchForOperation($operation)),
            'body-length' => $this->bodyValueCategory($operation, 'length', fn(): ArbitraryInterface => $this->bodyLengthMismatchForOperation($operation)),
            'body-format' => $this->bodyValueCategory($operation, 'format', fn(): ArbitraryInterface => $this->bodyFormatMismatchForOperation($operation)),
            'body-pattern' => $this->bodyValueCategory($operation, 'pattern', fn(): ArbitraryInterface => $this->bodyPatternMismatchForOperation($operation)),
        ];
    }

    /**
     * @param non-empty-string $kind
     * @param \Closure(): list<array{location: string, name: string, invalid?: mixed, member?: null|string}> $find
     * @param \Closure(): ArbitraryInterface<CaseData> $build
     * @return array{kind: non-empty-string, side: 'parameter', find: \Closure(): list<array{location: string, name: string}>, build: \Closure(): ArbitraryInterface<CaseData>}
     */
    private function parameterCategory(string $kind, \Closure $find, \Closure $build): array
    {
        return ['kind' => $kind, 'side' => 'parameter', 'find' => fn(): array => $this->located($find()), 'build' => $build];
    }

    /**
     * @param Kind $kind
     * @param \Closure(): ArbitraryInterface<CaseData> $build
     * @return array{kind: non-empty-string, side: 'body', find: \Closure(): list<array{location: string, name: string}>, build: \Closure(): ArbitraryInterface<CaseData>}
     */
    private function bodyValueCategory(Operation $operation, string $kind, \Closure $build): array
    {
        return [
            'kind' => $kind,
            'side' => 'body',
            'find' => fn(): array => array_map(
                static fn(array $target): array => ['location' => 'body', 'name' => $target['name']],
                $this->bodyTargets->bodyWitness(SentBody::of($operation), $kind)['targets'],
            ),
            'build' => $build,
        ];
    }

    /**
     * Drops the witness value from a target list: coverage reports where a
     * category lands, not what it writes there.
     *
     * @param list<array{location: string, name: string, invalid?: mixed, member?: null|string}> $targets
     * @return list<array{location: string, name: string}>
     */
    private function located(array $targets): array
    {
        return array_map(
            static fn(array $target): array => ['location' => $target['location'], 'name' => $target['name']],
            $targets,
        );
    }

    /**
     * Draws a target alongside the valid case, so repeated draws of one
     * category spread across every parameter the document declares that way
     * rather than landing on the first eligible one forever (#99).
     *
     * `Gen::elements()` shrinks toward the head of the list, which is
     * declaration order, so the minimal counterexample is the target the
     * first-match search used to return.
     *
     * @param ArbitraryInterface<CaseData> $valid
     * @param non-empty-list<array<string, mixed>> $targets
     * @param \Closure(array<string, mixed>): \Closure(CaseData): CaseData $mutationFor
     * @return ArbitraryInterface<CaseData>
     */
    private function overTargets(ArbitraryInterface $valid, array $targets, \Closure $mutationFor): ArbitraryInterface
    {
        // The valid case is drawn first and the target second, so a case
        // carries the same body its seed produces on its own — the mutation
        // lands beside what the valid draw built, never in place of it.
        $drawn = Gen::record(['case' => $valid, 'target' => Gen::elements($targets)]);

        /** @var ArbitraryInterface<CaseData> $mutated */
        $mutated = Gen::map($drawn, static function (array $draw) use ($mutationFor): array {
            /** @var array{case: CaseData, target: array<string, mixed>} $draw */
            return $mutationFor($draw['target'])($draw['case']);
        });

        return $mutated;
    }

    /**
     * Mutates only the valid cases that carry one JSON media type.
     *
     * Since #79 a body declared under several media types is generated under
     * each of them, so a valid case for an operation offering
     * `multipart/form-data` beside `application/json` carries parts and no
     * `value`. A mutation that rewrites that `value` — or that promises to
     * keep it while changing something else — is built on the media type its
     * target was found under rather than on the unfiltered valid cases (#97).
     *
     * @param non-empty-string $mediaType
     * @param \Closure(CaseData): CaseData $mutation
     * @return ArbitraryInterface<CaseData>
     */
    private function mutateJsonBody(Operation $operation, string $mediaType, \Closure $mutation, bool $withMembers = false): ArbitraryInterface
    {
        /** @var ArbitraryInterface<CaseData> $mutated */
        $mutated = Gen::map($this->jsonCases($operation, $mediaType, $withMembers), $mutation);

        return $mutated;
    }

    /** @param list<array{name: string, ...}> $targets */
    private function namesMember(array $targets): bool
    {
        return array_filter($targets, static fn(array $target): bool => $target['name'] !== JsonBodyWitness::ROOT) !== [];
    }

    /**
     * The valid cases of this operation that carry one JSON media type, and
     * an object under it when the misuse is written into a member.
     *
     * @param non-empty-string $mediaType
     * @return ArbitraryInterface<CaseData>
     */
    private function jsonCases(Operation $operation, string $mediaType, bool $withMembers = false): ArbitraryInterface
    {
        $carriesJson = static function (array $case) use ($mediaType, $withMembers): bool {
            /** @var CaseData $case */
            $body = $case['body'];

            return $body !== null && $body['encoding'] === 'json' && $body['mediaType'] === $mediaType
                && (!$withMembers || CaseMaps::isMap($body['value'] ?? null));
        };

        return Gen::filter($this->valid->forOperation($operation), $carriesJson);
    }

    /**
     * @param \Closure(CaseData): CaseData $mutation
     * @return ArbitraryInterface<CaseData>
     */
    private function mutate(Operation $operation, \Closure $mutation): ArbitraryInterface
    {
        /** @var ArbitraryInterface<CaseData> $mutated */
        $mutated = Gen::map($this->valid->forOperation($operation), $mutation);

        return $mutated;
    }
}
