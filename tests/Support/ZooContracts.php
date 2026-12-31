<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests\Support;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\CallableTransport;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\Random;

/**
 * The "zoo": one operation per schema feature the valid phase has to get
 * right end to end (materialize → validate → transport → validate the
 * exchange), shared between property bodies and their generator providers.
 */
final class ZooContracts
{
    /** @var list<string> */
    public const array VALID_OPERATIONS = [
        'strings.get', 'enum.get', 'users.create', 'merged.create', 'extras.create',
        'nested.create', 'health.get', 'version.get', 'files.get',
        'delimited.get', 'reserved.get', 'unions.get', 'uploads.create', 'dual.create',
        'encoded.create', 'mixed.create', 'numeric.create', 'headers.get', 'verified.get',
        'search.get', 'narrowed.create', 'bounded.create', 'pages.get', 'profiles.create',
        'labels.get', 'labels.search', 'patternLabels.create', 'sparse.create', 'amounts.create', 'settings.create', 'precise.get',
        'tree.create', 'shipments.create',
        'composed.create', 'codes.create', 'nullableObjects.create', 'years.create', 'annotated.create',
        'parts.create', 'owners.create',
        'prices.create', 'batches.create', 'hosts.create', 'notes.create', 'blobs.put',
        'animals.create', 'contacts.create', 'memos.create', 'charges.list', 'charges.create', 'parties.create', 'notes.put', 'preferences.update',
        'reports.get', 'filters.query', 'audits.get', 'lookups.get', 'sessions.get', 'documents.copy',
        'imports.create', 'sequences.create', 'signals.create', 'bundles.create',
    ];

    /**
     * The operations the generator refuses, declared to pin the reason.
     *
     * @var list<string>
     */
    public const array REFUSED_OPERATIONS = ['uuid.get', 'links.get', 'conflict.create'];

    /**
     * The operations declared by the OAS 3.0 document, where `nullable` is a
     * keyword rather than a stray annotation.
     *
     * @var list<string>
     */
    public const array LEGACY_OPERATIONS = ['search.get', 'narrowed.create', 'bounded.create', 'owners.create', 'notes.put'];

    /**
     * The operations declared by the OAS 3.2 document: what the version added
     * to a request.
     *
     * @var list<string>
     */
    public const array MODERN_OPERATIONS = ['reports.get', 'filters.query', 'audits.get', 'lookups.get', 'sessions.get', 'documents.copy', 'imports.create', 'sequences.create', 'signals.create', 'bundles.create'];

    public static function contract(): Contract
    {
        return Contract::fromArray(self::document());
    }

