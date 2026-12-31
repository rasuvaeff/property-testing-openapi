# property-testing-openapi

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/property-testing-openapi/v)](https://packagist.org/packages/rasuvaeff/property-testing-openapi)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/property-testing-openapi/downloads)](https://packagist.org/packages/rasuvaeff/property-testing-openapi)
[![Build](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/static-analysis.yml)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)

[Русская версия](README.ru.md)

Data-only OpenAPI request-case generators and PSR-7 materialization for
`rasuvaeff/property-testing-core` and `rasuvaeff/openapi-contract`.

The current pre-release slice generates valid scalar, array, and object values
from the documented JSON Schema subset, materializes OpenAPI 3 parameter styles
and JSON, form-urlencoded, or multipart request bodies, then lets the contract validator check the request
before it reaches a transport.

> Using an AI coding assistant? [llms.txt](llms.txt) is a compact,
> self-contained API reference for this package.

## Requirements

- PHP 8.3 – 8.6
- `ext-mbstring`
- `rasuvaeff/openapi-contract` ^0.23 and `rasuvaeff/property-testing-core` ^1.0
- `psr/http-message`, `psr/http-factory` and `psr/http-server-handler`
  implementations — a PSR-17 factory materializes requests, and `ContractSuite`
  drives a PSR-15 handler in process
- `ext-redis` or `predis/predis` only for a shared `PROPERTY_DB=redis://…`
  regression corpus (suggested, not required)

## Install

```bash
composer require --dev rasuvaeff/property-testing-openapi
```

The package needs a PSR-17 implementation; the examples use
`nyholm/psr7` (`composer require --dev nyholm/psr7`) and its
`Psr17Factory`, any other works the same.

## Quick Start

A document, the application's PSR-15 handler and one PHPUnit test:

```bash
composer require --dev rasuvaeff/property-testing-openapi phpunit/phpunit nyholm/psr7
```

`openapi.json`:

```json
{
    "openapi": "3.1.0",
    "info": {"title": "Pets", "version": "1.0.0"},
    "paths": {
        "/pets/{id}": {
            "get": {
                "operationId": "pets.get",
                "parameters": [
                    {"name": "id", "in": "path", "required": true, "schema": {"type": "integer", "minimum": 1}}
                ],
                "responses": {
                    "200": {
                        "description": "A pet",
                        "content": {"application/json": {"schema": {
                            "type": "object",
                            "required": ["id", "name"],
                            "properties": {"id": {"type": "integer"}, "name": {"type": "string"}}
                        }}}
                    },
                    "400": {"description": "Not a pet id"}
                }
            }
        }
    }
}
```

`tests/ApiContractTest.php`:

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\OpenApiOperations;
use Rasuvaeff\PropertyTesting\OpenApi\OperationProperty;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;

final class ApiContractTest extends TestCase
{
    #[DataProvider('operations')]
    #[DoesNotPerformAssertions]
    public function testOperationConforms(string $operationKey): void
    {
        OperationProperty::check(self::suite(), $operationKey, runs: 100);
    }

    /** @return iterable<string, array{string}> */
    public static function operations(): iterable
    {
        return OpenApiOperations::keys(self::suite());
    }

    private static function suite(): ContractSuite
    {
        // Your application: any PSR-15 request handler.
        $application = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $id = basename($request->getUri()->getPath());
                if (preg_match('/^[1-9][0-9]*\z/', $id) !== 1) {
                    return new Response(400);
                }

                return new Response(200, ['Content-Type' => 'application/json'], '{"id":' . $id . ',"name":"Rex"}');
            }
        };
        $psr17 = new Psr17Factory();

        return ContractSuite::fromContract(Contract::fromFile(__DIR__ . '/../openapi.json'), $psr17, $psr17)
            ->allSafeOperations()
            ->transport(new Psr15Transport($application, $psr17));
    }
}
```

```bash
vendor/bin/phpunit tests
```

Every safe operation of the document becomes a test of 100 generated requests:
valid ones must get a documented response, and invalid ones must not end in a
server error. Answer `"name":null` instead of `"Rex"` and the test fails with
the smallest request that shows it, the violated schema keyword and a `curl`
command. `POST` and the other unsafe methods need `allowUnsafeOperations()`.

An operation the generator cannot build requests for is refused with the
reason; `generationCoverage()` lists every such operation before the run
([Generation coverage](#generation-coverage)).

## Generate And Materialize

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\Random;

$contract = Contract::fromArray($document);
$operation = $contract->operation('pets.get');
$case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(42))->value;
$request = (new RequestMaterializer(new Psr17Factory(), new Psr17Factory()))->materialize($operation, $case);

$contract->validateRequest($request)->assertValid();
```

A case (`CaseData`, declared once on `ContractSuite` as a psalm type and
imported everywhere else) is an associative JSON-compatible array with
`operationKey`, independent `path`, `query`, `headers`, `cookies` maps, a
`body` (or `null`) and `misuse` (`null` for a valid case). Every `@api` entry
point that takes a case — `checkValid()`, `checkNegative()`, `reproduce()`,
`redact()`, `RequestMaterializer::materialize()` — refuses one that lacks a
key with `InvalidCase` naming it. Form bodies keep
logical values; multipart bodies keep deterministic boundaries and data-only
parts, with binary payloads represented as base64. Multipart parts are scalar
or binary only — nested objects and arrays fail closed as
`UnsupportedGeneration` — and travel with the OAS default content type of the
item schema unless the Encoding Object names one. A part declared under a
JSON media type carries the JSON encoding of its value; `text/*` and
`application/octet-stream` parts carry it verbatim; any other part media type
fails closed. A header the Encoding Object requires on a part carries its
`example`, its `default` or the literal `x-openapi`, whichever its schema
admits first, and otherwise a value drawn from that schema; a required part
header no value of which can be generated fails closed. Required
parameters and request bodies are always present; optional parameters and JSON
bodies take both present and absent branches. It does not include security
credentials and can therefore be persisted by the property corpus.

### `deepObject`

