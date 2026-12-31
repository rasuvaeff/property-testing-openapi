# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.0 — 2026-12-31

The stability release. The README states what a version number promises from here
on ("Compatibility policy"). Requires `rasuvaeff/openapi-contract` ^1.0.

- **Changed:** methods that only the package itself calls are marked `@internal`:
  the factories of `CheckFailed`, `CoverageIncomplete`, `InvalidCase`,
  `OperationPropertyFailed` and `UnsupportedGeneration` with its `inOperation()`,
  `ContractSuite::recordSkip()` and `ResponseCaseArbitrary::jsonBody()`. The
  exceptions, their public properties and everything documented stay as they are.
- **Fixed:** an undeclared member of a form or a query string is drawn from
  the schema in `additionalProperties`. Beside a `minProperties` the declared
  members meet, a required member that is not declared, or no declared member
  at all, its type was lost and a valid case was refused by the contract
  (#203).
- **Changed:** a `oneOf` told apart by a tag where exactly one branch admits
  `null` may draw `null`, which is valid there; it was filtered out before.

## 0.31.0 — 2026-12-31

Requires `rasuvaeff/openapi-contract` ^0.23.

- **Fixed:** a list that may be `null`, `anyOf: [{type: array, …}, {type:
  "null"}]`, as FastAPI writes an optional one. As a parameter it was drawn as
  the word `null` only, which the contract refuses; in a form the case could not
  be written at all (`InvalidCase`), and neither could `type: [array, "null"]`.
  It is generated and sent as a list, in response headers too.
- **Changed:** a parameter whose schema is a union with `null` is no longer sent
  as the word `null`: a value that is not there is an optional parameter left
  out, as it already was for `nullable` and `type: [integer, "null"]`. The draws
  of such parameters move. A union of an object and `null` keeps sending `null`,
  because the contract reads it as one value.
- **Fixed:** a form or multipart property under a union of a scalar and a list
  or an object is written by its scalar branches. A form union of lists only is
  refused when the operation is compiled, not on a draw.
- **Fixed:** the operation behind a negative case of an optional body keeps
  `deprecated` and `extensions`.

## 0.30.0 — 2026-12-31

Negative cases where there were none (#199). Operations without a single one:
10 of 612 in the Stripe document instead of 370, 350 of 1307 in the GitHub one
instead of 380.

- **Added:** negative cases for `application/x-www-form-urlencoded` bodies:
  type, enum, const, bounds, length, format and pattern of a scalar member, and
  an undeclared member.
- **Added:** negative cases for a body that is not required. The misuse always
  sends it.
- **Added:** a string longer than a `maxLength` of up to 5000. The limit was
  4095, below the bound the Stripe document puts on almost every string.
- **Added:** OAS 3.2: an undeclared member and a malformed JSON text in a
  `querystring` parameter, an undeclared member in the first item of a JSON
  sequence, and a wrong media type of the first part of a multipart body read
  by position.
- **Changed:** `anyForOperation()` and `negativeCoverage()` include the new
  cases, so the draws move for operations that have any of the above. No other
  operation is affected.

## 0.29.0 — 2026-12-31

Unions as published documents write them (#197). Every JSON response of the Stripe
document is generated now: 1075 of 1224 used to be refused. On the GitHub
document 30 responses are refused instead of 168, and 14 requests instead of
52.

- **Added:** assertions beside `anyOf` and `oneOf`: a `type`, `properties`,
  `nullable`, another union. They join every branch.
- **Added:** `oneOf` branches told apart pair by pair: by a required member
  of another type or with other literals, forbidden in the other branch, or
  left out of it. One shared tag used to be the only way.
- **Added:** a required member the schema does not describe takes its value
  from `additionalProperties`.
- **Added:** definitions that refer to each other too widely to unfold every
  path are generated one level deep, with lists of at most two items.
- **Added:** an `enum` in several branches of `allOf` is their intersection.
- **Changed:** a JSON body or a branch that used to be refused, and so was
  skipped beside another one, may be drawn now.
- **Changed:** a schema that compiled more than 500 definition bodies is
  generated one level deep now. None did in the GitHub document.
- **Changed:** an optional nullable member that leads back to its own
  definition may be `null` at the last level, where it was always left out.
- **Fixed:** `null` was drawn for a `oneOf` in which two branches admit it. It
  made every `422` of the GitHub document with a `validation-error` invalid now
  and then; the draws of such a `oneOf` move.
- **Fixed:** an empty object under a union that stands beside a `type` was
  encoded as `[]`.
- **Fixed:** a recursive definition whose required way down is nullable was
  refused; it ends with `null`.

## 0.28.0 — 2026-12-30

`deepObject` past an object of scalars. Requires `openapi-contract` ^0.22,
which reads it (#195). The Stripe document goes from 32 generated operations of 612 to
611.

- **Added:** a `deepObject` query parameter that is a list, a union, or nests
  objects and lists. It used to be refused.
- **Added:** `style: deepObject` in the `encoding` of a form body, and of a
  form in an `in: querystring` parameter.
- **Added:** document examples of such parameters.
- **Changed:** a value in the `query` of a case may nest under `deepObject`:
  its Psalm type is `QueryMap` now. The other maps are what they were. Code
  that reads `query` as strings, lists and flat maps has to handle it.
- **Changed:** a counterexample of an object shrinks in a different order: all
  optional members go first, then one at a time, then the values. Members that
  are not sent have no candidates. Minimising a body of a hundred optional
  members took up to a minute and takes milliseconds. Generated cases are the
  same for the same seed; a shrink path recorded in a corpus may not replay.

## 0.27.0 — 2026-12-29

Checked against the published documents of GitHub (1307 operations) and Stripe
(#193). Requires `openapi-contract` ^0.21.1, which accepts `null` for a `nullable`
component wherever it is used.

- **Added:** a quick start for PHPUnit in the README, kept as a runnable
  project in `examples/quick-start/`.
- **Added:** `CoverageReport::$reasons`: why the generator refuses an operation
  that never ran a trial. `toArray()`, `toJson()` and the message of
  `assertComplete()` carry it.
- **Fixed:** an object with more than 16 required members was refused as
  "required properties exceed maxProperties", and the optional members after
  the sixteenth present one were never drawn. The limit now holds only for
  members the document does not declare. Cases of such objects change.
- **Fixed:** a valid case could be refused by the contract: an empty object
  under a `oneOf`/`anyOf` of objects or lists, or under a `$ref` in `allOf`,
  was sent as `[]`.
- **Fixed:** a value misuse of a `nullable` JSON body threw a `LogicException`
  when the drawn body was `null`, in requests and responses.
- **Fixed:** a parameter whose schema is a union with an object or a list, and
  a `deepObject` parameter that is not an object, failed in the middle of a
  run. The first is generated by its scalar branches, the second is refused
  when the operation is compiled, and `generationCoverage()` lists it.

## 0.26.0 — 2026-12-28

Streams and multipart bodies of OpenAPI 3.2, on `openapi-contract` ^0.21
(#190).

- **Added:** request and response bodies of `application/jsonl`,
  `application/x-ndjson`, `application/ndjson`, `application/json-seq`,
  `*+json-seq` and `text/event-stream` in an OpenAPI 3.2 document, from
  `schema` and `itemSchema`. The body of the case is `encoding: 'sequence'`
  with the list of items. Document examples and `RedactionPolicy` body paths
  work for them too.
- **Added:** multipart bodies read by position (`itemSchema`, an array schema,
  `prefixEncoding`, `itemEncoding`) in requests and responses. The body of the
  case carries `positional: true`.
- **Added:** the value misuses and `json-syntax` in the first item of a
  sequence.
- **Changed:** a case body has two new shapes, `encoding: 'sequence'` and, in a
  response, `encoding: 'multipart'`. Code that matches on `encoding`
  exhaustively has to handle them.
- **Changed:** an operation of an OpenAPI 3.2 document that declares such a
  body beside another one now draws both, so its cases differ from 0.25.0 under
  the same seed. OpenAPI 3.0 and 3.1 documents draw what they drew.
- **Fixed:** a `Set-Cookie` response header with an array schema is sent one
  line per value in an OpenAPI 3.2 document, not joined with commas.
- **Fixed:** a required part header whose schema is `false` refuses an OpenAPI
  3.2 body instead of being sent without a judgement.

## 0.25.0 — 2026-12-27

OpenAPI 3.2 requests, on `openapi-contract` ^0.20.

- **Added:** the `in: querystring` parameter — the whole query string as one
  JSON, form or text value — in valid cases, document examples, redaction and
  the negative categories `missing-required`, `type`, `enum`, `const`,
  `boundary`, `length`, `format` and `pattern` (`misuse.location` is
  `querystring`). `CaseData` gains an optional `querystring` key; a case
  recorded before it stays valid. Query credentials beside such a parameter
  are refused with `UnsupportedGeneration`.
- **Added:** `style: cookie`, which sends the name and the value as they are.
- **Added:** an Example Object's `dataValue` in an OpenAPI 3.2 document.
- **Changed:** `allSafeOperations()` selects `QUERY` operations, and they no
  longer need `allowUnsafeOperations()`. Before OpenAPI 3.2 no document could
  declare one.
- **Fixed:** the pairs of an exploded list or object cookie are joined with
  `; ` instead of `&`. `&` is an ordinary character of a cookie value, so the
  contract rejected such a case although it was built valid.
- **Fixed:** a form property whose array schema has an `enum` or a `const` and
  no `items` is written; its cases were generated and then refused with
  `InvalidCase`.

## 0.24.0 — 2026-12-20

Legal schemas that were refused or generated invalid, and honest coverage
(#185).

- **Breaking:** `Credentials::$secretFields` and the `secretFields`
  constructor parameter are removed. Nothing ever read them; what a rendering
  hides is `RedactionPolicy` (headers, query parameters, cookies, JSON body
  paths), the only redaction mechanism.
- **Fixed:** an empty schema `{}` is unconstrained wherever a schema is
  expected — `items: {}`, a `{}` property or pattern property, a multipart
  `items: {}`, a JSON response without a schema or with `schema: {}`, a
  response header with `schema: {}`. They were refused as malformed.
- **Fixed:** a required form or multipart body whose properties are all
  optional is never generated empty (the contract reads an empty payload as
  `request.body.missing`), nor `null` under a nullable schema; a required
  multipart body with nothing it can send
  is refused at compile time. An optional body is unchanged.
- **Fixed:** a `hostname` with a length window is built inside the window
  instead of filtered into it (a `minLength: 31` exhausted the draw); a window
  the generator cannot reach is refused at compile time naming the format.
- **Fixed:** a query parameter with a 3.1 type union containing `array` or
  `object` (`type: [string, array]`) serializes the value drawn, not the
  schema's first container type; it threw `LogicException` on half the draws.
- **Fixed:** a tagged `oneOf` whose branches are both nullable no longer
  draws `null`, which matches every such branch and fails `oneOf`.
- **Fixed:** `not` whose exclusion covers every value of its source
  (`minimum: 0, maximum: 1, not: {enum: [0, 1]}`) is refused at compile time
  instead of exhausting at run time; `propertyNames: {pattern}` draws
  undeclared names from the pattern instead of filtering lowercase names.
- **Changed:** an explicit `additionalProperties` schema beside declared
  properties is now drawn as undeclared members of a JSON object (it never
  was). This moves the draws of such documents; form bodies keep drawing an
  extra only where `minProperties` needs one.
- **Changed:** `OperationCoverage::skip()` records what `OperationProperty`
  did not exercise — a negative phase with no constructible category, a
  request media type the generator does not draw
  (`ContractSuite::skippedMediaTypes()`). `CoverageReport` carries `skipped`
  (also in `toArray()`/`toJson()`), and a report with a skip is not complete.
- **Changed:** `negativeCoverage()` reports a category as covered only when a
  case can be built for it, not only when a target is found.
- **Changed:** a case header named `Cookie` is in the default redacted set
  beside `Authorization`, `Proxy-Authorization` and `Set-Cookie`; cookie
  parameters stay named one by one in `RedactionPolicy`.
- **Changed:** `UnknownOperation` from a suite selection names the available
  operation keys and says the key is the `operationId`; README documents it
  and names a PSR-17 implementation in Install.

- Made the generator readable for Psalm 7.1 (the `Prefer lowest` floor) as
  well: every schema offset the 7.42 fix read through a guard-ternary now
  states its true type at the source (`@var` on the assignment, typed
  closure parameters) instead of relying on the offset narrowing only the
  newer Psalm performs. No behaviour change.
- Made the case-shape check readable for Psalm 7.24
  (`PossiblyUndefinedArrayOffset`). No behaviour change.
- Made the generator readable for Psalm 7.42: the coverage map keeps its
  union-of-shapes correlation, and the casts and guards the type system
  proves dead (redundant `RedundantCast`/`RedundantCondition` family,
  mixed key domains on case objects) are gone. No behaviour change.

## 0.23.0 — 2026-11-23

- **Changed:** requires `rasuvaeff/openapi-contract` `^0.19`. Draws are unchanged;
  a document whose `$ref`s are percent-encoded is now read instead of refused.

## 0.22.1 — 2026-11-22

- **Changed:** PHP 8.6 is supported: the `php` constraint is widened to
  `8.3 - 8.6` (#177). CI runs PHP 8.6 as a regular matrix entry; the
  backward-compatibility job runs on PHP 8.5.

## 0.22.0 — 2026-11-21

- **Changed (draws).** A `text/plain` or `application/octet-stream` body is
  drawn evenly beside every other media type a request body declares, and
  beside the first JSON one of a response, so an operation accepting JSON and
  `text/plain` exercises both. In 0.21.0 it was generated only where no JSON,
  form or multipart media type was declared. Operations declaring such a pair
  draw differently; others draw what they drew. A raw media type whose schema
  is refused is skipped beside another body and refuses only when it is the
  only one. Negative response body misuse cases keep a JSON base (#175).
- **Added.** A `format` the contract reads as an annotation (`phone`, `byte`,
  `binary`, a format of the document's own) is generated as a plain string,
  `pattern` included, instead of refusing the operation. The answer comes
  from `SchemaCheck::assertsFormat()` (openapi-contract 0.18.0), never from a
  copy of the contract's list; a format the contract asserts and this package
  has no generator for (`iri`, `idn-email`, `json-pointer`, `regex`, …) still
  refuses. On the negative side such an annotation is no longer reported as
  a format without a witness: nothing contradicts it (#168).
- **Changed.** The negative body targets (response `missing-required`,
  `additional-properties` and the body value categories, request body value
  categories) read a type list such as `['object', 'null']` as an object, as
  the generator does: such a schema gains targets, so its negative draws
  differ (#163).
- **Changed (requirements).** `rasuvaeff/openapi-contract` `^0.18`.
- **Internal.** `FormBodies` and `MultipartBodies` split out of
  `RequestCaseArbitrary` (892 → about 400 lines); `ContainerArbitraries::object()`,
  `SchemaArbitraryCompiler::dependencies()` and
  `CompositionArbitraries::mergeAllOf()` split into named steps; one source
  for the map readings of the materializers (`CaseMaps`), the undeclared
  media type of both media type mismatches, the type/enum/const witnesses of
  the parameter and body sides (each side keeps its markers) and
  `SchemaShape::isObject()`. The multipart part header drawn at compile time
  goes through `Probe::first()` with the same seed and budget. Draws of every
  case that existed before are unchanged: the recorded corpus is identical
  apart from the two new zoo operations (#163).
- **Tests.** Zoo operations `contacts.create` (annotation formats on path,
  query with a `pattern`, header, cookie and body) and `memos.create` (JSON
  beside `text/plain`); the zoo property runs 1400 times over 47 operations.

## 0.21.0 — 2026-11-21

- **Added.** `oneOf` over objects told apart by one property — required by
  every branch and pinned with a `const` or an `enum` no two branches share,
  a `$ref` branch read through `$defs` — is generated: a value drawn from one
  branch is rejected by every other one, so no filter is needed. It used to
  be refused as not provably disjoint (#167).
- **Added.** The numeric OAS 3.1 `exclusiveMinimum`/`exclusiveMaximum` are
  generated and contradicted instead of refused: the tighter of a numeric
  exclusive bound and an inclusive one wins, and an integer above a
  fractional exclusive bound starts at the next integer (#166).
- **Added.** `format: hostname`, `ipv6`, `time` and `duration` are generated
  and get a `format` witness; they used to refuse the whole operation (#168).
- **Added.** A declared `minLength`, `minItems` or `minProperties` above the
  64-character or 16-member generation budget raises the budget to it instead
  of being refused (a repeated multipart part too). Under the budget the cap
  is unchanged, so nothing that generated before draws differently. The
  recursion depth stays at three: no keyword declares a minimum depth (#169).
- **Added.** `text/plain` and `application/octet-stream` bodies are generated
  as sent (`encoding: 'raw'`, non-empty UTF-8) on requests and responses:
  opaque without a schema, a string schema's value otherwise (`format: binary`
  read as the annotation), refused under any other schema. They are generated
  where no JSON, form or multipart media type is declared beside them, so an
  operation that generated before draws the cases it always drew (#170).
- **Added.** `ContractSuite::generationCoverage()` says per selected operation
  whether the valid phase can generate it, or the refusal it would raise,
  without drawing (#171).
- **Added.** `NegativeRequestCaseArbitrary::categoriesForOperation()` and
  `anyForOperation()` — every constructible category keyed by name, and their
  union, which `ContractSuite::negativeCases()` now delegates to with the same
  order, weights and draws. The categories, their finders and their order are
  one registry, where they used to be two lists that had to agree (#164).
- **Added.** `NegativeResponseCaseArbitrary::categoriesForOperation()`,
  `anyForOperation()` (the same union as `forOperation()`),
  `coverageForOperation()` and `formatMismatchForOperation()`. **Changed:**
  the `forOperation()` union of a response with a constructible `format`
  target now draws that category as well, so its draws differ from 0.20.0
  (#164, #171).
- **Added.** `ResponseMaterializer::materialize()` refuses a response case
  missing a key, or carrying one of the wrong type, with `InvalidCase` naming
  it, as the request side does; it used to raise a PHP warning (#165).
- **Changed.** Every request body refusal names the operation: a body whose
  `content` is not an object, a `false` schema, a body with no supported media
  type, and the form and multipart refusals now read `Unsupported OpenAPI
  schema generation for operation "op", request body "…": <reason>`. Only the
  message text changes (#161).
- **Internal.** One compile-time probe (`Internal\Probe`, same seed and
  budget) instead of three copies; a shared `Schema`/`Subschema` psalm type;
  the parameter shape imported from the contract's `CompiledParameter`; a
  response target's witness typed as `Witness` (#163, #165).
- **Tests.** Six zoo operations pin the additions end to end
  (`prices.create`, `batches.create`, `hosts.create`, `notes.create`,
  `blobs.put`, `animals.create`); the `openapi-contract` corpus is
  re-recorded with them, every existing case unchanged.

## 0.20.0 — 2026-11-20

- **Changed.** Every refusal is raised by `forOperation()`, never by a later
  draw: a multipart part under a media type the generator cannot write, a part
  `Content-Type` or required part header no HTTP field can carry, a parameter
  that nests an object or a list, and a response header declared as an object
  or a list of containers. They used to surface on the draws that happened to
  include them, without the operation name. The same `UnsupportedGeneration`
  now arrives earlier and placed (`... for operation "op", request body
  "multipart/form-data": ...`); a defect in a part's `Content-Type` or header
  value, which raised `InvalidCase` during generation, is now an
  `UnsupportedGeneration` from `forOperation()` (#156).
- **Fixed.** `allOf` generates for the shapes real documents use: annotations
  (`description`, `title`, `example`, `default`, `x-*`, …) are carried, not
  merged as constraints, so two components with different descriptions
  compose; an assertion beside `allOf` — an OAS 3.0 `nullable` or the hoisted
  `type` of the contract's own form for a 3.1 `$ref` with siblings — joins the
  conjunction instead of refusing it; the same `minimum`/`maximum`/length/count
  bound in two branches is met by the tighter one (#153).
- **Fixed.** The empty value of an `anyOf`/`oneOf`/`if` whose branches declare
  an object and no array is encoded as `{}`, not `[]`; a non-empty value takes
  the branch of its own shape (#154).
- **Fixed.** A bound declared on one side only and lying past the default
  ±1000 window (`minimum: 1900`) takes the other side 2000 away from itself
  instead of refusing the schema; a bound inside the window keeps the window,
  so what generated before generates the same values (#155).
- **Fixed.** A required multipart part header carries its `example`, its
  `default` or `x-openapi`, whichever its schema admits, and otherwise a value
  drawn from the schema at compile time; it used to carry the first of them
  whatever the schema said (#157).
- **Fixed.** `uniqueItems` over an integer item domain wider than the integer
  range no longer throws a `TypeError` (#158).
- **Fixed.** Property names are matched with the contract's own regex wrapper
  (`\x07…\x07uD`): a `~` in `patternProperties` is a character, a non-ASCII
  name is measured in characters, and a pattern PCRE cannot compile is refused
  at compile time (#159).
- **Fixed.** A schema made of annotations only admits any value, like `{}`;
  `enum` and `const` are checked against the keywords beside them, so
  `{integer, maximum: 5, enum: [1, 100]}` draws only `1`, and a `const` or an
  `enum` they leave nothing of is refused (#160).
- **Fixed.** Every exception of the package implements
  `OpenApiPropertyTestingException`, as the README says: a malformed
  configuration argument (base URI, rejection or redaction policy,
  credentials, security requirement, run count, `PROPERTY_*`) throws the new
  `InvalidConfiguration` (an `InvalidArgumentException`), and a valid or
  negative check handed a case of the other kind throws `InvalidCase` (#162).
- **Docs.** `llms.txt` says response headers are written as sent, not
  percent-encoded, and names the `openapi-contract` ^0.16 constraint (#172).
- **Tests.** The zoo gained seven operations with shapes from real documents
  (`composed.create`, `codes.create`, `nullableObjects.create`,
  `years.create`, `annotated.create`, `parts.create`, `owners.create`), each
  pinning one of the fixes above end to end; the `openapi-contract` corpus is
  re-recorded with them (#152).

## 0.19.2 — 2026-11-04

- **Changed.** No code changes. Re-release of 0.19.1: the `v0.19.1` tag
  points at the commit before the release commit, so its `CHANGELOG.md` still
  lists these fixes under `Unreleased`. The code in both tags is the same.

## 0.19.1 — 2026-11-04

- **Fixed.** A decimal `multipleOf` on a `number` no longer generates a value
  above `maximum` near the precision limit: the bound past which the schema is
  refused is now 15 significant digits (`|bound| × 10^decimals > 10^15`), not
  2^53, and the generated indices are clamped to the bounds after rounding to
  the decimal, so a bound one bit off a multiple (`maximum: 3070.7999999999997`
  over `multipleOf: 0.3`) is respected too (#145). Schemas between the two
  limits, which produced invalid cases, are now refused by name.
- **Fixed.** `not: {type: object}` no longer lets an empty object through, and
  `not: {type: array}` no longer drops one: `[]` takes its type from the
  schema that produced it (#146).

## 0.19.0 — 2026-10-11

- **Added.** Bounded constructive generation for `prefixItems`/`contains`
  (including `minContains`/`maxContains`), `dependentRequired`,
  `dependentSchemas`, and `unevaluatedProperties`/`unevaluatedItems` (#157).
- **Added.** Conditional schemas (`if`/`then`/`else`) are generated
  constructively, including boolean and nested branches. Each candidate is
  checked by `openapi-contract`'s `SchemaCheck`; unreachable branches are
  omitted and a conditional with no finite value fails closed (#157).
- **Fixed.** A member under `patternProperties` is now generated against the
   schema of the name it actually lands under. The value was compiled once for
   the whole map, so every name received the schema of whichever name was drawn
   first — an object whose `^a` member carried a boolean and whose `z$` member
   carried a string, which the contract rejects (#157).
- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.16` (in place of
  `^0.15`) for the schema keywords added in 0.16: `prefixItems`, `contains`
  with `minContains`/`maxContains`, `dependentRequired`, `dependentSchemas`,
  `unevaluatedProperties`/`unevaluatedItems` (#157).

## 0.18.0 — 2026-09-29

- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.15` (in place of
  `^0.13`) so downstream projects can adopt the contract's 0.14/0.15
  releases (#137): 0.14 keeps a shared component as one resolution per
  document (the local `{$ref: '#/$defs/…'}` form the generator already
  unfolds since 0.16.0), 0.15 adds `Contract::validateWebhook()` and per-leaf
  body diagnostics — verdicts unchanged. No generator change was needed; the
  one test expectation that moved is the formatter rendering of a body
  member's `actual` (now printed unless the member path looks like a
  credential; wholesale `[redacted]` stays for a whole-body violation at
  `$` and a cookie).

## 0.17.0 — 2026-09-20

- **Changed.** Requires `rasuvaeff/property-testing-core` `^1.0` — the
  engine's stability release, whose surface is that of 0.12.0 — in place of
  `^0.10 || ^0.11`; the dev requirement on `rasuvaeff/property-testing-testo`
  is `^1.0` likewise. Nothing in the generators or the runner changes: the
  release is the constraint, so a project on the 1.0 family can install this
  package beside it. `rasuvaeff/openapi-contract` stays at `^0.13`; this
  package's own 1.0 waits for the contract's.

## 0.16.0 — 2026-09-20

- **Added.** A schema that refers to itself — a tree whose `children` are
  trees — is generated. `rasuvaeff/openapi-contract` 0.13 compiles such a
  schema to `$defs` plus a local `{$ref: '#/$defs/<name>'}` for every
  reference back into the cycle; the generator unfolds the def three levels
  below the root and ends at a leaf where the recursive member is left out —
  an optional property omitted, an array that may be empty left empty, a
  branch of `anyOf`/`oneOf` skipped, a member of an `allOf` inlined as the
  def's body. A def whose only way down is a required member that is the def
  itself has no finite instance and is refused (`recursive schema "…" has no
  finite instance`), as is a def that is an `allOf` member of itself; a
  `$ref` to anything but the schema's own `$defs` is refused by name. The
  JSON body encoder follows the same references, so a nested empty object
  three levels down is still written as `{}`. The zoo gains `tree.create`;
  the recorded corpus grows by its 25 cases.
- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.13`.

## 0.15.2 — 2026-09-19

- **Fixed.** Whether the `number` branch of a `oneOf` admits an integer was
  judged by a copy of the contract's old float `multipleOf` rule; with
  0.12.1 the contract judges on the decimals and the two disagreed on 4670
  of the integers in ±100000 for `multipleOf: 0.7` — the generator kept
  `58254` on the `integer` branch, the contract saw it on both, and a case
  called valid was rejected. The verdict is the contract's now:
  `SchemaCheck::isMultipleOf()` (openapi-contract 0.12.2, required as
  `^0.12.2`). The zoo's `amounts.create` carries `step` (`0.7` beside a wide
  integer branch) and the contract's corpus is re-recorded (#132).
- **Fixed.** A `number` schema whose bound is so wide that its decimal
  multiples need more significant digits than a double holds
  (`|bound| × 10^decimals > 2^53`) fails closed at compile time instead of
  rounding onto a neighbouring decimal that is no multiple; a multiple that
  divides one (`1`, `0.5`, `0.25`) is exempt, every double that wide being
  an integer. A property pins that every generated multiple is one to the
  contract (#133).
- **CI.** `static-analysis.yml` runs `composer rector` on every PR: 0.15.0
  shipped with a rule red in a test its last commit added, and nothing
  before the next PR ran rector.

## 0.15.1 — 2026-09-19

- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.12.1`, which judges
  `multipleOf` on the decimals a message spells rather than on the parsed
  doubles (openapi-contract#151). A decimal multiple is generated as the
  clean decimal it means, always: `64.1`, never `64.10000000000001`. 0.15.0
  emitted the float product wherever the contract's old float path demanded
  it — from about `64` upward for `multipleOf: 0.1` — and 0.12.1 rejects
  that product, as the specification does. The zoo's `precise.get` carries a
  decimal `multipleOf` again and the tests that pinned the agreement no
  longer skip under `ext-bcmath`.

## 0.15.0 — 2026-09-19

The 1.0-readiness review of 2026-09-18 (#117–#129). A minor on 0.x: the
constructor of `ResponseMaterializer` narrows, the `OperationPropertyFailed`
factories take one more argument, the `RequestCaseData` /
`NegativeRequestCaseData` psalm aliases are gone, and case-shape errors are a
type of their own.

- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.12` and
  `rasuvaeff/property-testing-core` `^0.10 || ^0.11` (develops against
  `rasuvaeff/property-testing-testo` `^0.10 || ^0.11`): the compile-time
  probes catch `GenerationExhaustedException` by name, which exists since the
  core's 0.10 contract freeze, so `^0.5`–`^0.9` are no longer accepted. The
  directional schema
  rewrite is delegated to `SchemaCheck::effective()` — this package's own
  copy never recursed into `additionalProperties` — and the request body and
  responses arrive as the contract's typed shapes, so the guards that
  re-checked them are gone.
- **Fixed.** A numeric parameter reached the wire through `(string)`, which
  rounds to `precision=14` and put a different number there for any value
  that needed more digits (`846608010056.187` went as `846608010056.19`). A
  float is spelled the way `json_encode` spells it now. The `multipleOf`
  generator also rounded `k × m` back to the decimal it meant, which from
  about `64` upwards is one ulp away from the product the validator
  computes and tolerates, so a third of the draws for `0.1` were rejected;
  the decimal spelling is kept only where the validator agrees with it.
  Under `ext-bcmath` the contract evaluates `multipleOf` in decimal
  arithmetic and its verdict is its own — openapi-contract#151 (#117).
- **Fixed.** `missing-required` no longer targets a path parameter, and
  `negativeCoverage()` no longer lists it: omitting one leaves the template
  literal in the request target, which a `string` schema accepts, so the
  negative phase failed on any `/{slug}` operation with
  `unexpectedlyValidRequest`. An operation whose only required component is a
  path parameter skips the category and names the reason (#118).
- **Fixed.** `+` stays `%2B` under `allowReserved`: a raw plus in a query is
  a space to the validator and to every SAPI (#119).
- **Fixed.** A form body property with an object schema and `explode: true`
  is generated without undeclared members — its flat `member=value` pairs can
  carry only the declared ones, and an extra landed as a top-level member of
  the body. A nested object whose `minProperties` its declared properties
  cannot meet fails closed at compile time (#120).
- **Fixed.** `oneOf` over an `integer` and a `number` branch was compiled as a
  plain choice between disjoint branches, and half the draws matched both.
  The number branch is generated without integral values, the integer branch
  keeps only what the number branch's bounds and multiple refuse, and a
  number branch that admits every value outside the integer branch fails
  closed. `1.0` is an integer to JSON Schema, and is treated as one (#121).
- **Fixed.** A multipart part declared under a JSON media type carries the
  JSON encoding of its value; `text/*` and `application/octet-stream` parts
  carry it verbatim; any other part media type fails closed instead of
  sending a body the generator cannot vouch for (#122).
- **Fixed.** Three legal documents reached a run-time `GenerationExhausted`:
  a header enum outside ASCII (`isHeaderSafe()` admits obs-text now, as RFC
  9110 and the validator do), a path pattern that always carries a slash
  (probed at compile time and refused by name, as is a header pattern none
  of whose strings survives the wire), and an object whose twelve optionals
  were drawn as independent presence choices against `maxProperties: 1`
  (`minProperties`/`maxProperties` are met by construction: an optional past
  the ceiling is left out, one needed for the floor brought in). `uniqueItems`
  with `minItems` over a bounded integer domain smaller than it fails closed
  at compile time (#123).
- **Fixed.** A header enum member with an interior space (`New York`) was
  refused at compile time although the validator accepts it: a scalar
  header's members are refused only for whitespace at an end or a control
  character, a list or object header's additionally for a comma (#129).
- **Added.** `ContractSuite::redaction(RedactionPolicy)` configures the policy
  every rendering goes through: `reproduce()` by default (its policy
  argument is optional now) and the minimal case `OperationPropertyFailed`
  prints, which used to be the unredacted counterexample JSON.
  `ContractSuite::redact(array $case): array` applies it to a case. The
  READMEs and `llms.txt` claimed `Cookie` was in the default redacted header
  set; it is not, by design since #73, and they say so now (#124).
- **Added.** `OpenApiPropertyTestingException`, an empty marker interface
  implemented by every exception of the package; `InvalidCase`
  (`\InvalidArgumentException`) for a case that does not have the exported
  shape — the materializer and the serializer threw `UnsupportedGeneration`
  for it, which is a document limitation, not a caller error; a
  `Psr15Transport` configuration error is a `SuiteConfigurationError` rather
  than a bare `\LogicException`. `UnsupportedGeneration::forSchema()`
  refusals name the operation and the parameter or body being compiled
  (`Unsupported OpenAPI schema generation for operation "pets.list", query
  parameter "limit": minLength exceeds maxLength`) through
  `inOperation()` (#127).
- **Changed.** The case shape is declared once, on `ContractSuite`
  (`CaseData` with `ParameterMap`, `BodyData`, `PartData`, `MisuseData`), and
  imported everywhere else; the `RequestCaseData` and
  `NegativeRequestCaseData` aliases and the inline copies are gone.
  `checkValid()`, `checkNegative()`, `reproduce()`, `redact()` and
  `RequestMaterializer::materialize()` refuse a case missing a key with
  `InvalidCase` naming it — a hand-written case without `misuse` used to
  raise a PHP warning and pass `checkValid()` (#128).
- **Changed.** `ResponseMaterializer::__construct()` no longer takes the
  `@internal` `JsonBodyEncoder` and `ParameterSerializer` as defaulted
  parameters; it builds them, as `RequestMaterializer` does (#125).
  `CheckFailed::$result` is `readonly`, assigned through the constructor by
  the factories (#126). `OperationPropertyFailed::forCounterExample()` and
  `forExample()` take the redacted case to print as their last argument.
- Zoo: `labels.get`, `sparse.create`, `amounts.create`, `settings.create`,
  `precise.get`; the contract's generated corpus is re-recorded from it
  (openapi-contract#152).

## 0.14.1 — 2026-09-18

- **Fixed.** Valid number schemas now keep exclusive bounds at the adjacent
  IEEE-754 value, including subnormals, instead of stepping by a decimal
  fraction that could cross an entire representable interval.
- **Fixed.** Integer `multipleOf` calculations stay in the native integer
  domain and fail closed at its limits; number multiples whose index cannot
  fit that domain now fail closed too.
- **Fixed.** Multipart per-part content types and encoding headers reject
  invalid field names and CR/LF values before either a case or a PSR-7 request
  is constructed.

## 0.14.0 — 2026-09-12

- **Changed.** Accepts `rasuvaeff/property-testing-core` `^0.10` alongside
  `^0.5`–`^0.9`, and develops against `rasuvaeff/property-testing-testo`
  `^0.10` as well. None of the 0.10 contract freeze reaches this package: it
  never called `FilesystemCorpus::fromEnv()`, reads no `CounterExample::$skips`,
  names neither `GenerationExhausted` nor `PostconditionViolation` in code
  (two comments mention the former by its old name), and types every
  generator as `ArbitraryInterface` — which is exactly what `Gen::*` returns
  from 0.10 on. The suite (866 tests) is green against core 0.10.0 and the
  adapter 0.10.0.
- **Docs.** The requirements line in both READMEs names the constraints
  `composer.json` actually declares: `openapi-contract` `^0.11` (it said
  `^0.8 / ^0.9 / ^0.10` since 0.13.0 moved on) and `property-testing-core`
  `^0.5`–`^0.10`.

## 0.13.1 — 2026-09-12

- **Fixed.** A JSON body property declaring OAS 3.0 `nullable: true` beside
  a bound yielded no body case for any category: `JsonBodyWitness` withheld
  its candidates from the check, on the reasoning that a schema admitting
  `null` promises nothing about what is written over it — but `null` is
  admitted in addition to the declared keywords, and a string longer than
  `maxLength` is no more valid for it. The candidates now go to
  `WitnessCheck` like every other property's, which already approved them.
  Under OAS 3.1 nothing changes: `nullable` is not a keyword there, the
  contract refuses the schema and the check fails closed — spell it as a
  type union containing `null` (#112).

## 0.13.0 — 2026-09-12

- **Added.** `ContractSuite::negativeCoverage()` answers, per selected
  operation, which misuses the negative phase can reach and why it reaches
  nothing where it cannot — computed from the document, without drawing. A
  category was either constructible or silently absent, and nothing told the
  two apart; a green suite looks identical whether a category is generating
  and the application is correctly rejecting it, or the category was never
  constructed. Sampling `negativeCases()` recovers part of the answer but
  cannot prove a negative and cannot say why one is missing, which the
  `skipped` reason does.
- **Changed.** A value category's witness is verified rather than asserted. A
  candidate is kept only when the property's schema rejects it and the same
  schema without the category's keywords accepts it, checked through
  `Contract::accepts()` — the rules that will judge the generated request, not
  a second copy of them. The three hand-maintained lists of mutually-excluded
  keywords are gone with it, and so is their inconsistency: they had different
  contents in each probe and none at all on the boundary probe, and relaxing
  one meant reasoning about keyword interactions by hand.
- **Changed.** Every negative category draws its target among all the eligible
  ones instead of always taking the first. Selection used to be deterministic
  and position-based: an operation declaring `per_page` and `page`, both
  bounded, had all of its `boundary` cases land on `per_page`, and swapping
  the two entries in the document swapped which bound was ever checked —
  drawing more did not help, because it re-drew the same target. The count
  stayed healthy, so only a per-name breakdown revealed that one parameter
  absorbed the whole category. The same applied to `missing-required` across
  required components and to every body value category across a body's
  properties. Targets are listed in declaration order and drawn with
  `Gen::elements()`, so shrinking converges on the first eligible one and the
  minimal counterexample is what the first-match search used to return.
- **Changed.** A `format` refusal names its cause. The probe answered every
  refusal with a bare `null`, which reads the same whether the schema declares
  no format at all — nothing to do there — or declares one this package holds
  no witness for. Those call for opposite responses, and only the second is a
  gap here. The refusal now names the formats no witness is held for, and the
  seven that are supported are documented rather than discoverable only by
  reading `private const`.
- **Changed.** `rasuvaeff/openapi-contract` is required at `^0.11`, for
  `Contract::accepts()` and `Operation::$dialect`.
- **Fixed.** A `format` declared beside a `minLength`/`maxLength` bound yields
  a `format` case whenever the fixed witness fits the window. `format: email`
  with `maxLength: 255`, the most common string shape in a real document, used
  to get neither a `format` case nor a `length` one, because each probe
  refused on the other's keyword; `'not-an-email'` is twelve characters and
  provably violates only the format.
- **Fixed.** `enum` and `const` offer typed alternatives, so an `enum` of
  integers or a `const` beside a `maxLength` keeps its category. The single
  marker string those categories used to write contradicts the type as well as
  the enum, and is longer than a short string bound — which the verification
  now catches, and which the alternatives answer.
- **Fixed.** An over-long array witness is built from values the `items`
  schema admits, drawn from the item schema when no fixed filler fits. A list
  of `null`s contradicts typed items as well as `maxItems`, so what the
  `length` category produced for an array body was never the pure length
  mismatch it recorded.
- **Fixed.** A JSON body property whose name is a decimal integer — `"12"` —
  is a witness candidate on both sides. PHP stores such a name as an `int`
  array key, and `JsonBodyWitness::candidates()` kept only string keys, so the
  seven request body value categories and the response body categories never
  contradicted it and an operation whose only constrained property is numeric
  had no constructible body value category at all. The response side now
  writes the witness with `array_replace()` for the same reason:
  `array_merge()` renumbers integer keys, so the write landed under a fresh
  index and left the declared property untouched.

## 0.12.1 — 2026-09-12

- **Fixed.** `additionalPropertyForOperation()` and
  `mediaTypeMismatchForOperation()` are built on the valid cases carrying the
  JSON media type their target was found under. Since 0.9.0 a body declared
  under several media types is generated under each of them, so a body
  offering `application/json` beside `multipart/form-data` or
  `application/x-www-form-urlencoded` produced draws with parts (or form
  fields) and no JSON value. The additional-property case then threw
  `LogicException` out of `Gen::map()` on a multipart draw and relabelled a
  form body as JSON on a form draw; the media-type case sent an empty body
  instead of the schema-valid one it promises to keep. `ContractSuite` weights
  both categories in, so `OperationProperty` over such an operation aborted
  with the exception rather than reporting anything about the document.
  `malformedJsonForOperation()` is deliberately left unfiltered: it replaces
  the body wholesale and never reads the drawn value, so every draw is as good
  a base as a JSON one.

## 0.12.0 — 2026-09-12

- **Changed.** The seven value categories of `NegativeRequestCaseArbitrary` —
  `type`, `enum`, `const`, `boundary`, `length`, `format` and `pattern` —
  target optional parameters as well as required ones. Each writes its invalid
  value into the case, so a parameter the valid case leaves out is carried by
  the negative one, and the contract judges a present optional parameter by
  its schema exactly as it judges a required one; only `forOperation()`
  (`missing-required`) still needs a required component. Pagination and
  filtering are usually declared optional, so a document shaped that way had
  no constructible `boundary`, `type`, `format` or `pattern` case at all. An
  operation that gains its first constructible category through this now runs
  the negative phase of `OperationProperty`, and an application that accepts
  an out-of-range optional parameter is reported by it (#93).
- **Added.** `pages.get` in the zoo: pagination and filtering with every
  constrained parameter optional, one per value category, which gives the
  recorded corpus the `const`, `format` and `pattern` kinds it had no source
  for.
- **Added.** Seven body value categories on `NegativeRequestCaseArbitrary` —
  `bodyTypeMismatchForOperation()`, `bodyEnumMismatchForOperation()`,
  `bodyConstMismatchForOperation()`, `bodyBoundaryMismatchForOperation()`,
  `bodyLengthMismatchForOperation()`, `bodyFormatMismatchForOperation()` and
  `bodyPatternMismatchForOperation()` — overwrite one top-level property of
  the required JSON body (or its scalar root, `$`) with the witness its schema
  provably rejects and record the parameter kind with
  `misuse.location = 'body'`. A `format: email` or a `pattern` on a body
  property had no negative case at all before: only the body as a whole did.
  The request-direction schema is searched, so a `readOnly` property is never
  targeted; a body declared under several media types is mutated on its JSON
  alternative only. `ContractSuite::negativeCases()` weights the seven
  alongside the existing categories, so an operation whose only constraints
  live in its body now runs the negative phase of `OperationProperty` (#94).
- **Added.** `profiles.create` in the zoo: one constrained top-level body
  property per value category, which puts the body kinds into the recorded
  corpus.
- **Internal.** The response side's body witness search moved out of
  `ResponseTargets` into `JsonBodyWitness`, shared with the request side; the
  response categories are unchanged.

## 0.11.0 — 2026-09-12

- **Changed.** Accepts `rasuvaeff/property-testing-core` `^0.7`, `^0.8` and
  `^0.9` alongside `^0.5` and `^0.6`, and develops against
  `rasuvaeff/property-testing-testo` `^0.9`. None of the engine's breaks on
  that stretch reach this package: it passes no generator into
  `Gen::oneOf()`/`Gen::elements()` (0.9), no delimited pattern into
  `Gen::regex()`/`Gen::stringMatching()` (0.9), builds no `CounterExample`
  argument that 0.10 renames, and reads none of the counters 0.8–0.9
  redefined. The suite is green against every line it declares.

- **Changed.** Accepts `rasuvaeff/openapi-contract` `^0.10` alongside `^0.8`
  and `^0.9`. 0.10 bounds what a document expands into (`Limits::$documentNodes`,
  which the generator never builds documents large enough to reach) and finds
  operations through a route index instead of a scan; neither changes how a
  document compiles or how a message is judged, and this suite is green against
  every line it declares.

- **Changed.** Accepts `rasuvaeff/openapi-contract` `^0.9` alongside `^0.8`.
  0.9 narrows the contract's public surface — `Operation::__construct()` is
  `@internal` and the byte budgets moved from `Contract::MAX_*` constants to a
  `Limits` object — without changing how documents compile or how messages are
  judged, so this suite passes against both lines and both stay supported.
- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.8`. That release
  refuses documents 0.7 accepted — an unreadable subschema, a parameter
  declared twice, a boolean written as a string — and reads several things
  differently: `$ref` siblings by dialect, a `content` map by specificity, a
  trailing slash as part of the path, a repeated parameter as a violation. The
  generator builds documents this package controls, so nothing here changed
  with it; the constraint moves so that `--prefer-lowest` exercises the
  compiler this suite is written against.

- **Internal.** Two tests built documents `rasuvaeff/openapi-contract` no
  longer accepts, so this suite went red against its development branch while
  staying green against the release. The shared multipart fixture is a document
  that compiles again, and the malformed header declarations it carried — a
  value that is not an object, a name that is not a string — moved to a test
  that hands the generator an `Operation` built by hand, which is the only way
  such a shape can still reach it. `rejectsAPartContentTypeMismatchItCannotConstruct`
  builds its operation the same way, so every dataset reaches the refusal it
  is named for.

- **Internal.** A `Contract dev-master` job runs this suite against the
  contract's development branch on every relevant pull request. It does not
  gate the build — that master may legitimately be ahead of what this package
  supports — but the day it goes red is the day to look, instead of finding out
  at release time.

## 0.10.0 — 2026-09-05

- **Added.** `NegativeRequestCaseArbitrary::partContentTypeMismatchForOperation()`
  (#80): the valid multipart body with one required part sent under a media
  type its `encoding.contentType` does not allow. It is the only category that
  can see a validator reading that keyword and ignoring it — neglecting it is
  fail-open, so every valid case passes either way, and the recorded corpus in
  `openapi-contract` replayed green against a validator that ignored it. A part
  without a declared `contentType`, an optional part, and a part declaring a
  wildcard are skipped for the next declared part, and an operation left with
  no candidate fails closed — as does a body that can travel as more than one
  media type, since which one a valid case carries is a generation choice — so
  the case never claims a contradiction it does not carry.

- **Changed.** A header parameter is written as it will be read: verbatim, not
  percent-encoded, on both the request and the response side
  (openapi-contract#66). Encoding one put a string on the wire that no client
  sends and that the validator now reads as a different value. Generated
  header strings stay inside what an HTTP field value may carry — printable
  characters, no whitespace at either end, and no comma when the style needs
  it to separate members — because reading a header as sent leaves nothing to
  escape a delimiter with. A hand-written case carrying a CR or an LF is
  refused as `UnsupportedGeneration` naming the header, rather than
  percent-encoded into something harmless or handed to a PSR-7 implementation
  to reject in its own words.
- **Added.** `headers.get` in the zoo: a scalar, a list and an exploded object
  header, so the round trip a validator and a server have to agree on is
  proven rather than assumed. It could not be proven before — the whole zoo
  had no header parameter, and both sides percent-encoded, so they agreed with
  each other and with nobody else. The differential fixture gets its header
  parameter back for the same reason: the disagreement it was excluded for is
  settled, not pinned.
- **Fixed.** A generated multipart text part no longer carries leading or
  trailing whitespace. RFC 2046 puts the part body between the blank line and
  the next delimiter and says nothing about trimming it; the parsers in the
  wild trim anyway, so a part whose value is only a carriage return came back
  as the empty string and any other value quietly lost its padding — the
  handler receiving a value the client did not send, which is the same failure
  as the query `+`. Found by the league differential on a seed the local runs
  had not drawn, four times in six thousand; the shape itself is pinned as its
  own case rather than removed from sight. Which way league falls on it is a
  property of its parser's minor version — riverline 2.0.3 reads the bytes,
  later ones trim — so the pin asserts our reading and the agreement on the
  shape the generator does emit, not a verdict that is true only of today's
  lock file.
- **Requires** `rasuvaeff/openapi-contract` `^0.7`.

- **Added.** Three zoo operations carrying the document forms last month's
  findings lived in, and a document accessor beside each contract so those
  forms can be recorded into a portable corpus: a 3.0 body with a boolean
  `additionalProperties`, a JSON body whose property names are decimal integers,
  and a multipart body with `encoding.contentType`. Verified against the
  pre-fix validator — replaying the recorded corpus on `openapi-contract`
  0.5.1 rejects a `bounded.create` document outright and fails a valid
  `numeric.create` body, which is the point of recording it.

- **Added.** A differential against `league/openapi-psr7-validator` fed by the
  generator. `openapi-contract` has compared verdicts with league from the
  start, but from a hand-written corpus, so it could only disagree about
  requests someone thought to write down; this package produces requests nobody
  thought of. Both readers are handed the same document and the same bytes: a
  generated valid case both must accept, and a case built to violate exactly
  one thing that neither may let through. The document is deliberately narrower
  than the zoo — a differential is informative only on the intersection of what
  two implementations claim to support, and outside it degenerates into a list
  of the other library's limitations. What is left out is recorded with its
  reason, including the one live disagreement it found: a header parameter is
  RFC 6570 simple expansion to us and opaque bytes to league, so `%C4%8B` is one
  character against `maxLength` on one side and six on the other. That case is
  pinned rather than generated. Verified by reverting the query decoder in the
  installed contract: the property turns red and names the parameter.

- **Added.** A test that asks the one question neither package can answer
  alone: does the application behind the validator receive the value the
  generator recorded? A case is generated, materialized, validated, and then
  sent through `Psr15Transport`, which reads it the way `parse_str()` and the
  SAPI do — and all three readings have to agree. A validator whose reading of
  the wire is not the server's reading passes requests the application will
  mishandle, and that is precisely how a `+` in the query stood as a literal
  plus to the validator and a space to every SAPI for the life of the package.
  The half of the question a generator cannot ask — wire forms a client sends
  and a generator never emits, always percent-encoded as it is — is covered by
  a raw-wire data provider beside it. Verified by reverting the fix in the
  installed contract: the corresponding case turns red.

- **Fixed.** `RedactionPolicy::cookies` does something (#73). The `Cookie`
  header was redacted wholesale by the default header set, so a policy naming a
  cookie and one that did not produced byte-identical output — the option was
  inert. It was also defending the wrong thing: the reproducer never applies
  credentials, by construction, so what it hid was the case's own generated
  data. `cookie` is out of the default set; a named cookie is redacted and the
  rest of the header stays readable. `authorization`, `proxy-authorization` and
  `set-cookie` stay wholesale, because a header arrives as one opaque string
  and its name is all there is to judge it by.
- **Changed.** `minMsi` is 92 rather than 93, against a measured 93.05% (#75).
  A gate set at the current score has no headroom: adding source code adds
  mutants, some equivalent by construction, and the score falls before any test
  can be written to stop it. Two changes in one wave failed the gate on nothing
  but equivalent mutants they had introduced. The alarm the gate exists for — a
  real drop of ~36 killed mutants — still fires; the noise does not.

## 0.9.0 — 2026-09-05

- **Fixed.** `spaceDelimited` and `pipeDelimited` query parameters generate
  again (#58). The serializer refuses a value carrying the style's own
  separator — the style has no escape for it — but nothing constrained the
  generated strings, and `Gen::stringOf()` draws from printable ASCII, which
  contains both a space and a `|`. Four materializations in five aborted with
  an error that cannot shrink and never reaches the corpus. The alphabet is
  narrowed at compile time instead, an unusable `enum` member is dropped and a
  `const` fails closed; the run-time filter now only guards a `pattern`, whose
  alphabet neither can see. Measured over 200 runs, the abort rate goes from
  163/200 and 144/200 to 0.
- **Fixed.** `allowReserved` no longer changes what the wire says (#59). The
  reserved set is style-aware: a character the chosen style uses as a separator
  stays percent-encoded, so a form list carrying a comma is no longer read back
  as two items. Across every style, explode and value shape — 212 combinations
  serialized here and parsed by `openapi-contract` — the round trip went from
  12 broken to none. The flag is also applied where the specification defines
  it, `in: query`, rather than everywhere but the path.
- **Fixed.** A parameter whose type is an OAS 3.1 union containing `null`
  generates (#62). A parameter travels as text and has no representation for
  the null branch, which is why 3.0 `nullable` is dropped; the 3.1 spelling was
  not, so a free-form `type: ["object", "null"]` reached the generator and the
  wire conversion then rejected the map it produced. `Internal\SchemaShape`
  reads a type union as membership rather than identity, which is what it
  exists to decide in one place.
- **Changed.** Requires `rasuvaeff/openapi-contract` `^0.6`, which fixes the
  contract-side halves of this wave — among them OAS 3.0 documents using a
  boolean `additionalProperties`, and properties that were silently not
  validated at all.
- **Internal.** The zoo gains `delimited.get`, `reserved.get` and `unions.get`,
  and `ZooContracts::suite()` derives its selection from `VALID_OPERATIONS`
  instead of repeating it — an operation added to one list and not the other
  was selected nowhere, and the property that exercises it aborted before it
  could say why.


- **Fixed.** A required multipart array property is generated non-empty (#60).
  An empty array became zero parts, and a multipart entity with no parts is not
  one — RFC 2046 §5.1.1 requires at least one, and `openapi-contract` rejects
  the payload with `request.body.decode`, as does
  `league/openapi-psr7-validator`. About 9% of runs therefore broke the
  invariant this package states about itself: a materialized valid case must
  pass `Contract::validateRequest()`. Form bodies already forced a required
  container non-empty; multipart does now too. Measured over 80 runs, empty
  bodies go from 7 to 0.
- **Fixed.** Every supported request body media type is generated, not only the
  first one recognised (#66). A body declaring `application/json` beside
  `application/x-www-form-urlencoded` was always exercised through one of them,
  so the other was declared and never sent.
- **Internal.** The zoo gains `uploads.create` and `dual.create`, and the
  end-to-end property gates on both media types of the dual body actually being
  chosen.


- **Fixed.** A property whose name is numeric is generated, materialized and
  serialized (#61). PHP normalizes the array key `"2020"` to an integer, and
  every place that read a member name checked `is_string()`: the compiler
  dropped such a property from the generated object, and the JSON and form
  encoders refused the case outright — with a message saying `properties` must
  be an object, which it was. The name is cast back where it goes on the wire,
  which is the only place PHP can carry it as a string.
- **Fixed.** `array_merge($result, [$key => $value])`, the idiom used to quiet
  psalm's `MixedAssignment`, is replaced by `array_replace` (#65).
  `array_merge` renumbers integer-like keys, so the very names the fix above
  restores were the ones the idiom lost: `['5' => 'a', '3' => 'b']` came out as
  `[0 => 'a', 1 => 'b']`. Where the value's type can be stated instead, it is —
  a precise return type removes the warning at its source, which is what
  `openapi-contract` did for the same idiom.
- **Fixed.** `Internal\DirectionalSchemas` drops the last property together
  with `properties` itself, as `openapi-contract`'s effective schema does, and
  its docblock now describes what it does rather than what the contract used to
  (#67). An empty `properties` forbids nothing, so the two readings agreed in
  effect — but the sentence claiming they were identical was not true, and a
  reader following it drew the wrong conclusion.

- **Fixed.** `RedactionPolicy::bodyPaths` applies to form and multipart bodies,
  not only JSON (#63). It was a silent no-op for two of the three encodings, in
  a feature whose only job is to keep a secret out of the reproducer: a
  `password` field of a form body was rendered in full in the curl command.
- **Fixed.** A redacted parameter keeps its shape (#64). The marker replaced
  the whole value with a string, so `deepObject` — which requires an object —
  and the delimited styles — which require a list — could no longer be
  serialized: `reproduce()` threw, and the caller printed
  `(no reproducer: …)`. Protecting a secret removed the reproducer for exactly
  the failure it was needed on. A string is redacted to a string, a list to a
  single-element list, an object to an object with redacted values.

- **Fixed.** A query credential that an exploded object query parameter would
  swallow fails closed instead of silently changing the request (#68). The
  parameter's style claims every pair a sibling parameter does not, so the
  credential became one of its members: the operation was exercised with a
  value other than the case recorded, and where the object is constrained the
  case this package had called valid came back reported as invalid. OpenAPI
  leaves that ambiguity to the style, so there is nothing to resolve — the
  honest answer is to name both and stop, rather than send a request that means
  something else.
- **Changed.** An anonymous security alternative — the empty requirement object
  OpenAPI uses for "authentication is optional" — is a fallback rather than the
  first choice (#69). Taken as soon as it was seen, and it usually is listed
  first, it meant the suite never exercised the authenticated path of such an
  operation at all. An alternative the provider can satisfy is preferred; the
  anonymous one answers only when none can.

- **Internal.** The zoo's end-to-end property runs 900 cases rather than 450.
  Its `Classify::cover` gates are absolute fractions of a mixed population —
  each names a condition only one zoo operation can satisfy — so every
  operation added to the zoo dilutes all of them. At 450 over 16 operations one
  gate landed a tenth of a point under its threshold purely on the draw.

**Known limit.** An object whose member names run 0, 1, … without a gap cannot
be told from a list in a JSON-compatible PHP value, and a list is exactly what
a negative case sends when it means to violate an object schema. That shape
stays encoded as an array; it is pinned by a test so the limit is a decision
rather than a surprise.

## 0.8.0 — 2026-09-04

- **Breaking.** `RequestMaterializer`, `RequestCaseArbitrary` and
  `ResponseCaseArbitrary` no longer accept their `@internal` collaborators as
  constructor parameters (#53). Every one had a default and nothing in the
  package, its tests, its examples or its documentation ever passed one, so no
  documented usage changes — but the signature published a type the package
  does not support overriding. `RequestMaterializer` keeps `$baseUri`, now its
  third parameter; `withBaseUri()` is the documented way to set it either way.
- `SecuritySelector` is `@api`. It was marked `@internal` while the README
  showed a snippet constructing it to materialize a request outside a suite;
  the snippet is the contract, and the class only ever exposed public types.
- The seven parameter misuse categories of `NegativeRequestCaseArbitrary` no
  longer restate the path/query/header/cookie handling and the full case shape
  once each: one `parameter()` helper writes the target's value through a
  single location map, and one imported psalm type describes the case. A
  location can now be mishandled in exactly one place.
- Helpers that were carried verbatim in several classes are shared:
  `MediaType` (normalization and the JSON test, nine call sites),
  `SchemaShape` (array/object schema, three copies), `WireValue` (the scalar
  wire spelling, four copies with four different failure wordings), and
  `ConstructibleCategories` (drop the misuse categories a document does not
  admit, then choose uniformly — two copies).
- `ResponseCaseArbitrary` discovers the JSON media type of a response once
  instead of once per caller; each caller still words its own "no JSON media
  type" failure.
- Removed a re-check of `is_string()` in `ContainerArbitraries` that the loop
  above already enforced, and the single-use `withValue()` wrapper in
  `RequestMaterializer`.
- README (EN/RU) carries the sections the package conventions require:
  Requirements, Examples, Development and License, plus the `llms.txt` pointer
  and a Psalm-level badge.
- `examples/README.md` lists the scripts as a table and says how to run them.

## 0.7.0 — 2026-09-04

- Requires `rasuvaeff/openapi-contract` `^0.5` (was `^0.4`), which closes the
  same review's ten warnings. The oracle is correspondingly stricter and more
  accurate: header list values lose the whitespace around their separator, a
  boolean `schema: false` rejects instead of accepting everything, `multipart`
  honours `encoding.explode`, an OAS 3.1 type union is read as the shape it
  declares, and parameter diagnostics point at the declaration that carries
  them. Body values are redacted from rendered diagnostics, which `CheckFailed`
  passes through — a `CheckFailed` message no longer shows a body's `actual`.

- The negative const witness never collides with the const it contradicts.
  `constMismatch()` used a fixed literal, so a parameter declaring that literal
  as its `const` got an "invalid" value that was in fact valid. `enumMismatch()`
  already walked away from the collision; the const side now agrees.
- An unsupported media type no longer hides the request-body examples declared
  after it. `content` is a map, and giving up on the first entry this phase
  cannot encode lost every JSON example a document happened to list after a
  multipart body.
- A decimal `multipleOf` no longer accumulates float error: `3 * 0.1` was
  emitted as `0.30000000000000004`. Our own oracle tolerates that, but a server
  checking `fmod` without a tolerance does not, and the resulting failure lands
  on the user's API rather than on the generator. The product is rounded back to
  the precision the multiple itself carries.
- A `pattern` that cannot satisfy its length window fails closed at compile
  time, naming both constraints, instead of exhausting `Gen::filter()` mid-run.
  The package's own rules call a run-time `GenerationExhausted` a defect; the
  probe is deterministic and twice the retry budget the filter would have had,
  so a window it cannot hit is one the filter would have exhausted anyway.

## 0.6.0 — 2026-09-04

- `ParameterSerializer` emits the wire format the specification declares for
  `label` and the delimited styles (#45), matching the parser fix in
  `rasuvaeff/openapi-contract` 0.4.0 — which this package now requires
  (`^0.4`, was `^0.3`). An unexploded `label` array is comma-separated
  (`.blue,black,brown`), not dot-separated; `spaceDelimited` emits the
  separator as `%20`, since a raw space is not a legal URI character. The two
  packages carried mirror-image bugs, so they agreed with each other and every
  generated request was accepted by the oracle while no conforming server would
  have taken it. Generating a list item that contains its own separator now
  fails closed as `UnsupportedGeneration`: the styles have no escape for one,
  so such a value has no representation on the wire.
- An optional `multipart/form-data` request body generates instead of throwing
  `LogicException` from inside the arbitrary (#41). The "body present" branch of
  an optional body wrapped the generated body and read its shape back, and that
  read accepted the `json` and `form` encodings only — multipart carries `parts`
  rather than a `value`. The optional form now picks between the body arbitrary
  and no body at all, so nothing re-reads a shape the generator just built.
  Every multipart fixture declared `required: true`, which is why the hole was
  invisible.
- A negative type-mismatch witness is built only for a parameter with a single
  declared type (#42). An OAS 3.1 union admits every type it lists, so
  `not-null` is a valid value for `["string", "null"]` — the "invalid" case was
  valid and falsified the whole negative phase. `ResponseTargets` already
  required a single type; the parameter side now agrees.
- The JSON body encoder reads the `additionalProperties` schema for a key
  outside `properties` (#43). Losing it encoded a nested empty object as `[]`
  instead of `{}`, and the contract correctly rejected the result — surfacing as
  `invalidGeneratedRequest` on a valid contract.
- `allOf` merges OAS 3.0 `nullable` as an intersection (#44): null is generated
  only where every branch admits it. Merging it as an ordinary last-write key
  let `{type: string, nullable: true}` next to `{type: string, minLength: 3}`
  generate `null`, which the second branch rejects. A branch omitting `nullable`
  now counts as `nullable: false`, which is what OAS 3.0 means by it. The OAS
  3.1 spelling of the same shape (`type: [..., "null"]` in one branch only)
  already failed closed as conflicting types.

## 0.5.0 — 2026-09-03

- Requires `rasuvaeff/openapi-contract` `^0.3` (was `^0.2.1`, no longer
  supported). `ContractSuite::checkValid()` and the reproducer now see the
  contract's response header value validation (`response.header.schema`,
  `response.header.serialization`, `response.header.unsupported`) — a
  server answering `X-RateLimit-Remaining: banana` for a `type: integer`
  header is reported instead of passing. Documents whose
  `components.securitySchemes` lack a supported `type` or a field the type
  requires no longer compile (`InvalidContract`). Generated responses keep
  validating: every materialized response header survives the contract's
  `simple`-style decoding.

## 0.4.0 — 2026-09-03

- `Psr15Transport` no longer consumes a non-seekable request body before the
  handler sees it (#36). A body that needs no parsing is not read at all: a
  seekable stream is rewound, a non-seekable one is passed through untouched.
  A form or multipart body on a non-seekable stream is buffered into a fresh
  seekable stream through the `StreamFactoryInterface`; without one the
  transport throws `LogicException` instead of handing over an exhausted
  stream. Previously every body was read up front and a non-seekable stream
  reached the handler at EOF.
- Requires `rasuvaeff/property-testing-core` `^0.5 || ^0.6` (was `^0.4`, no
  longer supported) and, for development, `rasuvaeff/property-testing-testo`
  `^0.7` and `rasuvaeff/understudy-testo` `^0.2` (understudy core `^0.5`).

## 0.3.0 — 2026-09-03

- String path parameters no longer break route matching (#27): every string
  of a path value is generated non-empty and without `/` or `\` at any
  nesting level, `enum` members no template segment can carry are dropped
  (an all-unsafe enum or const fails closed), and a `uri`/`uri-reference`/
  `url` path format fails closed at compile time.
- `readOnly` properties are no longer generated into request bodies (#28):
  `Internal\RequestSchemas` mirrors `ResponseSchemas` for the request
  direction (JSON, form and multipart bodies), and document examples lose
  their `readOnly` members the same way.
- OAS 3.0 `nullable` parameters never travel as the string `null` (#29):
  `nullable`, `null` enum members and a `null` const are dropped from
  parameter schemas at every nesting level (null is the absent branch of an
  optional parameter).
- `allOf` merge fails closed when a branch bounding `additionalProperties`
  does not declare every property a sibling branch adds (#30); the merged
  generator is checked against the contract validator in the test suite.
- Declared non-JSON responses (`text/plain`, `application/octet-stream`, …)
  are no longer red on every trial (#31): requires `rasuvaeff/openapi-contract`
  `^0.2.1`, which treats them as opaque or validates the raw payload against
  a string-typed schema; only `response.body.unsupported` remains a
  violation.
- `Psr15Transport` populates the server request like the SAPI (#32):
  `queryParams`, `cookieParams`, `parsedBody` for form-urlencoded and
  multipart bodies, and `uploadedFiles` for multipart parts with a filename
  when a `StreamFactoryInterface` and an `UploadedFileFactoryInterface` are
  passed as the new optional fourth and fifth constructor arguments. The
  materializer emits `filename="<part>"` for binary multipart parts.
- Unsatisfiable schema combinations fail closed at compile time instead of
  exhausting the generator at run time (#33): `pattern` combined with an
  asserted `format`; a length window outside the format's length band
  (including `maxLength: 0`); `uniqueItems` over a finite item domain smaller
  than `minItems`; a `not` type predicate covering every declared type.
  Fractional bounds on integers now round inward instead of failing, and an
  open number bound steps inside by a quarter of a narrow window instead of a
  fixed 0.1.
- Response headers are serialized with the `simple` style (#34):
  percent-encoded values, lists joined with commas, so control characters no
  longer throw from the PSR-7 factory and commas inside an item survive.
- Fail-closed strictness: the direction views no longer drop malformed
  `properties` entries silently; the compiler reports them as before.
- `SchemaArbitraryCompiler`, `SecuritySelector`, `RequestReproducer` and
  `DocumentExamples` are now `@internal`; reach them through
  `RequestCaseArbitrary`/`ResponseCaseArbitrary` and `ContractSuite`.
- README: supported schema keyword matrix, transport parsed-body semantics,
  and a note that generated traffic targets the document's own `servers`.
- Dev/packaging: `minimum-stability: dev` removed; `testo/testo` `^0.10.39`.

## 0.2.1 — 2026-09-02

- Operation coverage report: `OperationCoverage` attached with
  `ContractSuite::coverage()` records every exercised operation and observed
  response status; `coverageReport()` yields a `CoverageReport` with
  `selected`/`covered`/`uncovered` keys in selection order and the
  per-operation status distribution, stable `toArray()`/`toJson()`, and the
  opt-in `assertComplete()` gate throwing `CoverageIncomplete`. Statuses are
  diagnostics only; the record is process-local by design.

## 0.2.0 — 2026-09-01

- Generate `application/x-www-form-urlencoded` and `multipart/form-data`
  request bodies: form cases keep the logical object value and serialize with
  the form-style Encoding Object semantics; multipart cases carry
  deterministic boundaries and data-only scalar/binary parts (binary as
  base64), with per-part content types and required Encoding Object headers.
  Nested multipart objects and arrays fail closed.
- `Credentials` accepts plain strings alongside `list<string>` in its header,
  query, and cookie maps and normalizes the public properties to lists.
- `Psr15Transport` gained an optional `afterRequest` reset hook, executed
  exactly once in `finally` — including when the handler throws — with the
  Yii `StateResetter::reset()` recipe documented and a runnable example.
- `PROPERTY_DB` regression corpora resolve directories and `redis://` DSNs
  with the same semantics as the property-testing adapters (prefix, lazy
  ext-redis/predis clients, fail-closed unsupported schemes).
- Internal: dead generator code removed and the negative-category and
  schema-compiler god classes decomposed into `Internal\Negative\*` and
  `Internal\Compile\*`; no public API change from these.
- Stop generating `null` for `nullable: true` schemas whose `enum` does not
  list `null` (and for a non-null `const`): the validator rejects such a
  null, so the valid phase produced provably invalid values. Found by the
  payments-stripe response-contract fixture on a nullable refund `status`.
- Generate expected provider responses for API-client tests:
  `ResponseCaseArbitrary::forOperation(Operation, int $status)` produces
  JSON-compatible, corpus-safe response cases for the Response Object the
  status resolves to (exact → `NXX` → `default`, via the new
  `Operation::responseFor()` of `openapi-contract` 0.2), with required
  headers always present and `writeOnly` properties left out;
  `ResponseMaterializer` builds the PSR-7 response.
  `NegativeResponseCaseArbitrary` adds the constructive invalid categories
  `undeclared-status`, missing required header, and body
  `missing-required`/`type`/`enum`/`const`/`boundary`/`length`/`pattern`/
  `additional-properties`/`media-type`/`json-syntax` (top-level object
  properties or the scalar/array body root), each provably invalid under
  `Contract::validateResponse()` with misuse metadata that survives
  shrinking.
- Render complete contract diagnostics: `CheckFailed::invalidGeneratedRequest()`
  and `exchangeViolations()` keep the structured `ValidationResult` in the new
  `$result` property and format every violation through `openapi-contract`'s
  `ValidationResultFormatter` (operation, code, location, instance path, spec
  pointer, bounded expected/actual, sensitive actual values redacted) instead
  of a one-line summary of the first violation; `OperationPropertyFailed`
  carries the full text as its cause.
- Run the document's `example`/`examples` as the deterministic example phase:
  `DocumentExamples` / `ContractSuite::exampleCases()` derive one named valid
  case per example name across parameters and the request body (plus an
  `example` case for unnamed ones, with schema-level `example`/`examples[0]`
  fallbacks), and `OperationProperty::check()` runs them before corpus
  replay and the random phase under every seed. A failing example throws
  `OperationPropertyFailed` with the new `$example` property, the case
  unshrunk, and the curl reproducer; an example violating its own schema is
  reported as a document defect instead of being skipped.
- Fix form and multipart request bodies without an Encoding Object failing
  closed: an absent `encoding` arrived as an empty array and was rejected as
  a list. Form and multipart generation is now checked against the core
  oracle by property tests, which also pinned: an empty array/object has no
  form-style wire form (RFC 6570), so the materializer omits such a
  parameter or form property and required array/object parameters and form
  properties are generated non-empty; multipart part content types follow
  the item schema's OAS default, and nested multipart arrays fail closed as
  `UnsupportedGeneration` like nested objects.
- Require `rasuvaeff/openapi-contract` `^0.2`.
- Materialize requests against the operation's first effective server
  (`Operation::$servers`): a relative server yields a path-only, host-agnostic
  URI, an absolute server yields an absolute URI with substituted variable
  defaults, so documents with base paths or multiple hosts generate requests
  the same contract matches. `RequestMaterializer::withBaseUri()` /
  `ContractSuite::baseUri()` replace the declared server with an explicit
  base URI for in-process or consumer environments; an absolute override that
  contradicts every declared server fails closed with
  `request.server.mismatch` before transport. Hand-built `Operation`s without
  `servers` keep using `serverBases[0]`.
- Constructive `pattern` negative category:
  `NegativeRequestCaseArbitrary::patternMismatchForOperation()` searches a
  counter-witness among bounded alphabet samples and mutations of an accepted
  value, using the pattern itself as the `preg_match()` oracle, and fails
  closed on a PCRE error or an exhausted candidate/time budget.

## 0.1.0 — 2026-08-29

- Initial release: data-only OpenAPI request-case generators with a fail-closed
  schema support matrix, PSR-17 materialization of OpenAPI 3 parameter styles
  and JSON bodies, and pre-transport validity oracles.
- Ten constructive negative categories with misuse metadata and
  misuse-preserving shrinking.
- Framework-neutral `ContractSuite`: explicit operation selection, a double
  opt-in for unsafe methods, transports, credentials selection, no-5xx checks,
  opt-in `RejectionPolicy`, and a redacted curl reproducer.
- `OperationProperty`/`OpenApiOperations` runner surface working unchanged
  under Testo and PHPUnit 11.5–13, with `PROPERTY_RUNS`/`PROPERTY_SEED`/
  `PROPERTY_DB` environment parity.