    /**
     * The document behind {@see contract()}, as an array, so it can be
     * recorded into a portable corpus alongside the cases generated from it.
     *
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        $user = [
            'type' => 'object',
            'required' => ['id', 'name', 'profile'],
            'additionalProperties' => false,
            'properties' => [
                'id' => ['type' => 'integer', 'readOnly' => true],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8],
                'profile' => [
                    'type' => 'object',
                    'required' => ['slug', 'createdAt'],
                    'additionalProperties' => false,
                    'properties' => [
                        'slug' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                        'createdAt' => ['type' => 'string', 'format' => 'date-time', 'readOnly' => true],
                    ],
                ],
                'history' => ['type' => 'array', 'maxItems' => 2, 'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => [
                        'at' => ['type' => 'string', 'readOnly' => true],
                        'note' => ['type' => 'string', 'maxLength' => 4],
                    ],
                ]],
            ],
            'example' => ['id' => 7, 'name' => 'Ann', 'profile' => ['slug' => 'ann', 'createdAt' => '2024-01-01T00:00:00Z'], 'history' => [['at' => 'x', 'note' => 'hi']]],
        ];

        return [
            'openapi' => '3.1.0',
            'paths' => [
                '/strings/{key}/tags/{tag}' => ['get' => [
                    'operationId' => 'strings.get',
                    'parameters' => [
                        ['name' => 'key', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                        ['name' => 'tag', 'in' => 'path', 'required' => true, 'style' => 'label', 'schema' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string', 'maxLength' => 4]]],
                        ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 3]],
                    ],
                    'responses' => ['200' => ['content' => ['application/json' => ['schema' => ['type' => 'object']]]]],
                ]],
                '/enum/{mode}' => ['get' => [
                    'operationId' => 'enum.get',
                    'parameters' => [['name' => 'mode', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'enum' => ['', 'a/b', 'ok', 'x\\y']]]],
                    'responses' => ['204' => []],
                ]],
                '/users' => ['post' => [
                    'operationId' => 'users.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $user]]],
                    'responses' => ['201' => ['content' => ['application/json' => ['schema' => $user]]]],
                ]],
                '/merged' => ['post' => [
                    'operationId' => 'merged.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['allOf' => [
                        ['type' => 'object', 'required' => ['a'], 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string', 'maxLength' => 3], 'b' => ['type' => 'integer']]],
                        ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'minLength' => 1]], 'required' => ['b']],
                    ]]]]],
                    'responses' => ['204' => []],
                ]],
                '/conflict' => ['post' => [
                    'operationId' => 'conflict.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['allOf' => [
                        ['type' => 'object', 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string']]],
                        ['type' => 'object', 'properties' => ['b' => ['type' => 'integer']]],
                    ]]]]],
                    'responses' => ['204' => []],
                ]],
                '/extras' => ['post' => [
                    'operationId' => 'extras.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object', 'minProperties' => 1, 'maxProperties' => 3,
                        'additionalProperties' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                '/nested' => ['post' => [
                    'operationId' => 'nested.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object', 'minProperties' => 1, 'maxProperties' => 2,
                        'additionalProperties' => [
                            'type' => 'object', 'maxProperties' => 1,
                            'properties' => ['n' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9]],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                '/health' => ['get' => [
                    'operationId' => 'health.get',
                    'responses' => ['200' => ['content' => ['text/plain' => []]]],
                ]],
                '/version' => ['get' => [
                    'operationId' => 'version.get',
                    'responses' => ['200' => ['content' => ['text/plain' => ['schema' => ['type' => 'string', 'maxLength' => 5]]]]],
                ]],
                '/files/{id}' => ['get' => [
                    'operationId' => 'files.get',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]]],
                    'responses' => ['200' => ['content' => ['application/octet-stream' => ['schema' => ['type' => 'string', 'format' => 'binary']]]]],
                ]],
                '/uuid/{id}' => ['get' => [
                    'operationId' => 'uuid.get',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid', 'maxLength' => 10]]],
                    'responses' => ['204' => []],
                ]],
                '/links/{href}' => ['get' => [
                    'operationId' => 'links.get',
                    'parameters' => [['name' => 'href', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uri']]],
                    'responses' => ['204' => []],
                ]],
                // A delimited style has no escape for its own separator, so no
                // generated value may carry one — the alphabet is narrowed at
                // compile time rather than the value filtered afterwards.
                '/delimited' => ['get' => [
                    'operationId' => 'delimited.get',
                    'parameters' => [
                        ['name' => 'spaced', 'in' => 'query', 'required' => true, 'style' => 'spaceDelimited', 'explode' => false,
                            'schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 4, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]]],
                        ['name' => 'piped', 'in' => 'query', 'required' => true, 'style' => 'pipeDelimited', 'explode' => false,
                            'schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 4, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]]],
                        ['name' => 'labelled', 'in' => 'query', 'required' => true, 'style' => 'spaceDelimited', 'explode' => false,
                            'schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'items' => ['type' => 'string', 'enum' => ['red', 'sky blue', 'green']]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                // `allowReserved` widens what may travel raw, but not into a
                // character the style uses as a separator: the contract would
                // then read one item as two.
                '/reserved' => ['get' => [
                    'operationId' => 'reserved.get',
                    'parameters' => [
                        ['name' => 'path', 'in' => 'query', 'required' => true, 'allowReserved' => true,
                            'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8]],
                        ['name' => 'items', 'in' => 'query', 'required' => true, 'allowReserved' => true, 'style' => 'form', 'explode' => false,
                            'schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]]],
                        ['name' => 'map', 'in' => 'query', 'required' => true, 'allowReserved' => true, 'style' => 'form', 'explode' => false,
                            'schema' => ['type' => 'object', 'minProperties' => 1, 'maxProperties' => 2,
                                'additionalProperties' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                // A required multipart container has to be generated non-empty:
                // an empty array becomes zero parts, and a multipart entity
                // with no parts is not one.
                '/uploads' => ['post' => [
                    'operationId' => 'uploads.create',
                    'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['tags'],
                            'additionalProperties' => false,
                            'properties' => [
                                'tags' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4]],
                                'note' => ['type' => 'string', 'maxLength' => 4],
                            ],
                        ],
                    ]]],
                    'responses' => ['204' => []],
                ]],
                // Two supported media types: only the first used to be
                // generated, so the other was declared and never exercised.
                '/dual' => ['post' => [
                    'operationId' => 'dual.create',
                    'requestBody' => ['required' => true, 'content' => [
                        'application/json' => ['schema' => [
                            'type' => 'object', 'required' => ['name'], 'additionalProperties' => false,
                            'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
                        ]],
                        'application/x-www-form-urlencoded' => ['schema' => [
                            'type' => 'object', 'required' => ['name'], 'additionalProperties' => false,
                            'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
                        ]],
                    ]],
                    'responses' => ['204' => []],
                ]],
                // A JSON body offered beside a multipart one. The body
                // mutations that rewrite the JSON value are built on the
                // media type they found their target under, so a multipart
                // draw cannot reach them (#97).
                '/mixed' => ['post' => [
                    'operationId' => 'mixed.create',
                    'requestBody' => ['required' => true, 'content' => [
                        'application/json' => ['schema' => [
                            'type' => 'object', 'required' => ['note'], 'additionalProperties' => false,
                            'properties' => ['note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
                        ]],
                        'multipart/form-data' => ['schema' => [
                            'type' => 'object', 'required' => ['note'], 'additionalProperties' => false,
                            'properties' => ['note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
                        ]],
                    ]],
                    'responses' => ['204' => []],
                ]],
                // `encoding.contentType` names the media type of one part.
                // It used to be read and then ignored, so a part could carry
                // any type at all and still validate.
                '/encoded' => ['post' => [
                    'operationId' => 'encoded.create',
                    'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['note'],
                            'additionalProperties' => false,
                            'properties' => [
                                'note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6],
                                'tag' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4],
                            ],
                        ],
                        'encoding' => ['note' => ['contentType' => 'text/plain'], 'tag' => ['contentType' => 'text/plain']],
                    ]]],
                    'responses' => ['204' => []],
                ]],
                // A property name that is a decimal integer is a string in
                // JSON and an int key in PHP. The whole property used to be
                // dropped on the way in, which validated a body nobody
                // declared. `12` is required so the member map is never a PHP
                // list — an object whose only member is `0` encodes as a JSON
                // array, and that is a separate limit pinned on its own.
                '/numeric' => ['post' => [
                    'operationId' => 'numeric.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['12'],
                        'additionalProperties' => false,
                        'properties' => [
                            '0' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4],
                            '12' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // The two shapes a hand-maintained keyword list got wrong: a
                // format beside a length bound had neither category, and an
                // integer enum was contradicted by a string that broke the
                // type as well (#100, #102).
                '/verified' => ['get' => [
                    'operationId' => 'verified.get',
                    'parameters' => [
                        ['name' => 'email', 'in' => 'query', 'required' => true,
                            'schema' => ['type' => 'string', 'format' => 'email', 'maxLength' => 255]],
                        ['name' => 'grade', 'in' => 'query', 'required' => true,
                            'schema' => ['type' => 'integer', 'enum' => [1, 2, 3]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                // A header field value is read exactly as sent, so what the
                // generator writes is what the validator reads and what the
                // server receives — the round trip that used to be hidden
                // behind percent-encoding on both sides
                // (openapi-contract#66).
                '/headers' => ['get' => [
                    'operationId' => 'headers.get',
                    'parameters' => [
                        ['name' => 'X-Trace', 'in' => 'header', 'required' => true,
                            'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8]],
                        ['name' => 'X-Tags', 'in' => 'header', 'style' => 'simple', 'explode' => false,
                            'schema' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4]]],
                        ['name' => 'X-Filter', 'in' => 'header', 'style' => 'simple', 'explode' => true,
                            'schema' => ['type' => 'object', 'maxProperties' => 2, 'additionalProperties' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                // OAS 3.1 spells the absent branch as a `null` member of a type
                // union. A parameter travels as text and has no representation
                // for it, the same way it has none for 3.0 `nullable`.
                // Pagination and filtering the way they are usually declared:
                // every constrained parameter optional, one per value
                // category. Each category used to skip a parameter that was
                // not `required`, so a document shaped like this had no
                // constructible negative case at all (#93).
                '/pages' => ['get' => [
                    'operationId' => 'pages.get',
                    'parameters' => [
                        ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20]],
                        ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc']]],
                        ['name' => 'v', 'in' => 'query', 'schema' => ['type' => 'string', 'const' => 'v1']],
                        ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 6]],
                        ['name' => 'since', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date']],
                        ['name' => 'code', 'in' => 'query', 'schema' => ['type' => 'string', 'pattern' => '^[a-z]{2,4}$']],
                    ],
                    'responses' => ['204' => []],
                ]],
                // The body-side twin of `pages.get`: one constrained
                // top-level property per value category. No body property
                // constraint had a negative case before #94 — only the body
                // as a whole did (media type, syntax, an extra property).
                '/profiles' => ['post' => [
                    'operationId' => 'profiles.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['email', 'token'],
                        'additionalProperties' => false,
                        'properties' => [
                            'count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9],
                            'kind' => ['type' => 'string', 'enum' => ['person', 'bot']],
                            'version' => ['type' => 'string', 'const' => 'v1'],
                            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8],
                            'email' => ['type' => 'string', 'format' => 'email'],
                            'token' => ['type' => 'string', 'pattern' => '^[0-9a-f]{8}$'],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A header enum member is read as the wire reads it: an
                // interior space and obs-text (a UTF-8 member) are field
                // values, and the reader strips only the whitespace at the
                // ends (#123, #129).
                '/labels' => ['get' => [
                    'operationId' => 'labels.get',
                    'parameters' => [
                        ['name' => 'X-City', 'in' => 'header', 'required' => true,
                            'schema' => ['type' => 'string', 'enum' => ['New York', 'žluť', 'plain']]],
                        ['name' => 'X-Kinds', 'in' => 'header', 'style' => 'simple', 'explode' => false,
                            'schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 2, 'items' => ['type' => 'string', 'enum' => ['big apple', 'a,b', 'c']]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                '/pattern-labels' => ['post' => [
                    'operationId' => 'patternLabels.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'minProperties' => 1,
                        'maxProperties' => 4,
                        'patternProperties' => ['^x-[a-z]+$' => ['type' => 'integer', 'minimum' => 1]],
                        'propertyNames' => ['pattern' => '^x-'],
                        'additionalProperties' => false,
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // Twelve optionals under `maxProperties: 1`: the cardinality
                // is met by construction, not by filtering independent
                // presence choices until three runs in four exhaust (#123).
                '/sparse' => ['post' => [
                    'operationId' => 'sparse.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'minProperties' => 1,
                        'maxProperties' => 1,
                        'additionalProperties' => false,
                        'properties' => array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l'], ['type' => 'integer']),
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // Every integer is also a number: a value is valid for the
                // union only when exactly one branch admits it (#121) — and
                // whether the number branch admits an integer is the
                // contract's verdict, not a copy of it: `0.7` over a wide
                // integer branch is where the copy disagreed (#132).
                '/amounts' => ['post' => [
                    'operationId' => 'amounts.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['amount', 'step'],
                        'properties' => [
                            'amount' => ['oneOf' => [['type' => 'integer', 'minimum' => -9, 'maximum' => 9], ['type' => 'number', 'minimum' => 0, 'maximum' => 9, 'multipleOf' => 0.5]]],
                            'step' => ['oneOf' => [['type' => 'integer', 'minimum' => -100000, 'maximum' => 100000], ['type' => 'number', 'minimum' => 0, 'maximum' => 100000, 'multipleOf' => 0.7]]],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A nested exploded form object is written as flat pairs, so
                // its wire form carries only the members the document
                // declares (#120).
                '/settings' => ['post' => [
                    'operationId' => 'settings.create',
                    'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => [
                        'type' => 'object',
                        'required' => ['theme'],
                        'additionalProperties' => false,
                        'properties' => [
                            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4],
                            'theme' => ['type' => 'object', 'minProperties' => 1, 'properties' => ['mode' => ['type' => 'string', 'enum' => ['dark', 'light']], 'size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3]]],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A float goes on the wire as the shortest decimal that reads
                // back as the same double, and a decimal multiple as the
                // decimal it means — which the contract judges it by since
                // 0.12.1, whatever extension the machine has loaded (#117,
                // openapi-contract#151); `+` stays encoded under allowReserved
                // (#119).
                '/precise' => ['get' => [
                    'operationId' => 'precise.get',
                    'parameters' => [
                        ['name' => 'v', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'number', 'minimum' => 0.123456789012345, 'maximum' => 0.1234567890123456]],
                        ['name' => 'step', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'number', 'multipleOf' => 0.1, 'minimum' => 0, 'maximum' => 1000]],
                        ['name' => 'big', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 123456789012345678, 'maximum' => 123456789012345680]],
                        ['name' => 'expr', 'in' => 'query', 'required' => true, 'allowReserved' => true, 'schema' => ['type' => 'string', 'enum' => ['a+b', 'c d', 'e&f', 'g/h']]],
                    ],
                    'responses' => ['204' => []],
                ]],
                '/unions/{id}' => ['get' => [
                    'operationId' => 'unions.get',
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => ['string', 'null'], 'maxLength' => 6]],
                        ['name' => 'freeform', 'in' => 'query', 'required' => true, 'style' => 'form', 'explode' => true,
                            'schema' => ['type' => ['object', 'null'], 'maxProperties' => 2]],
                        ['name' => 'list', 'in' => 'query', 'schema' => ['type' => ['array', 'null'], 'maxItems' => 2, 'items' => ['type' => 'string', 'maxLength' => 4]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                // A schema that refers to itself: the contract compiles it to
                // `$defs` plus a local `$ref` for the reference back, and the
                // generator unfolds it a bounded number of levels — the leaf
                // leaves `children` empty and `parent` out. `id` is readOnly
                // at every depth.
                '/tree' => ['post' => [
                    'operationId' => 'tree.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Node']]]],
                    'responses' => ['201' => ['description' => 'created', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Node']]]]],
                ]],
                // A conditional `required`: an expedited shipment must name a
                // carrier, and a standard one must not (#157). Both branches
                // are reachable, so the generator builds for both rather than
                // filtering the ones it cannot reach.
                '/shipments' => ['post' => [
                    'operationId' => 'shipments.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['kind'],
                        'additionalProperties' => false,
                        'properties' => [
                            'kind' => ['type' => 'string', 'enum' => ['standard', 'expedited']],
                            'weightKg' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                            'carrierCode' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 8],
                        ],
                        'if' => ['properties' => ['kind' => ['const' => 'expedited']]],
                        'then' => ['required' => ['carrierCode', 'weightKg']],
                        'else' => ['required' => ['weightKg']],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // The shapes below come from real documents, each one a
                // generation defect the 2026-11-20 review found (#152).
                //
                // Components composed by `allOf`, each carrying its own
                // `description`: annotations are not constraints, so two
                // that differ do not make the conjunction unmergeable (#153).
                // A 3.1 `$ref` beside an assertion is compiled by the contract
                // into `allOf` plus the target's hoisted `type` and
                // `description` — its own shape, which has to generate too.
                '/composed' => ['post' => [
                    'operationId' => 'composed.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'allOf' => [
                            ['$ref' => '#/components/schemas/Named'],
                            ['$ref' => '#/components/schemas/Tagged'],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                '/codes' => ['post' => [
                    'operationId' => 'codes.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['code'],
                        'properties' => ['code' => ['$ref' => '#/components/schemas/Code', 'maxLength' => 4]],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A nullable object spelled as a 3.1 union: an empty object
                // under `anyOf`/`oneOf` is still an object on the wire (#154).
                '/nullable-objects' => ['post' => [
                    'operationId' => 'nullableObjects.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['any'],
                        'properties' => [
                            'any' => ['anyOf' => [['type' => 'object', 'properties' => ['k' => ['type' => 'string', 'maxLength' => 3]]], ['type' => 'null']]],
                            'one' => ['oneOf' => [['type' => 'object', 'properties' => ['k' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9]]], ['type' => 'null']]],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A bound declared on one side only, past the default window
                // of ±1000 the other side is taken from (#155).
                '/years' => ['post' => [
                    'operationId' => 'years.create',
                    'parameters' => [['name' => 'since', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1900]]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['year', 'ratio', 'depth'],
                        'additionalProperties' => false,
                        'properties' => [
                            'year' => ['type' => 'integer', 'minimum' => 1900],
                            'ratio' => ['type' => 'number', 'minimum' => 2000.5],
                            'depth' => ['type' => 'integer', 'maximum' => -5000],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A property described and nothing else admits any value;
                // an enum is still bound by the keywords beside it (#160).
                '/annotated' => ['post' => [
                    'operationId' => 'annotated.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['meta', 'level'],
                        'additionalProperties' => false,
                        'properties' => [
                            'meta' => ['description' => 'free-form'],
                            'level' => ['type' => 'integer', 'maximum' => 5, 'enum' => [1, 3, 100]],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A required part header is checked against its schema, so
                // its value has to satisfy it (#157).
                '/parts' => ['post' => [
                    'operationId' => 'parts.create',
                    'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['note'],
                            'additionalProperties' => false,
                            'properties' => ['note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
                        ],
                        'encoding' => ['note' => ['headers' => ['X-Revision' => ['required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]]]]],
                    ]]],
                    'responses' => ['204' => []],
                ]],
                // OAS 3.1 spells an exclusive bound as a number of its own
                // (#166): `price > 0` from a real document, an integer above
                // a fraction, and a bound tighter than the inclusive one.
                '/prices' => ['post' => [
                    'operationId' => 'prices.create',
                    'parameters' => [['name' => 'limit', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'exclusiveMinimum' => 0, 'exclusiveMaximum' => 10]]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['price', 'quantity'],
                        'additionalProperties' => false,
                        'properties' => [
                            'price' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 1000],
                            'quantity' => ['type' => 'integer', 'exclusiveMinimum' => 0.5, 'maximum' => 5],
                            'discount' => ['type' => 'number', 'minimum' => 0, 'maximum' => 50, 'exclusiveMaximum' => 1],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A declared minimum above the generation budget raises it
                // instead of refusing the operation (#169).
                '/batches' => ['post' => [
                    'operationId' => 'batches.create',
                    'parameters' => [['name' => 'ref', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 66, 'maxLength' => 80]]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['note', 'ids', 'flags'],
                        'additionalProperties' => false,
                        'properties' => [
                            'note' => ['type' => 'string', 'minLength' => 70],
                            'ids' => ['type' => 'array', 'minItems' => 18, 'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9]],
                            'flags' => ['type' => 'object', 'minProperties' => 17, 'additionalProperties' => ['type' => 'boolean']],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // The four formats the contract validates and the generator
                // used to refuse (#168), on every wire they can travel.
                '/hosts/{name}' => ['post' => [
                    'operationId' => 'hosts.create',
                    'parameters' => [
                        ['name' => 'name', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'hostname']],
                        ['name' => 'address', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'ipv6']],
                        ['name' => 'X-At', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'time']],
                        ['name' => 'ttl', 'in' => 'cookie', 'schema' => ['type' => 'string', 'format' => 'duration']],
                    ],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['host', 'address', 'opens', 'period'],
                        'additionalProperties' => false,
                        'properties' => [
                            'host' => ['type' => 'string', 'format' => 'hostname'],
                            'address' => ['type' => 'string', 'format' => 'ipv6'],
                            'opens' => ['type' => 'string', 'format' => 'time'],
                            'period' => ['type' => 'string', 'format' => 'duration'],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // Bodies sent as they are (#170): a string schema under
                // `text/plain`, and an opaque optional octet stream.
                '/notes' => ['post' => [
                    'operationId' => 'notes.create',
                    'requestBody' => ['required' => true, 'content' => ['text/plain' => ['schema' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 20]]]],
                    'responses' => ['204' => []],
                ]],
                '/blobs' => ['put' => [
                    'operationId' => 'blobs.put',
                    'requestBody' => ['content' => ['application/octet-stream' => ['schema' => ['type' => 'string', 'format' => 'binary']]]],
                    'responses' => ['204' => []],
                ]],
                // Formats the contract reads as annotations (#168): a plain
                // string on every wire, beside a `pattern` too.
                '/contacts/{phone}' => ['post' => [
                    'operationId' => 'contacts.create',
                    'parameters' => [
                        ['name' => 'phone', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'phone']],
                        ['name' => 'sku', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'x-sku', 'pattern' => '^[A-Z]{2}-[0-9]{3}$']],
                        ['name' => 'X-Token', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'byte', 'maxLength' => 12]],
                        ['name' => 'locale', 'in' => 'cookie', 'schema' => ['type' => 'string', 'format' => 'x-locale']],
                    ],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['phone', 'avatar'],
                        'additionalProperties' => false,
                        'properties' => [
                            'phone' => ['type' => 'string', 'format' => 'phone', 'pattern' => '^\\+[0-9]{6,12}$'],
                            'avatar' => ['type' => 'string', 'format' => 'byte'],
                            'notes' => ['type' => 'string', 'format' => 'binary', 'maxLength' => 10],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A body sent as it is beside a JSON one (#170): both are drawn.
                '/memos' => ['post' => [
                    'operationId' => 'memos.create',
                    'requestBody' => ['required' => true, 'content' => [
                        'application/json' => ['schema' => [
                            'type' => 'object', 'required' => ['text'], 'additionalProperties' => false,
                            'properties' => ['text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 12]],
                        ]],
                        'text/plain' => ['schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 12]],
                    ]],
                    'responses' => ['204' => []],
                ]],
                // `oneOf` over objects told apart by a required `const`
                // property, through component references as real documents
                // write it (#167).
                '/animals' => ['post' => [
                    'operationId' => 'animals.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // `deepObject` past an object of scalars: a list, a union of
                // a range and a bare value, and nesting, as Stripe writes
                // them in a query string and in a form.
                '/charges' => ['get' => [
                    'operationId' => 'charges.list',
                    'parameters' => [
                        ['name' => 'expand', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 5], 'maxItems' => 3]],
                        ['name' => 'created', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => ['anyOf' => [
                            ['type' => 'object', 'additionalProperties' => false, 'properties' => ['gt' => ['type' => 'integer', 'minimum' => 0], 'lte' => ['type' => 'integer', 'minimum' => 0]]],
                            ['type' => 'integer', 'minimum' => 0],
                        ]]],
                        ['name' => 'filter', 'in' => 'query', 'required' => true, 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object', 'required' => ['owner'], 'additionalProperties' => false, 'properties' => [
                            'owner' => ['type' => 'object', 'required' => ['id'], 'additionalProperties' => false, 'properties' => ['id' => ['type' => ['integer', 'string'], 'minimum' => 1, 'maxLength' => 4]]],
                            'flags' => ['type' => 'array', 'items' => ['type' => 'boolean'], 'maxItems' => 2],
                        ]]],
                    ],
                    'responses' => ['204' => []],
                ], 'post' => [
                    'operationId' => 'charges.create',
                    'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => [
                        'schema' => ['type' => 'object', 'required' => ['amount', 'items'], 'additionalProperties' => false, 'properties' => [
                            'amount' => ['type' => 'integer', 'minimum' => 1],
                            'items' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'object', 'required' => ['price'], 'additionalProperties' => false, 'properties' => [
                                'price' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5],
                                'quantity' => ['type' => 'integer', 'minimum' => 1],
                            ]]],
                            'metadata' => ['anyOf' => [['type' => 'object', 'additionalProperties' => ['type' => 'string', 'maxLength' => 5]], ['type' => 'string', 'enum' => ['']]]],
                            'origin' => ['$ref' => '#/components/schemas/Node'],
                        ]],
                        'encoding' => [
                            'items' => ['style' => 'deepObject', 'explode' => true],
                            'metadata' => ['style' => 'deepObject', 'explode' => true],
                            'origin' => ['style' => 'deepObject', 'explode' => true],
                        ],
                    ]]],
                    'responses' => ['204' => []],
                ]],
                // An optional value as FastAPI writes it: a union with `null`.
                '/labels/search' => ['get' => [
                    'operationId' => 'labels.search',
                    'parameters' => [
                        ['name' => 'id', 'in' => 'query', 'schema' => ['title' => 'Id', 'anyOf' => [['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 3], ['type' => 'null']]]],
                        ['name' => 'limit', 'in' => 'query', 'schema' => ['anyOf' => [['type' => 'integer', 'minimum' => 1, 'maximum' => 9], ['type' => 'null']]]],
                        ['name' => 'X-Tags', 'in' => 'header', 'schema' => ['anyOf' => [['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5], 'minItems' => 1, 'maxItems' => 3], ['type' => 'null']]]],
                    ],
                    'responses' => ['204' => []],
                ]],
                // A form that may be left out: only a misuse has to send it.
                '/preferences' => ['patch' => [
                    'operationId' => 'preferences.update',
                    'requestBody' => ['content' => ['application/x-www-form-urlencoded' => ['schema' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'locale' => ['type' => 'string', 'enum' => ['en', 'ru']],
                            'size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9],
                            'nick' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 5],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A union beside other assertions, and `oneOf` branches apart by what they require.
                '/parties' => ['post' => [
                    'operationId' => 'parties.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['contact', 'role'],
                        'properties' => [
                            'contact' => [
                                'type' => 'object',
                                'properties' => ['email' => ['type' => 'string', 'maxLength' => 5], 'phone' => ['type' => 'string', 'maxLength' => 5]],
                                'additionalProperties' => false,
                                'anyOf' => [['required' => ['email']], ['required' => ['phone']]],
                            ],
                            'role' => ['oneOf' => [
                                ['type' => 'object', 'required' => ['login'], 'properties' => ['login' => ['type' => 'string', 'maxLength' => 5], 'id' => ['type' => 'integer']]],
                                ['type' => 'object', 'required' => ['slug'], 'properties' => ['slug' => ['type' => 'string', 'maxLength' => 5], 'login' => ['type' => 'string', 'maxLength' => 5]]],
                            ]],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
            ],
            'components' => ['schemas' => ['Cat' => [
                'type' => 'object',
                'required' => ['kind', 'lives'],
                'additionalProperties' => false,
                'properties' => ['kind' => ['type' => 'string', 'const' => 'cat'], 'lives' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]],
            ], 'Dog' => [
                'type' => 'object',
                'required' => ['kind'],
                'additionalProperties' => false,
                'properties' => ['kind' => ['type' => 'string', 'const' => 'dog'], 'good' => ['type' => 'boolean']],
            ], 'Named' => [
                'type' => 'object',
                'description' => 'Has a name',
                'required' => ['name'],
                'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6]],
            ], 'Tagged' => [
                'type' => 'object',
                'description' => 'Has tags',
                'properties' => ['tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string', 'maxLength' => 3]]],
            ], 'Code' => [
                'type' => 'string',
                'description' => 'A short code',
                'minLength' => 1,
            ], 'Node' => [
                'type' => 'object',
                'required' => ['id', 'name'],
                'additionalProperties' => false,
                'properties' => [
                    'id' => ['type' => 'integer', 'readOnly' => true],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4],
                    'parent' => ['$ref' => '#/components/schemas/Node'],
                    'children' => ['type' => 'array', 'maxItems' => 2, 'items' => ['$ref' => '#/components/schemas/Node']],
                ],
            ]]],
        ];
    }

    /**
     * OpenAPI 3.0 spelling of nullability, which a parameter cannot carry.
     */
    public static function legacy(): Contract
    {
        return Contract::fromArray(self::legacyDocument());
    }