A query parameter with `style: deepObject`, and a form property whose
`encoding` names that style, may hold lists, nested objects and unions, as the
Stripe document writes them:

| Value | On the wire |
|---|---|
| `['a', 'b']` | `expand[0]=a&expand[1]=b` |
| `['gt' => '5']` or `'5'` (a union) | `created[gt]=5` or `created=5` |
| `[['price' => 'p', 'quantity' => 2]]` | `items[0][price]=p&items[0][quantity]=2` |

In `query` every leaf is a string, at any depth; a form keeps its logical
values. Three things have no pair of their own and are not generated: an empty
list or object inside a value, a member whose name is empty or has a bracket in
it, and a string that would be read as a number or a boolean because the schema
allows both there. A multipart part in this style is refused.

### OpenAPI 3.2

- **`in: querystring`** — the whole query string as one value. It is generated
  like a request body of the media type its `content` declares: JSON, a form,
  or text under any other media type (a string schema). The case then carries one
  more key, `querystring: {name, mediaType, encoding: 'json'|'form'|'raw',
  value}`; it is absent when the operation declares no such parameter or the
  case leaves an optional one out. A value that is sent is never an empty
  query, which the contract reads as a missing parameter.
- **`style: cookie`** — name and value travel as they are. Plain strings are
  generated from the characters a cookie value may hold, without `%` and `+`,
  which PHP decodes in `$_COOKIE`. An enum member, a const or a pattern keeps
  its own characters and is refused only for a `;`, a control character or a
  space at either end.
- **`QUERY`** counts as a safe method; a method under `additionalOperations`
  does not and needs `allowUnsafeOperations()`.
- **`dataValue`** of an Example Object is read like `value`.
- **Sequences** — `application/jsonl`, `application/x-ndjson`,
  `application/ndjson`, `application/json-seq`, `*+json-seq` and
  `text/event-stream`, in requests and responses. The body of the case is
  `{mediaType, encoding: 'sequence', value}`, where `value` is the list of
  items; `schema` and `itemSchema` are both kept. A request has at least one
  item, because the contract reads an empty payload as no body; a response may
  be empty. An event always has `data`, and only `event`, `id` and `retry`
  beside it: other optional members are left out, a required one is refused. A
  body with only a string schema is raw text.
- **Multipart by position** — a `multipart/*` body other than
  `multipart/form-data` that has `itemSchema`, or an array schema, or
  `prefixEncoding`/`itemEncoding` without a schema. The body is
  `encoding: 'multipart'` with `positional: true`; a part is named by its
  position (`"0"`, `"1"`), is written without `Content-Disposition`, and always
  with a `Content-Type`.
- **`Set-Cookie`** with an array schema is sent one header line per value.

A sequence or a positional multipart body whose schema is refused is skipped
beside another media type and listed by `OperationCoverage`; it refuses the
operation only when it is all there is.

The value misuses (`type`, `enum`, `const`, `boundary`, `length`, `format`,
`pattern`) break the first item of a sequence when the request requires the
body and no JSON body is declared; `misuse.name` is the member of the item, or
`$` for the whole item. `json-syntax` is built for JSON sequences only. The
items after a `prefixItems`, positional parts, `additional-properties` and
`media-type` are not covered.

Query credentials cannot be combined with a `querystring` parameter: anything
appended to it becomes a part of its value, so `materialize()` throws
`UnsupportedGeneration`.

A header value is generated the way the validator reads it: as sent, with
the optional whitespace at either end stripped. Generated strings stay
inside printable ASCII without a space; an enum member or a const is judged
as a whole, so an interior space (`New York`) and obs-text (`žluť`) are kept
and a member with whitespace at an end, a control character or — in a list
or object header — a comma is dropped, and a header no member of which can
be sent is refused at compile time. A path or header `pattern` none of whose
strings survives the wire is refused at compile time too, and a query `+`
stays `%2B` under `allowReserved` (a raw plus is a space to every reader).
A `form`-style property with an exploded object schema is generated without
undeclared members, since its flat pairs can carry only the declared ones.

An empty array or object has no form-style wire form (RFC 6570 treats it as
undefined), so the materializer omits such a parameter or form property and
the generator produces required array/object parameters and required form
properties non-empty.

Object schemas honor `minProperties`, `maxProperties`, and boolean or
schema-valued `additionalProperties` within the generation budget.

The request target is built against the operation's first effective server
(operation > path > root precedence, server variables substituted with their
defaults by `openapi-contract`): a relative server such as `/api/v1` yields a
path-only URI that stays host-agnostic, an absolute server yields an absolute
URI (`https://api.example.com:8443/v2/pets/42`). `withBaseUri()` replaces the
declared server with an explicit `scheme://host[:port][/base]` or root-relative
`/base` for a consumer environment; the contract still decides whether the
result matches, so an absolute override that contradicts every declared server
fails validation with `request.server.mismatch` instead of silently matching.
Credentials are applied after the URI is chosen and cannot change scheme or
host.

```php
$local = (new RequestMaterializer($factory, $factory))->withBaseUri('/v1');
```

The constructive `not` subset supports `const`, `enum`, and `type` exclusions;
other negative assertions remain fail-closed as `UnsupportedGeneration`.

