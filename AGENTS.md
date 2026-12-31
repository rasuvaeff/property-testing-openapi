# AGENTS.md — property-testing-openapi

Guidance for AI agents working on this package. Read before changing code.

## What this is

This package generates data-only OpenAPI request cases and materializes them
as PSR-7 requests, in namespace `Rasuvaeff\PropertyTesting\OpenApi`,
published as `rasuvaeff/property-testing-openapi` on top of
`rasuvaeff/openapi-contract` and `rasuvaeff/property-testing-core`. The
public surface: `RequestCaseArbitrary` / `NegativeRequestCaseArbitrary` /
`ResponseCaseArbitrary` / `NegativeResponseCaseArbitrary`, `RequestMaterializer`
/ `ResponseMaterializer`, `DocumentExamples`, `ContractSuite` with its
transports and credentials, `OperationProperty`, `OperationCoverage`,
`RequestReproducer`, `SchemaArbitraryCompiler`.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **Unsupported generation and serialization semantics fail closed.** Never
   use a generic string fallback for a schema assertion that is not
   implemented — throw `UnsupportedGeneration` instead.
4. **Preserve the public contract.** Update README EN/RU, `llms.txt`,
   `examples/`, and tests with any API change.
- **CI steps live in [`rasuvaeff/ci`](https://github.com/rasuvaeff/ci).** The
  workflows here keep the jobs, their names and the PHP matrix, and call
  `rasuvaeff/ci/<action>@v1`. Fix a step there, not here. Job names are
  required checks and `release.yml` looks them up: do not rename them. Any
  other `uses:` must reference a 40-char commit SHA with a `# vN` comment.
  Verify with `zizmor --persona=auditor .github/`.

## Commands

No PHP or Composer on the host. Run through Docker:

```bash
make install
make cs-fix
make build
make rector
make mutation
make release-check
```

The local `make mutation` needs the `/repo` mount when the contract comes
from a path repository (`vendor/rasuvaeff/openapi-contract` is a symlink
into the monorepo) plus `git config --global --add safe.directory "*"`.

## Invariants & gotchas

- Keep `CaseData` JSON-compatible. It must never contain PSR-7 objects,
  credentials, closures, or application DTOs. The shape is declared once on
  `ContractSuite` (`CaseData` and its parts) and imported everywhere else;
  `Internal\CaseShape::assert()` is the run-time check every `@api` entry
  point that takes a case runs first, and `InvalidCase` — not
  `UnsupportedGeneration` — is what a malformed *case* raises. Keep the two
  apart: `UnsupportedGeneration` is a document limitation.
- A materialized valid case must pass `Contract::validateRequest()` before a
  transport may observe it.
- A header is written verbatim, a path and a query are percent-encoded, and a
  cookie is percent-encoded. That is not a style question but a wire question:
  the validator reads a header field value as sent (openapi-contract#66), so
  encoding one here would put a string on the wire that no client sends.
  `ParameterSchemas::separatorOf()` narrows the alphabet of generated plain
  strings accordingly and `isHeaderSafe()` is the judgement for everything
  the alphabet cannot see — a `pattern`, a `format`, an enum member, a const:
  obs-text and an interior space are read as sent and kept, whitespace at an
  end is stripped by the reader and refused, a comma is refused only in a
  list/object header (#123, #129). `forLocation()` narrows a header enum by
  that judgement and refuses at compile time when nothing remains; a path or
  header `pattern` is probed at `forOperation()` time for the same reason —
  the same two halves as the path rule below. A CR or an LF reaching a
  materializer is refused by name, never encoded away.
- `style: cookie` (OAS 3.2) is the cookie that is *not* encoded: the alphabet of
  `separatorOf()` keeps plain strings to cookie octets without `%` and `+` (PHP
  decodes `$_COOKIE`), and `ParameterSchemas::isCookieSafe()` judges the rest.
  The pairs of any exploded cookie join with `; `, never `&`, which is an
  ordinary character of a cookie value.
- `querystring` is the one optional key of `CaseData`, and it stays optional: a
  recorded case without it has to keep passing `CaseShape`, and an operation
  that declares no such parameter must not draw anything for it. A value that is
  present is never an empty query (`Internal\QueryStrings`), because PSR-7 and
  the contract both read an empty query as no parameter. A query credential
  beside it is refused — there is nothing to append to one value.
- Bodies read item by item (OAS 3.2) are `Internal\ListBodies`: whether a media
  type is one, and the single list schema made of `schema` and `itemSchema`.
  The rules mirror the contract's `SequentialMedia`, and only for a 3.2
  document: a 3.0/3.1 one must draw exactly what it drew before. A request
  never carries an empty sequence. An event goes through
  `ServerSentEvents::writable()` (constructs) and `isWritable()` plus
  `SchemaCheck::accepts()` (guards), per item and never per list: a filter over
  the whole list exhausts as it grows.
- Keep parameter serialization location-aware. A path value must not escape its
  template segment after percent decoding: `Internal\ParameterSchemas` raises
  `minLength` to 1 on every path string, drops unsafe `enum` members, refuses
  slash-carrying formats, and `RequestCaseArbitrary` filters the generated
  value with `isPathSafe()`. Keep both halves — the schema rewrite constructs,
  the filter guards what the rewrite cannot see (a `pattern`).
- Schemas are generated per direction: `Internal\RequestSchemas` (drops
  `readOnly`) for request bodies and document examples, `ResponseSchemas`
  (drops `writeOnly`) for responses, both over `DirectionalSchemas`. Malformed
  members pass through untouched so the compiler still fails closed on them.
- Parameters travel as text: `ParameterSchemas` strips OAS 3.0 `nullable`,
  `null` enum members and a `null` const at every nesting level.
- The wire form is chosen by the schema, so a union with `null` is folded first
  (`SchemaShape::withoutNullBranch()`, `container()` for form and multipart
  members). Call it before any new `isArray()`/`isObject()` on a schema that
  travels as text. An object is not folded: the contract reads one behind a
  union as a single value.
- `deepObject` is `Internal\DeepObjects`: the schema is narrowed so that every
  container inside the value has a member (an empty one has no pair), and
  `isCarried()` refuses what the schema cannot promise: a member name with a
  bracket, and a string the contract would read as a number or a boolean at
  that very leaf. Judge ambiguity per leaf (`SchemaBranches`), never per schema:
  one `integer|string` union would otherwise refuse the dates of its
  neighbours. Literals that spell another type are taken out of the schema
  (`withoutSpelled()`), not left to the filter, which a long list exhausts; a
  scalar definition replaces a reference to it for that (`withScalars()`), since
  a shared one cannot be narrowed. A flat object of scalars keeps the older
  path, so its draws did not move.
- Assertions beside `anyOf`/`oneOf` are distributed into the branches through
  the `allOf` merge, never filtered. `nullable` without a `type` beside it is
  dropped: the contract does not read it either.
- `Definitions` has two modes. Every path unfolds its own definitions until a
  root has compiled `UNFOLDING_BUDGET` bodies; past it the root is compiled
  again level by level, each definition once per level. The mode is chosen by
  the document, so draws of a root under the budget do not move: a root of the
  GitHub document that generated before 0.29.0 took at most 340 bodies, and no
  draw of the Stripe one moved. Lowering the budget moves draws. `isSpared()` is what
  ends a value at the last level: check it at every new place that can do
  without a sub-schema.
- An optional member of an object is drawn even when it is absent, and
  `ObjectMembers` never shrinks it: the candidates would all be the same
  object. Keep the draw order (the presence, then the value), the corpus
  depends on it.
- Every unsatisfiable combination the compiler can recognise fails closed at
  compile time (`pattern` + asserted `format`, format length bands,
  `uniqueItems` over a finite domain including a bounded integer, `not.type`
  covering the source, `allOf` branch bounding `additionalProperties` without
  its siblings' properties, an exploded form object whose `minProperties` its
  declared properties cannot meet, `oneOf` over `integer`/`number` with no
  value to keep apart). Object cardinality is met by construction in
  `ObjectMembers`, never by a count filter. Do not push
  such checks into `Gen::filter()`; a run-time `GenerationExhausted` is a
  defect here. Where a filter is unavoidable (a `pattern` on the path or
  header wire), probe it at compile time with the same retry budget and refuse
  by name.
- A generated float goes on the wire through `WireValue` as `json_encode`
  spells it, never `(string)` (precision=14 rounds); a decimal `multipleOf`
  product is the clean decimal (`round($k * $m, $decimals)`), which is what
  the contract judges by since 0.12.1 — on every machine, bcmath or not
  (openapi-contract#151). Never emit the float product `64.10000000000001`:
  it is not a decimal multiple of `0.1` and the contract says so. A bound
  past which the multiples need more than the `PHP_FLOAT_DIG` (15)
  significant digits a double spells back is refused at compile time (#133).
  2^53 is not that limit: between 10^15 and 2^53 `round()` lands on a
  neighbouring decimal, past `maximum` (#145). The index window is clamped
  to the decimals, not the binary quotients: a bound one bit off a multiple
  rounds `floor($max / $m)` onto it.
- **`[]` has no type of its own.** It is the empty array and the empty
  object; under `not` its type comes from the source schema (#146).
- **Whether a `format` is an assertion is the contract's answer.**
  `SchemaCheck::assertsFormat()` (openapi-contract 0.18.0) decides whether an
  unknown format is an annotation that a plain string satisfies; a format it
  asserts and `ScalarArbitraries` has no generator for still refuses. Never
  keep a list of asserted formats here.
- **Never predict a contract verdict with a copy of its rule.** Whether the
  `number` branch of a `oneOf` admits an integer is
  `SchemaCheck::isMultipleOf()` (openapi-contract 0.12.2); the float copy
  this held disagreed on 4670 integers in ±100000 for `0.7` and was found
  by a delta review, not by the zoo (#132). Same shape as the
  `DirectionalSchemas` copy before it: when the generator needs a verdict,
  ask the contract to export it.
- The end-to-end oracle for the valid phase is `tests/Support/ZooContracts.php`
  + `ContractSuiteTest::zooValidCasesPassTheBuiltInChecks`: one operation per
  schema feature, checked through materialize → validate → transport →
  validate the exchange. Add a zoo operation with every new keyword or
  location rule, to the document and to `VALID_OPERATIONS`; a unit test on the compiler alone does not prove the wire.
- The zoo doubles as the source of `openapi-contract`'s generated corpus.
  `bin/record-openapi-corpus` (monorepo root) replays `ZooContracts::document()`
  and `legacyDocument()`/`modernDocument()` (OAS 3.2) through the generator and freezes the cases as JSON
  in that package, which cannot depend on this one. **Adding a zoo operation
  means re-recording**, or the corpus silently stops covering the feature the
  operation was added for — `bin/record-openapi-corpus --check` says whether
  you need to, and names any case that kept its name and changed its intent.
  It records the generator's intent, never a verdict.
- Two oracles are external to both packages, and neither is optional.
  `tests/SapiAgreementTest.php` asks whether the application behind the
  validator receives the value the case recorded; `tests/Differential/` asks
  whether an independent reader of the same document reaches the same verdict
  on generated traffic. A suite in which the generator and the validator only
  agree with each other proves nothing — that is exactly the state in which a
  query `+` was a literal plus to both for the life of the package.
- Keep the differential fixture inside the intersection of what both readers
  claim to support, and record every exclusion with its reason in
  `tests/Support/DifferentialContracts.php`. Widening it past that intersection
  does not find bugs; it accumulates pinned limitations of the other library,
  which is the hand-written corpus the generator exists to escape. A genuine
  disagreement gets pinned as its own deterministic case, never generated a few
  hundred times per run.
- `Psr15Transport` mimics the SAPI (`parse_str()` semantics for query/form/
  multipart names, `uploadedFiles` only with both PSR-17 factories).
- The suite runs under both test runners: Testo drives the package's own
  tests, and a PHPUnit fixture (`tests/PhpUnit/`, `composer test:phpunit`,
  part of `composer build`) pins the runner-integration shape the README
  documents. Do not remove `phpunit.xml` or the `test:phpunit` script.
- What a release may change is the README's "Compatibility policy". A public
  method that only the package calls carries `@internal`, or it is a promise.
- **No `@internal` type in a public signature.** An `@api` class does not take
  one as a constructor or method parameter, even with a default: the default
  keeps callers from naming it, but the signature still publishes it and
  invites an override the package does not support. Build the collaborator in
  the constructor body instead.
- `SchemaArbitraryCompiler`, `DocumentExamples` and `RequestReproducer` are
  `@internal` classes that deliberately live at the root of `src/` rather than
  under `Internal\`: the public docblocks point at them with `{@see}` so a
  reader can follow the mechanism, and `llms.txt` names each one as the
  internal form of a public route. That is a considered exception, not an
  oversight — do not re-file it, and do not let one of them appear in a public
  signature either. The test is what the docs tell a user to do:
  `SecuritySelector` was `@internal` while the README showed a snippet
  constructing it, and it is `@api` now because that snippet is the contract.
- **The probe seed and budget are reproducibility, not tuning.**
  `Internal\Probe` (seed 11, 8 probes) answers every compile-time "does this
  filtered arbitrary yield" question; a change to either moves which branch
  survives and therefore the draws of every case behind it. The recorded
  corpus is the proof: `bin/record-openapi-corpus --check` must stay current
  after any change that is not meant to move a case.
- **Widening support must not move what already generated.** Where a refusal
  becomes a success (a raw body, a raised budget, a tagged `oneOf`), check
  every site that silently drops a refused alternative — the media-type skip
  in `body()`, `ConstructibleCategories::built()`, the presence combinations
  of `dependencies()` — for a document that generated before and now draws a
  new alternative — and when it does, say so under Changed in CHANGELOG and
  explain the moved `expect` values in the corpus PR. Since 0.22.0 raw bodies
  are drawn beside JSON, form and multipart ones (a deliberate draw shift);
  a raw media type whose schema is refused is skipped beside another body,
  never refusing an operation that generated.
- A `oneOf` over objects is disjoint only by proof, pair by pair
  (`Internal\Compile\UnionBranches`): a tag every branch requires, a required
  member apart by type or literals (`1` and `1.0` are one value) or forbidden
  in the other branch, or else a required member of the other that this branch
  leaves out by construction. A member one direction drops proves nothing.
  Never widen this to a filter that keeps values `SchemaCheck` accepts in one
  branch without recording why it terminates.
- `examples/` is part of the public contract; every listed script must run.
- CI actions stay SHA-pinned with read-only permissions and checkout
  credentials disabled.

## Mutation run: how a mutant's process differs

`tests/Support/Mutation/` is active only under `INFECTION=1`, which Infection
sets for mutant processes: the run ends at the first failed test, `#[Property]`
tests do not shrink, and tests go in order of their `runs`, the zoo property
last. On 2026-12-28 that took a full local run from 28 minutes to 9-10. No
escaped mutant became killed; 22 false detections went away, so the score is
91.86% on 5835 mutants where it used to read 92.2%.

- It must never fail a test on unmutated source, or every mutant that test
  covers counts as killed. `composer mutation` checks this first; never drop
  that step.
- `timeout` in `infection.json5` must stay above the time ALL covering tests of
  a surviving mutant take. At 60 s, 22 survivors were reported Timed Out, which
  counts as detected. Many timeouts in a summary mean the score is inflated.

## Mutation gate: known equivalent classes

`composer mutation` (minMsi 91, against a measured 91.96% on 4040 mutants
after the 0.15.0 wave — see the comment in `infection.json5` for why the
gate is set below the score and not at it)
leaves a stable set of escaped mutants that
are equivalent by analysis — do not chase them, and re-classify anything new:
`Gen::frequency` weight bumps that scale every pair uniformly, values in
lookup maps read only through `isset()` (a `true`→`false` flip changes
nothing), redundant numeric casts on already-cast operands, mutually
compensating normalizations (a trim whose result is re-trimmed downstream),
float-precision boundaries where `min - 1.0 == min`, and `explode()` limit
bumps where only `[0]` is read.

`PatternWitness` adds two more equivalent classes: candidate-pool variations
(alphabet order, mixed-sample composition, accepted-draw / mutated-position /
search-budget constants, duplicate-skip bookkeeping, UTF-8 defense checks) —
every returned witness is still verified by the `preg_match()` oracle before
use — and fail-closed fast paths whose removal is masked because the
fail-closed valid base rejects the same schema at the public surface.

`DocumentExamples` adds: `(string)` casts on array *keys* (PHP normalizes a
numeric-string key to `int` either way, so the cast only matters where the
value is passed on as a `string` argument), `isset()` guarding an
`is_array()` on the same offset (the `isset` exists for psalm narrowing, not
behavior), and `true` values in a name-lookup map read only through
`array_keys()`.

`FormBodies`/`MultipartBodies` (form/multipart generation, part of
`RequestCaseArbitrary` until 0.22.0 — their tests carry `#[Covers]` for both)
add: redundant `(array)` /
`(string)` / `(int)` casts on operands already narrowed by `is_array()` /
`is_string()` / `is_int()`; `LogicException` guards on shapes the generator
itself produced (unreachable typing guards); the default lower bound of a
part-list or byte-string budget where an empty list of parts is
indistinguishable from an absent property on the wire; the `16`-item and
`64`-byte generation budgets; the composition and offset of the boundary
hash (any deterministic 16-hex boundary is equivalent); the `max(1, …)`
floor in `nonEmptyContainer()` which makes the default of a missing
`minItems`/`minProperties` irrelevant; and guards masked by `??` on scalar
offsets (`'x'['k'] ?? null` is `null`, not an error).

`ParameterSchemas`/`DirectionalSchemas`/`MultipartParser` add: `+=` versus
`[$k => $v]` assignment forms (equivalent for unique keys), the order of
equivalent `str_contains()` guards, `array_values()` re-indexing after a
filter whose consumer iterates values only, and boundary-read offsets in the
multipart reader that only move where a malformed payload already ends the
read.

The 2026-09-04 warning batch adds: the `explode('.')`-based decimal count in
`ScalarArbitraries::decimals()` (a `%.*F` rendering always carries a `.`, so the
appended one and the index only matter for a value that cannot reach here); the
probe budget and loop bounds of `ScalarArbitraries::fitsLengthWindow()` (the
budget dominates `Gen::filter()`'s 100 retries by design, so shrinking it still
answers the same question for any window a test can express — but `mb_strlen`
versus `strlen` is *not* equivalent: `Gen::stringMatching('^é$')` draws a
two-byte character, and `ScalarArbitrariesTest` kills those mutants since the
2026-11-03 honest-MSI wave); the `===` in the const-witness collision loop of
`ParameterTargets::constMismatch()` (the witness is a string and PHP 8 no longer
compares a string loosely equal to a number, so `==` decides the same); and the
`continue` guarding an example-less media type in `DocumentExamples::bodyPart()`
(the next entry is examined either way — only an entry that both fails this
guard and carries an example would tell them apart, which the guard's own
condition excludes).

Response generation (`ResponseTargets`, `JsonBodyWitness`, `NegativeResponseCaseArbitrary`,
`ResponseCaseArbitrary`, `ResponseMaterializer`, `ResponseSchemas`) adds:
witness-container and witness-value variations that the oracle cannot tell
apart (any non-conforming value still falsifies the schema, so replacing an
out-of-range number, a `not-a-<type>` string, or a dropped `['value' => …]`
key with another invalid value or `null` keeps `validateResponse()` red);
mutations that only widen an already invalid case (slicing the object,
dropping `array_merge`, flipping the additional property's boolean);
the undeclared-status candidate ladder constants (any first undeclared
candidate serves); guard precedence masked by `??` on scalar offsets or by a
later fail-closed check; and the `64`-item construction budget with its
redundant int casts.

The 2026-09-05 wave adds: the `true` in the part-name lookup
`RequestReproducer` builds for `isset()`; the `(string)` cast on a PSR-7 header
name, which is a string already; the case-level cookie loop, which is
unobservable in the rendered command because the `Cookie` header is redacted
wholesale by the default header set (see issue #73); and `??=` versus `=` when
`SecuritySelector` remembers the anonymous security alternative, since every
anonymous alternative carries the same empty credentials.

The body value categories (2026-09-12, #94) add: the `$body !== null` half of
the JSON-alternative filter in `NegativeRequestCaseArbitrary::bodyWitness()`
(the target is only ever found under a required body, so the case never
carries `null`), and the non-empty-list guard in its mutation closure (a
required JSON body whose valid value is a non-empty list has a scalar or
array root, which takes the root branch and never reaches the guard). Both
are typing guards on shapes the generator cannot produce, the class already
recorded for `RequestCaseArbitrary` above.

The verified witness check (2026-09-12, #100/#102/#103) adds: the `max(…, 0)`
floor and the `?? 0` default in `SchemaProbe::alternatives()` (any of `0`, `1`
or `-1` there produces the same first candidate, because the loop already
starts at `max($minLength, 1)`); the `(int)` casts on `minItems`/`maxItems`
in `JsonBodyWitness::lengthWitness()`, which `is_int()` has already narrowed;
and the ordering of the fixed array fillers, since `WitnessCheck` keeps the
first that discriminates and any filler the `items` schema admits answers the
same question. What is *not* equivalent there, and must stay killed, is the
membership of the filler list and the presence of the generated item: drop the
item drawn from the `items` schema and every array-of-objects body loses its
`length` category silently.

The mutants that escaped in `WitnessCheck` before the memo-key test were a
different shape and worth naming: the key is what makes the check answer the
same question the same way, so a removed component of it does not change any
single answer — only the answer to a *later, different* question. Cover it by
asking two questions that differ in exactly one component and must disagree,
which `WitnessCheckTest::theMemoDistinguishesEveryPartOfTheQuestion` does.

Testo maps mutants by `#[Covers]`, not by what a test executes. A test that
exercises `ParameterTargets` from a class covering only `WitnessCheck` kills
nothing in it; the escapes read as missing coverage when the coverage is
there. Check the attribute before writing another test.

Casts of an array key to `string` are equivalent by the same rule the
`DocumentExamples` paragraph above states, and are therefore not written:
`[(string) $k => $v]` and `[$k => $v]` build the same array. The cast belongs
only where the key becomes a string argument — `ParameterSerializer::encode()`
is the case that matters, and it is covered.

A guard chain that re-reads the same discriminator is worth reading twice when
its mutants escape: the second read only repeats what the first decided, so
every mutation of it is masked. `RequestReproducer::redactCase()` had four such
guards over `$body['encoding']` and became one `match`; the escapes went with
them. Masked mutants are a shape, not a fact of life.

The numeric-boundary wave (2026-09-18, #116) adds, all in
`ScalarArbitraries`: the overflow guard of `multiply()` is unreachable by
construction — `first`/`last` are the exact ceil/floor of `min`/`max` over the
multiple, so every index product lands inside `[min, max]` and cannot leave the
integer range; only its boundary flip (`<` → `<=` on
`intdiv(PHP_INT_MIN, $right)`) is observable, and
`integerMultiplesReachTheNativeMinimum` kills it. The `(float)` casts around
`$min / (float) $multiple` and in `round((float) $value * (float) $multiple)`
are redundant — PHP division always yields float, and arithmetic with one
float operand is float. The `(float)` casts on `PHP_INT_MIN`/`PHP_INT_MAX` in
`multipleIndex()` are exact (±2^63 needs no rounding), and flipping its first
`||` to `&&` changes nothing: NAN cannot reach the method (bounds and multiple
are finite), and ±INF is still caught by the remaining clauses. The endianness
probe of `adjacentFloat()` (`pack('d', 1.0)[0]`, `range(7, 0)`) only mutates
into answers that agree on the little-endian hardware CI runs on, and the
byte-loop budget variants (`range(0, 8)`-style) are reachable only through an
all-`0xff`/all-`0x00` double — a NaN, rejected upstream by `is_finite()`. The
carry itself is *not* equivalent and stays killed:
`exclusiveMinimumCarriesThroughTheMantissaBytes` and
`exclusiveMaximumOnAPositiveValueBorrowsThroughTheLowBytes` pin the
increment-carry and the decrement-borrow chains (a broken break-condition
returns a value on the wrong side of the input). The `Throw_` removals at the
native-limit exclusive guards survive a schema without the opposite bound —
`++$min` overflows to a float that the `min > max` guard rejects with the same
message — so the provider carries the both-bounds-at-the-limit cases that make
the overflow observable as a `TypeError` instead. 


0.15.1 removes the `<` → `<=` and the `(float)` cast of
`ScalarArbitraries::multipleOf()` from the list below with the branch that
carried them.

The 1.0-readiness wave (2026-09-19, 0.15.0) adds: the probe loop now in
`Internal\Probe::yields()` (0.21.0 folded the three copies into it; budget
and bound variants answer the same question, as `fitsLengthWindow()`'s do); the `floor`/`ceil`/`round`
choice in the non-integral test of the numeric `oneOf` (`f(v) !== v` detects
a fractional part whichever `f` is) and in `numberBranchAdmits()` (the product
equals the value only when the quotient is exact, whichever way it is
rounded), together with its `<` → `<=` on the `1e-14` tolerance and the
`(float)` casts on operands a float already touches; `++$numeric` → `--`,
since the count is only compared with zero; the `(float)` cast and the `<=`
in `ScalarArbitraries::multipleOf()` for the same reasons; the `&&` → `||`
between `array_key_exists('const')` and the header-safety of the const (an
absent key reads as `null`, which is safe, and the mutant differs only by a
PHP warning); the `CaseShape::assert()` calls in `checkValid()` and
`reproduce()`, which the materializer repeats on the same case and so throw
the same `InvalidCase` a step later (the one in `redact()` is not repeated and
stays killed); the four `||`/`&&` rewrites inside `CaseShape`'s misuse guard,
which agree on every non-array and every array missing a member; the
`declaredFloor` ternary in `ContainerArbitraries::object()`, whose two arms
coincide once the earlier `minProperties`-versus-declared refusal has run;
the `present ?? true` default on an optional that always carries `present`;
and the `(path || header) && pattern` guard on the compile-time probe, whose
widening only probes arbitraries no filter can exhaust.

The `deepObject` wave (2026-12-30) adds: the `true` values of the lookup maps in
`SchemaBranches`, read through `isset()` only, and the order inside its
`isSchema()`, since an empty schema says nothing about a type or a member; in
`ObjectMembers`, the string cast of a key, the default of `kept`, which is
always there, the `kept` of a required member, and the `array_diff_key` before
the drops (`pick()` keeps a required member whatever is dropped); in
`FormBodies::withDeepObjects()`, the narrowing of `$defs`, which the filter
repeats.

The union wave (2026-12-31) adds, in `Definitions::levelled()`, the default of
`$level` (nothing calls it outside the levelled mode), the spelling of the memo
key, the value of the `closing` map, and `$level - 2` while `LEVELS` is 1; in
`CompositionArbitraries`, one weight of a pair, one step of the conjunction
depth, and `array_values()` over lists read by value only; in `JsonBodyEncoder`,
which keywords of the schema reach `branchFor()`, since a typed schema has no
other union to offer.

## The contract package is the other half of the oracle

`rasuvaeff/openapi-contract` depends on nothing here, and this package depends
on it — but the two are one oracle: generated traffic is recorded into the
contract's corpus, so a change *here* shows up *there*. The reverse does not
hold, and it has already cost a day: the contract tightened its compiler and
ten tests of this suite went red without anything noticing until someone ran
them by hand.

Two habits close it:

- the `Contract dev-master` job in `build.yml` runs this suite against the
  contract's development branch on every relevant PR. It is `continue-on-error`
  on purpose — the contract's master may legitimately be ahead of what this
  package supports — so read it, do not ignore it;
- before releasing either package, run the suite of the other. From the
  monorepo root:
  `docker run --rm -v "$PWD/property-testing-openapi":/app -v "$PWD":/repo -v "$PWD/docs/reviews/probe-openapi-contract-2026-09-06":/s -w /app composer:2 sh /s/pto-against-master.sh`

A document this package builds only to prove a refusal must not go through
`Contract::fromArray()` when the contract already refuses it: hand-build the
`Operation`. `forOperation()` and `partContentTypeMismatchForOperation()` take
one by signature, and that is the only path such a shape can still travel in
production.

- **A misuse of a body does not need a required body.** `SentBody` hands the
  operation over with its body required, so a filter on the valid cases never
  meets a missing one. A form is drawn beside the case of the original
  operation instead: a required form without members is refused, and an optional
  one still takes an undeclared member.
- **A budget of the generator is not a fact of the document.**
  `MAX_COLLECTION_SIZE` bounds what is added to a value, never the members a
  schema declares: as `maxProperties` it refused real response objects under a
  wrong reason.
- **`JsonBodyEncoder` picks a union branch by the value, not by order.** The
  encoder does not know which branch a value was drawn from; member names,
  `required` and literals tell. Take the first branch and an empty object of
  another one goes out as `[]`.
- **Check a generator change on real documents.** The zoo has none of the
  shapes in `tests/LargeDocumentShapesTest.php`; they came from the published
  GitHub and Stripe documents.

## When you finish

Run `composer build`, `composer rector`, and `git diff --check`. Run mutation
when source behavior changes.