    /** @return array<string, mixed> */
    public static function legacyDocument(): array
    {
        return [
            'openapi' => '3.0.3',
            'paths' => ['/notes' => ['put' => [
                'operationId' => 'notes.put',
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['owner', 'note'],
                    'additionalProperties' => false,
                    'properties' => [
                        'owner' => ['nullable' => true, 'anyOf' => [['type' => 'string', 'maxLength' => 4], ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]]],
                        'note' => ['oneOf' => [['type' => 'string', 'nullable' => true, 'maxLength' => 4], ['type' => 'integer', 'nullable' => true]]],
                    ],
                ]]]],
                'responses' => ['204' => []],
            ]], '/search/{scope}' => ['get' => [
                'operationId' => 'search.get',
                'parameters' => [
                    ['name' => 'scope', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'nullable' => true, 'enum' => ['all', 'mine', null]]],
                    ['name' => 'limit', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'maximum' => 5]],
                    ['name' => 'cursor', 'in' => 'query', 'schema' => ['type' => 'string', 'nullable' => true, 'maxLength' => 4]],
                    ['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'schema' => ['type' => 'object', 'properties' => ['age' => ['type' => 'integer', 'nullable' => true, 'minimum' => 0]]]],
                ],
                'responses' => ['204' => []],
            ]],
                '/narrowed' => ['post' => [
                    'operationId' => 'narrowed.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['allOf' => [
                        ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'nullable' => true, 'maxLength' => 6]]],
                        ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'minLength' => 1]]],
                    ]]]]],
                    'responses' => ['204' => []],
                ]],
                // A boolean `additionalProperties` is a schema in 3.1 and an
                // OAS 3.0 Schema Object keyword too, but the 3.0 normalization
                // path used to reject it — a document every generator writes
                // was unusable on the older version.
                '/bounded' => ['post' => [
                    'operationId' => 'bounded.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['name'],
                        'additionalProperties' => false,
                        'properties' => ['name' => ['type' => 'string', 'nullable' => true, 'minLength' => 1, 'maxLength' => 6]],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // The OAS 3.0 spelling of a nullable reference: `nullable`
                // beside an `allOf` of one `$ref`, whose target carries a
                // `description` (#153).
                '/owners' => ['post' => [
                    'operationId' => 'owners.create',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['owner'],
                        'properties' => ['owner' => ['nullable' => true, 'allOf' => [['$ref' => '#/components/schemas/Owner']]]],
                    ]]]],
                    'responses' => ['204' => []],
                ]]],
            'components' => ['schemas' => ['Owner' => [
                'type' => 'object',
                'description' => 'An owner',
                'required' => ['name'],
                'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4]],
            ]]],
        ];
    }

    /** What OAS 3.2 added to a request. */
    public static function modern(): Contract
    {
        return Contract::fromArray(self::modernDocument());
    }

    /** @return array<string, mixed> */
    public static function modernDocument(): array
    {
        return [
            'openapi' => '3.2.0',
            'info' => ['title' => 'zoo 3.2', 'version' => '1'],
            'paths' => [
                // The whole query string as one form.
                '/reports' => ['get' => [
                    'operationId' => 'reports.get',
                    'parameters' => [['name' => 'criteria', 'in' => 'querystring', 'required' => true, 'content' => ['application/x-www-form-urlencoded' => [
                        'schema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                            'kind' => ['type' => 'string', 'enum' => ['daily', 'week+end']],
                            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                            'title' => ['type' => 'string', 'maxLength' => 6],
                            'tags' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 4], 'maxItems' => 3],
                            'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 3],
                        ]],
                        'encoding' => ['ids' => ['style' => 'form', 'explode' => false]],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // A JSON query string that may be absent, on the method 3.2
                // gave a field of its own.
                '/filters' => ['query' => [
                    'operationId' => 'filters.query',
                    'parameters' => [['name' => 'filter', 'in' => 'querystring', 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['state'],
                        'additionalProperties' => false,
                        'properties' => [
                            'state' => ['type' => 'string', 'enum' => ['open', 'closed']],
                            'depth' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9],
                            'note' => ['type' => ['string', 'null'], 'maxLength' => 5],
                            'range' => ['type' => 'object', 'properties' => ['from' => ['type' => 'number']]],
                        ],
                    ]]]]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['q'], 'properties' => ['q' => ['type' => 'string', 'maxLength' => 5]]]]]],
                    'responses' => ['204' => []],
                ]],
                // The same, with a member of the form in brackets.
                '/audits' => ['get' => [
                    'operationId' => 'audits.get',
                    'parameters' => [['name' => 'criteria', 'in' => 'querystring', 'required' => true, 'content' => ['application/x-www-form-urlencoded' => [
                        'schema' => ['type' => 'object', 'required' => ['where'], 'additionalProperties' => false, 'properties' => [
                            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                            'where' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                                'ids' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'maxItems' => 2],
                                'actor' => ['type' => 'object', 'required' => ['name'], 'additionalProperties' => false, 'properties' => ['name' => ['type' => 'string', 'maxLength' => 5]]],
                            ]],
                        ]],
                        'encoding' => ['where' => ['style' => 'deepObject', 'explode' => true]],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // Text as the whole query string.
                '/lookups' => ['get' => [
                    'operationId' => 'lookups.get',
                    'parameters' => [['name' => 'expression', 'in' => 'querystring', 'required' => true, 'content' => ['text/plain' => ['schema' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 8]]]]],
                    'responses' => ['204' => []],
                ]],
                // `style: cookie` escapes nothing; `form` beside it does, and
                // the pairs of both are joined with `; `.
                '/sessions' => ['get' => [
                    'operationId' => 'sessions.get',
                    'parameters' => [
                        ['name' => 'sid', 'in' => 'cookie', 'required' => true, 'style' => 'cookie', 'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 12]],
                        ['name' => 'scope', 'in' => 'cookie', 'style' => 'cookie', 'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 4], 'maxItems' => 3]],
                        ['name' => 'theme', 'in' => 'cookie', 'style' => 'cookie', 'schema' => ['type' => 'string', 'enum' => ['50%25', 'dark']]],
                        ['name' => 'seen', 'in' => 'cookie', 'style' => 'form', 'schema' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9], 'maxItems' => 3]],
                    ],
                    'responses' => ['204' => []],
                ]],
                '/documents/{id}' => ['additionalOperations' => ['COPY' => [
                    'operationId' => 'documents.copy',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'maxLength' => 5]]]]]],
                    'responses' => ['204' => []],
                ]]],
                // A sequence read item by item: `schema` bounds the list,
                // `itemSchema` describes an item.
                '/imports' => ['post' => [
                    'operationId' => 'imports.create',
                    'requestBody' => ['required' => true, 'content' => ['application/jsonl' => [
                        'schema' => ['type' => 'array', 'maxItems' => 4],
                        'itemSchema' => ['type' => 'object', 'required' => ['sku'], 'additionalProperties' => false, 'properties' => [
                            'sku' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5],
                            'stock' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 50],
                            'meta' => ['type' => 'object', 'properties' => ['note' => ['type' => ['string', 'null'], 'maxLength' => 5]]],
                        ]],
                    ]]],
                    'responses' => ['204' => []],
                ]],
                // Texts between record separators, or lines with an array
                // schema whose first item has one of its own.
                '/sequences' => ['post' => [
                    'operationId' => 'sequences.create',
                    'requestBody' => ['required' => true, 'content' => [
                        'application/json-seq' => ['itemSchema' => ['type' => ['number', 'boolean', 'string', 'null'], 'maxLength' => 4]],
                        'application/x-ndjson' => ['schema' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'prefixItems' => [['type' => 'string', 'enum' => ['v1', 'v2']]], 'items' => ['type' => 'integer']]],
                    ]],
                    'responses' => ['204' => []],
                ]],
                '/signals' => ['post' => [
                    'operationId' => 'signals.create',
                    'requestBody' => ['required' => true, 'content' => ['text/event-stream' => ['itemSchema' => [
                        'type' => 'object',
                        'required' => ['event'],
                        'properties' => [
                            'event' => ['type' => 'string', 'enum' => ['created', 'deleted']],
                            'data' => ['type' => 'string', 'maxLength' => 12],
                            'id' => ['type' => 'string', 'pattern' => '^[a-f0-9]{4}$'],
                            'retry' => ['type' => 'integer', 'minimum' => 100, 'maximum' => 5000],
                        ],
                    ]]]],
                    'responses' => ['204' => []],
                ]],
                // Parts by position: a manifest, a caption, then images.
                '/bundles' => ['post' => [
                    'operationId' => 'bundles.create',
                    'requestBody' => ['required' => true, 'content' => ['multipart/mixed' => [
                        'schema' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 4, 'prefixItems' => [
                            ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer'], 'tags' => ['type' => 'object']]],
                            ['type' => 'integer', 'minimum' => 1, 'maximum' => 9],
                        ], 'items' => []],
                        'prefixEncoding' => [['contentType' => 'application/json'], ['contentType' => 'text/plain', 'headers' => ['X-Unit' => ['required' => true, 'schema' => ['type' => 'string', 'enum' => ['px', 'pt']]]]]],
                        'itemEncoding' => ['contentType' => 'image/png, image/jpeg'],
                    ]]],
                    'responses' => ['204' => []],
                ]],
            ],
        ];
    }

    /**
     * The suite that declares the operation, so callers do not repeat the
     * split by version.
     */
    public static function suiteFor(string $key): ContractSuite
    {
        return match (true) {
            in_array($key, self::LEGACY_OPERATIONS, strict: true) => self::legacySuite(),
            in_array($key, self::MODERN_OPERATIONS, strict: true) => self::modernSuite(),
            default => self::suite(),
        };
    }

    public static function suite(): ContractSuite
    {
        $factory = new Psr17Factory();

        // Derived from VALID_OPERATIONS rather than repeated: a zoo operation
        // added to one list and not the other is selected nowhere, and the
        // property that exercises it aborts before it can say why.
        return ContractSuite::fromContract(self::contract(), $factory, $factory)
            ->operations(array_values(array_diff(self::VALID_OPERATIONS, self::LEGACY_OPERATIONS, self::MODERN_OPERATIONS)))
            ->allowUnsafeOperations()
            ->transport(self::transport());
    }

    public static function legacySuite(): ContractSuite
    {
        $factory = new Psr17Factory();

        return ContractSuite::fromContract(self::legacy(), $factory, $factory)
            ->operations(self::LEGACY_OPERATIONS)
            ->allowUnsafeOperations()
            ->transport(self::transport());
    }

    public static function modernSuite(): ContractSuite
    {
        $factory = new Psr17Factory();

        return ContractSuite::fromContract(self::modern(), $factory, $factory)
            ->operations(self::MODERN_OPERATIONS)
            ->allowUnsafeOperations()
            ->transport(self::transport());
    }

    /**
     * Answers every zoo operation with a response its document declares.
     */
    public static function transport(): CallableTransport
    {
        return new CallableTransport(static function (RequestInterface $request): ResponseInterface {
            $path = $request->getUri()->getPath();

            return match (true) {
                str_starts_with($path, '/strings/') => new Response(200, ['Content-Type' => 'application/json'], '{}'),
                $path === '/users' => new Response(201, ['Content-Type' => 'application/json'], '{"id":1,"name":"Ann","profile":{"slug":"ann","createdAt":"2024-01-01T00:00:00Z"}}'),
                $path === '/tree' => new Response(201, ['Content-Type' => 'application/json'], '{"id":1,"name":"root","children":[{"id":2,"name":"leaf","children":[]}]}'),
                $path === '/health' => new Response(200, ['Content-Type' => 'text/plain'], 'ok'),
                $path === '/version' => new Response(200, ['Content-Type' => 'text/plain; charset=utf-8'], 'v1'),
                str_starts_with($path, '/files/') => new Response(200, ['Content-Type' => 'application/octet-stream'], "\x00\x01"),
                default => new Response(204),
            };
        });
    }

    /**
     * One fixed-seed valid case per zoo operation, tagged with its key.
     *
     * @return array<string, array{key: string, case: array<string, mixed>}>
     */
    public static function taggedExamples(): array
    {
        $examples = [];
        foreach (self::VALID_OPERATIONS as $key) {
            $cases = self::suiteFor($key)->validCases($key);
            $examples[$key] = ['key' => $key, 'case' => $cases->generate(new Random(7))->value];
        }

        return $examples;
    }

    /**
     * A valid case of one of the zoo operations, tagged with its key.
     *
     * @return array<string, ArbitraryInterface>
     */
    public static function taggedCase(): array
    {
        return ['tagged' => Gen::flatMap(Gen::elements(self::VALID_OPERATIONS), static function (mixed $key): ArbitraryInterface {
            \assert(is_string($key));

            return Gen::map(self::suiteFor($key)->validCases($key), static fn(array $case): array => ['key' => $key, 'case' => $case]);
        })];
    }
}