Parameters are generated for the wire. OAS 3.0 `nullable` is dropped from a
parameter schema (an optional parameter's "null" is its absent branch; a
required one cannot carry it), together with `null` enum members and the
`{type: "null"}` branch of an OAS 3.1 `anyOf`/`oneOf`: `anyOf: [{type: array},
{type: "null"}]` is sent as the array. A union of an object and `null` is the
exception: the contract reads it as one value, so only `null` is sent. A path
parameter never leaves its template segment: every string of its value is
generated non-empty and without `/` or `\`, `enum` members that cannot be
carried are dropped, and a `uri`/`uri-reference`/`url` format fails closed.
Request bodies are generated from the request direction of their schema —
`readOnly` properties leave `properties` and `required` the way the contract
validator drops them — and document examples lose their `readOnly` members
the same way.

### Supported schema keywords

| Keyword | Generation |
|---|---|
| `type` (single or list), `const`, `enum`, `nullable` (OAS 3.0) | supported; a type list is a weighted union; an `enum` member or a `const` is checked against the keywords beside it (`{integer, maximum: 5, enum: [1, 100]}` draws only `1`), and a `const` or an `enum` they leave nothing of fails closed |
| annotations: `description`, `title`, `$comment`, `deprecated`, `example`, `examples`, `default`, `externalDocs`, `xml`, `discriminator`, `x-*` | constrain nothing: a schema made of annotations only admits any value, like `{}` |
| `minimum`, `maximum`, `exclusiveMinimum`/`exclusiveMaximum` (the OAS 3.0 boolean and the OAS 3.1 number), `multipleOf` | supported; a numeric exclusive bound beside an inclusive one is met by the tighter of the two, and an integer above a fractional exclusive bound starts at the next integer (`exclusiveMinimum: 0.5` draws from 1); an undeclared bound is ±1000, and a bound declared on one side only that lies past that window takes the other side 2000 away from itself (`minimum: 1900` draws from 1900–3900); a fractional bound on an integer rounds inward, an open bound steps to the adjacent double; a float is spelled on the wire as `json_encode` spells it, and a decimal multiple as the decimal it means (`64.1`, never `64.10000000000001`), which is how the contract judges it since 0.12.1; a bound so wide that the multiples need more than the 15 significant digits a double spells back exactly fails closed |
| `minLength`, `maxLength` (capped at 64, or at `minLength` when it is larger), `pattern` (PCRE subset) | supported |
| `format`: `uuid`, `email`, `ipv4`, `ipv6`, `hostname`, `uri`, `uri-reference`, `url`, `date`, `date-time`, `time`, `duration`, `password` (annotation) | supported; a length window the format cannot satisfy, or `pattern` combined with an asserted format, fails closed |
| any other `format` the contract reads as an annotation (`phone`, `byte`, `binary`, a format of the document's own) | supported as a plain string, with `pattern` too — the answer comes from `SchemaCheck::assertsFormat()` in `openapi-contract`, not from a list kept here; a format the contract asserts and this package has no generator for (`iri`, `idn-email`, `json-pointer`, `regex`, …) fails closed |
| `items`, `minItems`, `maxItems` (capped at 16, or at `minItems` when it is larger), `uniqueItems` | supported; `uniqueItems` over a finite item domain smaller than `minItems` fails closed |
| `properties`, `patternProperties`, `propertyNames`, `required`, `minProperties`, `maxProperties` (capped at 16, or at `minProperties` when it is larger), `additionalProperties` (boolean or schema) | supported; a required member nobody describes takes its value from `additionalProperties`; pattern keys are generated from the declared regexes and values satisfy every matching pattern schema; the cardinality is met by construction |
| `readOnly` (requests), `writeOnly` (responses) | dropped per direction |
| `anyOf`, `oneOf` (provably disjoint branches — by declared type, or objects told apart pair by pair: a member one of them requires has no value in common with the same member of the other, is forbidden there, or can be left out of it; read through `allOf` and a `$ref` into `$defs`, a `discriminator` beside them reporting only, as the contract reads it; or one `integer` beside one `number` branch: a value is kept only when exactly one admits it, the number branch's `multipleOf` judged by the contract's own `SchemaCheck::isMultipleOf()`); assertions beside either join every branch, so `anyOf: [{required: [a]}, {required: [b]}]` next to `properties` works; `allOf` (mergeable branches: annotations are carried, not merged; an assertion beside `allOf` — an OAS 3.0 `nullable`, or the hoisted `type` of the contract's form for a 3.1 `$ref` with siblings — joins the conjunction; the same `minimum`/`maximum`/length/count bound in two branches is met by the tighter one; a branch bounding `additionalProperties` must declare every sibling property) | supported; the empty value of an `anyOf`/`oneOf`/`if` whose branches declare an object and no array is encoded as `{}` |
| `not` with `const`, `enum`, or `type` | supported; a `not` that excludes every declared type fails closed; an empty `[]` takes its type (array or object) from the schema, so `not: {type: object}` never lets `{}` through |
| `$defs` + local `$ref` (`#/$defs/…`) — the contract's compiled form of a schema that refers to itself, a tree whose `children` are trees | supported; the def unfolds three levels below the root and ends at a leaf that leaves the recursive member out (an optional property omitted, an array that may be empty left empty, a branch of a choice skipped, a nullable value `null`); definitions that refer to each other so widely that unfolding every path would not end (every Stripe response) unfold one level, their lists hold at most two items, or `minItems`; a def whose only way down is a required member that is the def itself has no finite instance and fails closed; a `$ref` to anything but the schema's own `$defs` fails closed |
| `if`/`then`/`else` (including boolean schemas and nested conditionals) | supported; values are constructed for both reachable branches and checked with the contract's `SchemaCheck`; an unsatisfiable branch is skipped, and a conditional with no producible branch fails closed |
| `prefixItems` with `items`/`minItems`/`maxItems`, `contains` with `minContains`/`maxContains`, `unevaluatedItems` | supported for bounded constructive arrays; `contains` emits matching elements by construction, while `prefixItems` emits each tuple position; combinations with `uniqueItems` or conflicting applicators fail closed |
| `dependentRequired`, `dependentSchemas`, `unevaluatedProperties` | supported for bounded plain objects; presence combinations are built explicitly and closures become the additional-property policy; conditional/union/pattern combinations outside this subset fail closed |

Every unsatisfiable combination the compiler can recognise is refused at
compile time; what remains probabilistic (a `pattern` that rarely matches its
length window) surfaces as `GenerationExhausted` from the generator budget.

## Security Credentials

Security requirements are inherited by operations; an explicit empty
`security` list means anonymous access, and an empty requirement object (`{}`)
is an anonymous alternative. `SecuritySelector` tries alternatives in
document order through a `CredentialsProviderInterface`; a provider can reject
one alternative with `CredentialsUnavailable`:

```php
$selection = (new SecuritySelector())->select($operation, $credentials);
$request = (new RequestMaterializer($requests, $streams))->materialize(
    $operation,
    $case,
    $selection['credentials'] ?? null,
);
```

`Credentials` accepts either a plain string or a list of strings for each
header, query, and cookie value. Its public maps are normalized to lists. The
credentials are applied only at materialization time, so secrets never enter
a case or persisted property examples:

```php
$credentials = new Credentials(
    headers: ['Authorization' => 'Bearer token'],
    query: ['tenant' => ['public', 'fallback']],
);
```

`NegativeRequestCaseArbitrary` provides constructive negative categories. The
`forOperation()` arbitrary removes one required query, header, cookie, querystring, or
body component and records `misuse.kind = 'missing-required'`. A path
parameter is never the target: omitting it leaves the template literal in
the request target, which a `string` schema accepts, so its absence is not
observable. That is the
only category that needs a required component: every value category below
writes its invalid value into the case, so an optional parameter the valid
case leaves out is present in the negative one and is judged by its schema
exactly like a required one; parameters are considered in declaration order.
In a `querystring` parameter the value categories break one top-level member of
a form or a JSON object (`misuse.name` is the member), or the whole value when
it is a JSON scalar, a JSON list or text (`misuse.name` is the parameter).
The `typeMismatchForOperation()` arbitrary replaces one scalar
`integer`/`number`/`boolean`/`null` parameter with a deliberately invalid wire
value and records `misuse.kind = 'type'`. `enumMismatchForOperation()` similarly
uses a value outside a scalar enum and records `misuse.kind = 'enum'`,
and `constMismatchForOperation()` uses a value different from a scalar
`const` and records `misuse.kind = 'const'`.
`boundaryMismatchForOperation()` replaces one `integer`/`number`
parameter with a wire value just outside its `minimum`/`maximum` bound
(honouring exclusive bounds, boolean or numeric) and records `misuse.kind = 'boundary'`.
`lengthMismatchForOperation()` replaces one `string` parameter with a
value whose length falls just outside its `minLength`/`maxLength` bound and
records `misuse.kind = 'length'`.
`formatMismatchForOperation()` replaces one `string` parameter with a
fixed witness that provably violates its `format` and records
`misuse.kind = 'format'`. A witness is held for eleven formats — `uuid`,
`email`, `ipv4`, `ipv6`, `hostname`, `uri`, `uri-reference`, `date`,
`date-time`, `time`, `duration` — and `url` is deliberately not among them,
because the validation backend does not assert it. A format the contract
reads as an annotation (`phone`, `byte`, a custom one) has nothing to
contradict and is not named. A format the contract asserts and no witness is
held for (`iri`, `idn-email`, …) contributes no case: the refusal names it,
so a constraint going untested for want of a witness here is visible rather
than silent, and the right response is an issue on this repository rather
than an edit to the document.
`patternMismatchForOperation()` replaces one `string` parameter with a
searched wire value that provably fails its `pattern` and records
`misuse.kind = 'pattern'`. The pattern itself is the oracle: bounded candidates
(alphabet samples and mutations of an accepted value) are checked with
`preg_match()` against the exact regex the validation backend compiles.
The witness stays inside the `minLength`/`maxLength` window, and a PCRE error
or an exhausted candidate/time budget fails closed instead of guessing.
Every value category is *verified*, not asserted. A candidate witness is kept
only when the property's schema rejects it and the same schema without the
category's keywords accepts it — the check runs through
`Contract::accepts()`, so a witness is judged by the rules that will judge the
generated request. A category whose every candidate fails that test is not
constructible for that target, and the operation simply has no case of that
kind rather than one whose name misstates which assertion rejected it.

Two consequences are worth knowing. A `format` beside a `minLength`/`maxLength`
bound now yields a case whenever the fixed witness fits the window — the most
common string shape in a real document used to get neither a `format` case nor
a `length` one. And a witness that would contradict a second keyword is refused
even where nothing in the schema was listed as conflicting: a marker string
cannot contradict an `enum` of integers without also contradicting the type, so
the `enum` and `const` categories offer typed alternatives and the check picks
the one that bites exactly once.

`additionalPropertyForOperation()` adds one undeclared property to a
JSON object body whose schema sets `additionalProperties: false` and records
`misuse.kind = 'additional-properties'` with the injected property name.
`mediaTypeMismatchForOperation()` keeps the schema-valid JSON body but sends it
under an undeclared Content-Type and records `misuse.kind = 'media-type'`;
operations declaring wildcard media types fail closed.
`partContentTypeMismatchForOperation()` keeps the valid multipart body but
sends one required part under a media type its `encoding.contentType` does not
allow, recording `misuse.kind = 'part-content-type'` with the part name; a part
without a declared `contentType`, an optional one, and one declaring a wildcard
are skipped for the next declared part, and an operation left with no candidate
fails closed — as does a body that can travel as more than one media type,
whose part list is a generation choice rather than a document fact. It is the only category that can see a validator reading
`encoding.contentType` and ignoring it: neglecting the keyword is fail-open, so
every valid case passes either way.
`malformedJsonForOperation()` replaces the JSON body with a raw
malformed payload (`encoding: 'raw'`) under the declared media type and records
`misuse.kind = 'json-syntax'`.
The seven body value categories — `bodyTypeMismatchForOperation()`,
`bodyEnumMismatchForOperation()`, `bodyConstMismatchForOperation()`,
`bodyBoundaryMismatchForOperation()`, `bodyLengthMismatchForOperation()`,
`bodyFormatMismatchForOperation()` and `bodyPatternMismatchForOperation()` —
overwrite one top-level property of the JSON body (or its scalar
root, named `$`) with the witness its schema provably rejects, using the same
witnesses as the parameter categories above (plus `minItems`/`maxItems` for
arrays), and record the parameter kind with `misuse.location = 'body'` and
the property name in `misuse.name`. The request-direction schema is searched,
so a `readOnly` property is never targeted; properties are considered in
declaration order; `not` schemas and type unions are skipped (an OAS 3.0
`nullable` property keeps the cases its other keywords earn — `null` is
admitted in addition to them, not instead); and a
body declared under several media types is mutated on its JSON alternative
only. Nested properties are not reached yet.

A body does not have to be required: every category that breaks one always
sends it, and a body that is sent is judged. Only `missing-required` needs a
required body.

Where the operation has no JSON body, the seven value categories and
`additionalPropertyForOperation()` break an
`application/x-www-form-urlencoded` body instead. The target is a
scalar member written as one pair, and the witness is text, as in a parameter.
A list, an object, a member with an `encoding` of `style: deepObject` or with
a `contentType`, and a numeric name are left alone. A form that names members
by `patternProperties` gets no additional property.

Where no body takes them, `additionalPropertyForOperation()` and
`malformedJsonForOperation()` break the `querystring` parameter: an undeclared
member of a closed form or JSON object, and a JSON text that does not parse.
In an OAS 3.2 body read item by item the undeclared member goes into the first
item (an event stream drops one, so it has no such case), and
`partContentTypeMismatchForOperation()` rewrites the first part of a multipart
body read by position; `misuse.name` is `"0"` then.

Resulting requests are expected to
fail contract validation before a transport is called; other negative
categories remain unsupported until they have their own invalidation oracle.

Unsupported schema assertions and request bodies of any other media type
throw `UnsupportedGeneration`; they are never silently widened to arbitrary
strings. A `text/plain` or `application/octet-stream` body is sent as it is
(`encoding: 'raw'`, a non-empty UTF-8 string): opaque when the media type
declares no schema, the string value of a string schema otherwise
(`format: binary` is read as the annotation it is), and refused under any
other schema, which the contract cannot judge an undecoded payload against.
It is drawn beside every other media type the operation offers, evenly, so
an operation accepting JSON and `text/plain` exercises both (0.22.0; before,
a raw body was generated only where no JSON, form or multipart media type
was declared). A raw media type whose schema is refused is skipped beside
another body, as an unrecognised media type is, and refuses the operation
only when it is all there is.
A refusal over a schema names the operation and the parameter or body it was
compiling (`Unsupported OpenAPI schema generation for operation "pets.list",
query parameter "limit": minLength exceeds maxLength`). The refusal is raised
by `forOperation()`, never by a later draw: a part media type the generator
cannot write, a part `Content-Type` or header no HTTP field can carry, a
parameter of any style but `deepObject` nesting an object or a list, and a response header declared as an
object are all known from the document.

### Exceptions

Every exception the package throws implements the marker interface
`OpenApiPropertyTestingException`, so `catch (OpenApiPropertyTestingException)`
catches whatever the package reports; each keeps its SPL parent too.

| Exception | Parent | When |
|---|---|---|
| `UnsupportedGeneration` | `InvalidArgumentException` | the document uses a feature outside the support matrix |
| `InvalidCase` | `InvalidArgumentException` | a hand-written case does not have the exported shape, or targets another operation, or a valid/negative check gets a case of the other kind |
| `InvalidConfiguration` | `InvalidArgumentException` | a configuration argument is malformed: a base URI, a rejection or redaction policy, credentials, a security requirement, the run count, a `PROPERTY_*` value |
| `SuiteConfigurationError` | `LogicException` | the suite or a transport is asked to run in a shape its configuration does not allow |
| `CheckFailed` | `RuntimeException` | a built-in check observed a contract failure (`$result` keeps the validation result) |
| `OperationPropertyFailed` | `RuntimeException` | a phase of `OperationProperty::check()` was falsified |
| `CredentialsUnavailable` | `RuntimeException` | a credentials provider cannot satisfy an alternative |
| `CoverageIncomplete` | `RuntimeException` | a selected operation never ran a trial |

## Transports

Execution is explicit. Use `CallableTransport` for a closure or
`Psr15Transport` for an in-process PSR-15 handler:

```php
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;

$transport = new Psr15Transport(
    $handler,
    $serverRequestFactory,
    afterRequest: static fn() => $stateResetter->reset(),
);
$response = $transport->send($request);
```

Neither transport performs network I/O beyond the callable or PSR-15 boundary
it was given. Transport exceptions propagate to the caller unchanged. The
optional `afterRequest` hook runs exactly once in `finally`, including when the
handler throws. For Yii workers, pass `Yiisoft\Di\StateResetter::reset()`
through this hook while reusing the booted runner and handler; do not construct
a runner for every generated request.

`Psr15Transport` hands the handler what the SAPI would have populated: query
parameters from the URI, cookie parameters from the `Cookie` header, the
parsed body of `application/x-www-form-urlencoded` and `multipart/form-data`
payloads (PHP's `parse_str()` semantics for names, so `tags[]` becomes a
list), and — when a `StreamFactoryInterface` and an
`UploadedFileFactoryInterface` are passed as the fourth and fifth constructor
arguments — uploaded files for multipart parts with a filename (the
materializer names every binary part `filename="<part>"`). Without the
factories file parts are left out of the parsed body and no uploaded files
are attached. A body that needs no parsing (JSON, raw bytes) is never read by
the transport: a seekable stream is rewound, a non-seekable one is passed
through untouched. A form or multipart body on a non-seekable stream is
buffered into a fresh seekable stream through the `StreamFactoryInterface`;
without one the transport throws `LogicException` rather than handing the
handler an exhausted stream.

```php
$transport = new Psr15Transport($handler, $psr17, null, $psr17, $psr17);
```

Requests are materialized against the document's own `servers` (or the
`baseUri()` override). A transport that performs real network I/O will
therefore send generated traffic wherever an untrusted document points; run
foreign contracts only through in-process or callable transports, or pin the
target with `baseUri()`.

## Suite

`ContractSuite` is the framework-neutral suite model: explicit operation
selection, a transport, optional credentials, and the built-in per-trial
checks.

```php
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;

$suite = ContractSuite::fromContract($contract, $requestFactory, $streamFactory)
    ->operations(['pets.get'])
    ->transport(new Psr15Transport($handler, $serverRequestFactory));

$case = $suite->validCases('pets.get')->generate(new Random(42))->value;
$suite->checkValid('pets.get', $case);
```

An operation key is the operation's `operationId` as the document spells
it — `'pets.get'` above is an `operationId`, not `<id>.<method>`. An unknown
key throws `UnknownOperation`, and the message lists the keys the document
has.

The default selection is empty. `operations()` adds explicit operation keys,
`allSafeOperations()` is the opt-in for every GET/HEAD/QUERY operation, and
`exclude()` removes keys. An operation with an unsafe HTTP method must be
listed explicitly **and** enabled with `allowUnsafeOperations()`; a selection
naming an unsafe operation without that gate throws `SuiteConfigurationError`
instead of silently filtering it out.

`baseUri()` materializes every request against an explicit base URI instead
of the operation's declared server — a root-relative `/v1` keeps in-process
requests host-agnostic when the document declares a production host, while an
absolute override must agree with a declared server or `checkValid()` fails
closed with `request.server.mismatch` before transport.

`checkValid()` materializes the case (applying credentials selected through
the configured `CredentialsProviderInterface`), requires the request to be
valid before transport, sends it, and fails with `CheckFailed` on a 5xx status
or a non-conforming exchange. A declared non-JSON response (`text/plain`,
`application/octet-stream`, ...) is not a violation: `openapi-contract`
treats it as opaque without a schema and validates the raw payload against a
string-typed schema; only a non-JSON media type with a schema it cannot
evaluate is reported, as `response.body.unsupported`. Present response
headers with a `schema` are part of the exchange check too: `openapi-contract`
decodes them `simple`-style and validates the value, so a server answering
`X-RateLimit-Remaining: banana` for a `type: integer` header fails with
`response.header.schema`. `checkNegative()` requires the case to carry
`misuse` metadata and to be invalid before transport, then asserts that
invalid input does not produce a 5xx. A stricter oracle is the opt-in
`RejectionPolicy` — OpenAPI itself does not promise `invalid -> 4xx`:

A `CheckFailed` raised for a validation result keeps it in `$result` and
renders every violation in its message through `openapi-contract`'s
`ValidationResultFormatter` — operation, code, location, instance path, spec
pointer, bounded expected/actual — deterministically, with header, cookie,
query and secret-like actual values redacted. `OperationPropertyFailed`
carries that text as the cause, so a falsified phase shows the complete
diagnostics without inspecting objects:

```text
Exchange for operation "pets.get" violates the contract
OpenAPI contract validation failed with 1 violation(s)
1. code: "response.body.schema"
   operation: "pets.get"
   location: "body"
   instancePath: "/name"
   specPointer: "/components/schemas/Pet"
   expected: {"type":"string"}
   actual: null
   message: "..."
```

```php
use Rasuvaeff\PropertyTesting\OpenApi\RejectionPolicy;

$suite = $suite->rejectionPolicy(
    RejectionPolicy::rejectWith('4XX')->forOperation('legacy.get', 200),
);
```

With a policy configured, `checkNegative()` additionally fails when the
response status matches neither the default selectors nor the per-operation
override (exact codes or `NXX` ranges).

`negativeCases()` is a weighted choice among every negative category the
operation supports constructively; an operation with no constructible category
throws `UnsupportedGeneration`.

`exampleCases()` derives named valid cases from the document's own
`example`/`examples` declarations (`DocumentExamples`): every parameter and
the request body contribute their named examples (`examples` map of Example
Objects with a `value`, or a `dataValue` in OAS 3.2) and one unnamed example (`example`, then the Schema
Object's `example`, then the first entry of its `examples` list). One case is
produced per distinct example name across all parts, plus a case named
`example` when any part declares an unnamed one; a part without an example
under a given name falls back to its unnamed example, then to a deterministic
base case drawn with a fixed seed. The result is identical under every
`PROPERTY_SEED`, JSON-compatible, and free of credentials. Example Objects with
only `externalValue` or `serializedValue` and multipart bodies contribute nothing; an example that
cannot be represented as a wire value (a nested object in a parameter) throws
`UnsupportedGeneration`. The cases are not validated here — an example that
violates its own schema fails `checkValid()` before transport like any other
case, as a diagnosable document defect rather than a silently skipped example.

`reproduce()` renders one case as a redacted curl command. Credentials are
never applied there, so provider secrets cannot leak by construction;
`RedactionPolicy` additionally redacts named headers, query parameters,
cookies, and dot-separated JSON body paths, on top of a default header set
(`Authorization`, `Proxy-Authorization`, `Cookie`, `Set-Cookie`), matched
against the case's own headers. Cookie parameters are named one by one in
the policy, so the rest of the rendered `Cookie` line stays readable. For a
`querystring` parameter `queryParameters` takes the parameter's own name, which
hides the whole value, or the names of its top-level members. A body path is
applied to every item of a sequence. Body previews are byte-bounded and never cut a UTF-8 sequence
in half.

`redaction()` configures the policy once for the suite: it is what
`reproduce()` renders by default and what `OperationProperty` prints as the
minimal case of a falsified phase, so a secret the document carries in an
`X-Api-Key` header, a query parameter or a body member appears in neither.
`redact()` returns a case with that policy applied, shape preserved.

```php
use Rasuvaeff\PropertyTesting\OpenApi\RedactionPolicy;

$suite = $suite->redaction(new RedactionPolicy(headers: ['X-Api-Key'], bodyPaths: ['owner.card']));

echo $suite->reproduce('pets.get', $case);                       // the configured policy
echo $suite->reproduce('pets.get', $case, new RedactionPolicy()); // one call, another policy
$printable = $suite->redact($case);
```

### Negative coverage

`negativeCoverage()` answers, for each selected operation, which misuses the
negative phase can reach and why it reaches nothing where it cannot. It is
computed from the document — nothing is drawn.

```php
$suite->negativeCoverage();
// [
//   'verified.get' => [
//     'covered' => [
//       ['kind' => 'missing-required', 'location' => 'query', 'name' => 'email'],
//       ['kind' => 'enum',             'location' => 'query', 'name' => 'grade'],
//       ['kind' => 'format',           'location' => 'query', 'name' => 'email'],
//     ],
//     'skipped' => [
//       ['kind' => 'boundary', 'side' => 'parameter',
//        'reason' => 'Operation "verified.get" has no numeric parameter with a constructible boundary mismatch'],
//     ],
//   ],
// ]
```

A category is identified by its kind *and* its side (`request`, `parameter`,
`body`): `format` names one category over the parameters and another over the
body.

This exists because a green suite looks identical whether a category is
generating and the application is correctly rejecting it, or the category was
never constructed at all — which is how a hand-written test asserting
`per_page > maximum` → 422 can be deleted on the premise that the negative
phase builds that case itself, when it does not. Assert the listing and the
premise stops being invisible:

```php
Assert::same($suite->negativeCoverage(), $expected);
```

Each category can also be drawn on its own:
`NegativeRequestCaseArbitrary::categoriesForOperation()` returns every
constructible category keyed by name, in the order
`anyForOperation()` — the union `negativeCases()` draws from — weights them.
The key is the misuse kind, and `body-` plus the kind for the seven body value
categories (`body-type` … `body-pattern`), whose `misuse.kind` is the same as
their parameter twins'.

```php
$negative = new NegativeRequestCaseArbitrary();
array_keys($negative->categoriesForOperation($operation));
// ['missing-required', 'type', 'additional-properties', 'media-type', 'json-syntax', 'body-type']
$any = $negative->anyForOperation($operation); // what ContractSuite::negativeCases() draws
```

### Generation coverage

`generationCoverage()` is the valid-phase twin of `negativeCoverage()`: for
each selected operation, `supported: true`, or `supported: false` with the
refusal `OperationProperty::check()` would raise — known from the document
without drawing a case, so an unsupported operation is found before the run
rather than by it.

```php
$suite->generationCoverage();
// [
//   'pets.list' => ['supported' => true, 'reason' => null],
//   'pets.scan' => ['supported' => false, 'reason' => 'Unsupported OpenAPI schema generation for operation "pets.scan", query parameter "n": format "iri" is outside the supported format subset'],
// ]
```

Sampling `negativeCases()` and tallying `misuse` recovers part of the same
answer, but it cannot prove a negative — a category absent from 300 draws
might appear at 10 000 — and it cannot say why one is missing. The `skipped`
reason does: an unsupported `format`, a wildcard media type, a body no witness
can contradict.

## Response Generation

For testing an API client without live traffic, the package generates the
responses a documented provider may return — and the ones it must not:

```php
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;

$case = (new ResponseCaseArbitrary())->forOperation($operation, 200)->generate(new Random(42))->value;
$response = (new ResponseMaterializer($responseFactory, $streamFactory))->materialize($operation, $case);
$contract->validateResponse('payments.get', $response)->assertValid();
```

`ResponseCaseArbitrary::forOperation()` takes an explicit concrete status; the
Response Object is the one the contract resolves it to (exact code, then
`NXX`, then `default` — the same selection `validateResponse()` applies, via
`Operation::responseFor()`). Required response headers are always present,
optional ones take both branches, and the JSON body is generated with
`writeOnly` properties left out. `ResponseMaterializer` writes header
values with the `simple` style like request headers — as sent, a list joined
with commas — and the generator keeps a control character or a comma inside
an item out of them, so neither reaches the PSR-7 factory. `ResponseCaseData` is JSON-compatible and
corpus-safe like its request counterpart. A `text/plain` or
`application/octet-stream` media type gets a raw body under the same rules as
a request body, drawn beside the first JSON one when the response declares
both; a body misuse is still written over a JSON value only. An undeclared status, a required
header without a schema, or a body with neither fail closed as
`UnsupportedGeneration`. `ResponseMaterializer` refuses a hand-written case
that lacks a key, or carries one of the wrong type, with `InvalidCase` naming
it.

`NegativeResponseCaseArbitrary` mutates a valid case constructively:
`undeclared-status`, a `missing-required` header, and the body categories
`missing-required`, `type`, `enum`, `const`, `boundary`, `length`, `pattern`
(through the same bounded `preg_match()` oracle as request generation),
`additional-properties`, `media-type`, `json-syntax`, and `format` — on
top-level object properties, or on a scalar/array body root (`misuse.name` is
`$`). `forOperation()` (also named `anyForOperation()`, as on the request
side) is the weighted union of every constructible category;
`categoriesForOperation()` returns them keyed by name (the header
`missing-required` is `missing-required-header`), and
`coverageForOperation()` lists what each one reaches and why the others
reach nothing, as `negativeCoverage()` does for requests.
Every case is provably invalid under `Contract::validateResponse()`, the
`misuse` metadata survives shrinking, and a category without a constructible
witness fails closed. Feed the valid cases through your client's decoder to
exercise documented optional fields and enum states, and the invalid ones to
prove the client rejects a malformed provider payload instead of mapping it.

## Test Runner Integration

`OperationProperty` is the framework-neutral runner surface: each operation is
one test case, and each generated request is one property trial. It works
unchanged under Testo and PHPUnit because neither side needs framework hooks —
the data provider is a plain static method and the check is a plain call:

```php
use Rasuvaeff\PropertyTesting\OpenApi\OpenApiOperations;
use Rasuvaeff\PropertyTesting\OpenApi\OperationProperty;

#[Test]
final class ApiContractTest
{
    #[DataProvider('operations')]
    public function operationConforms(string $operationKey): void
    {
        OperationProperty::check(self::suite(), $operationKey, runs: 100);
    }

    /** @return iterable<string, array{string}> */
    public static function operations(): iterable
    {
        return OpenApiOperations::keys(self::suite());
    }
}
```

`check()` runs the valid phase always and the negative phase when the
operation supports at least one constructible misuse category. A falsified
phase throws `OperationPropertyFailed` carrying the operation key, the phase,
the seed, the shrunk minimal case, and a redacted curl reproducer. The message
prints the minimal case through the suite's `redaction()` policy;
`$counterExample` keeps it as generated.

The valid phase starts with the document's examples (`exampleCases()`): they
run before corpus replay and the random phase under every seed and run count,
so a point fault the document itself describes — one specific id the server
chokes on — is found on the first run instead of by chance. A failing example
throws `OperationPropertyFailed` with its name in `$example`, the case
unshrunk, `runsBeforeFailure` of zero, and the same curl reproducer:

```text
Operation "pets.get" failed the valid phase on document example "legacy": Operation "pets.get" responded with server error status 500
Case: {"operationKey":"pets.get","path":{"id":"7"},...}
Reproduce: curl -X GET '/pets/7?verbose=true'
```

The parity is CI-verified: `composer build` runs the PHPUnit fixture suite
(`tests/PhpUnit/`, `composer test:phpunit`) alongside the Testo suite, and the
fixture passes unchanged on PHPUnit 11.5, 12, and 13.

Environment parity with the property-testing adapters: `PROPERTY_RUNS`
overrides the run count, `PROPERTY_SEED` fixes the seed unless an explicit
`seed:` argument is given (a pinned seed also disables corpus replay), and
`PROPERTY_DB` names either a directory-backed regression corpus or a shared
Redis corpus. Redis DSNs use `redis://host[:port][/key-prefix]`; the prefix
defaults to `property-testing:corpus:`. Install `ext-redis` or `predis/predis`.
Connections are opened lazily, and unsupported schemes fail closed.

## Coverage Report

`OperationCoverage` answers the question a first run leaves open: which of
the selected operations actually ran a trial. Attach one caller-owned record
to the suite; every `checkValid()`/`checkNegative()` trial records its
operation key and the observed response status, and `coverageReport()`
restricts the record to the resolved selection:

```php
use Rasuvaeff\PropertyTesting\OpenApi\OperationCoverage;
use Testo\Lifecycle\AfterClass;

#[Test]
final class ApiContractTest
{
    private static ?OperationCoverage $coverage = null;

    #[DataProvider('operations')]
    public function operationConforms(string $operationKey): void
    {
        OperationProperty::check(self::suite(), $operationKey, runs: 100);
    }

    #[AfterClass]
    public static function reportCoverage(): void
    {
        $report = self::suite()->coverageReport();
        file_put_contents(__DIR__ . '/../build/openapi-coverage.json', $report->toJson());
        $report->assertComplete();
    }

    private static function suite(): ContractSuite
    {
        return ContractSuite::fromContract($contract, $factory, $factory)
            ->allSafeOperations()
            ->coverage(self::$coverage ??= new OperationCoverage())
            ->transport($transport);
    }
}
```

Hold the record in a static property: a suite rebuilt per test case must
share it, and suites derived by further fluent calls (`exclude()`,
`transport()`) share it automatically. Under PHPUnit the same shape uses
`tearDownAfterClass()`; `composer build` runs that fixture too.

`CoverageReport` lists `selected`, `covered`, and `uncovered` operation keys
in selection order plus the per-operation status distribution — `statuses`,
e.g. `{"pets.get": {"204": 100, "400": 100}}` — and renders as stable JSON
through `toArray()`/`toJson()`. Operations exercised outside the selection are
not reported. A 5xx counts as exercised: the trial ran, the check failing is a
separate outcome. `skipped` lists, per operation, what `OperationProperty`
did not exercise and why — a negative phase with no constructible category,
a request media type the generator does not draw
(`ContractSuite::skippedMediaTypes()`) — and a report with a skip is not
complete. `reasons` says why the generator refuses an uncovered operation; one
without a reason can be generated and was simply never run.

The gate is opt-in: `assertComplete()` throws `CoverageIncomplete` (report
attached in `$report`) when a selected operation never ran a trial or
skipped a part of itself — the
typical cause is a data provider built from a different selection than the
one under test. Response statuses are diagnostics only, never a gate: a
request generator cannot make the server produce every documented 404 or 409.
The record is process-local by design; under process isolation or parallel
workers write one JSON report per process and merge the lists outside the
package.

## Compatibility policy

What a version number promises from 1.0 on.

| # | Subject | Promise |
|---|---|---|
| 1 | **Scope** | The public API is every type marked `@api`, without its members marked `@internal`. Everything `@internal` may change in any release. |
| 2 | **Seed → values** | *Not* under SemVer. A minor release may change what a seed generates, and the changelog says so. Keep a failure as its case, not as its seed. |
| 3 | **Cases** | `CaseData` and `ResponseCaseData` gain only optional keys within a major version: a case recorded by 1.0 is still accepted by the materializers and by `checkValid()`, `checkNegative()`, `reproduce()` and `redact()`. |
| 4 | **What is generated** | A minor release may generate what used to be refused, add a kind of misuse with its method, or refuse at compile time what never produced a usable case. |
| 5 | **Report** | `CoverageReport::toArray()` and `toJson()` keep their keys and may gain new ones in a minor release. |
| 6 | **Message texts** | Exception messages, skip reasons and the rendered curl command may be reworded in a minor release. |
| 7 | **Constructors** | Constructors of `@api` classes only grow at the end, by parameters with a default. Use named arguments. |
| 8 | **Dependencies and PHP** | `openapi-contract` and `property-testing-core` are required by a caret range on one major version; moving to their next major is a major release here. Support for a newer PHP is a patch, dropping a PHP version is a major release. |

## Examples

See [examples](examples/README.md) for the runnable scripts: valid and
negative request cases, the document's own examples as a deterministic phase,
response generation, an in-process suite run, and a coverage report. None of
them needs a server.

## Development

```bash
make install
make build
make release-check
```

The suite runs under both test runners: Testo drives the package's own
property tests, and a PHPUnit fixture pins the runner-integration shape that
the README documents. `make release-check` adds the backward-compatibility
check and the mutation gate.

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
