<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\CompositionArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ContainerArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\Definitions;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\SchemaFacts;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\UnionBranches;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\JsonBodyEncoder;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

/**
 * Unions beside other assertions, `oneOf` branches told apart pair by pair,
 * and definitions that refer to each other widely. The contract judges every
 * value; the shapes are those of the GitHub and Stripe documents.
 */
#[Test]
#[Covers(CompositionArbitraries::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(Definitions::class)]
#[Covers(SchemaFacts::class)]
#[Covers(UnionBranches::class)]
#[Covers(JsonBodyEncoder::class)]
#[Covers(SchemaArbitraryCompiler::class)]
final class UnionSiblingsTest
{
    private const int DRAWS = 60;

    /**
     * @param array<string, mixed> $schema
     * @param array<string, \Closure(mixed): bool> $seen each has to be drawn
     */
    #[DataProvider('schemaProvider')]
    public function everyValueIsAcceptedAndEveryBranchDrawn(array $schema, array $seen, string $version = '3.0.3'): void
    {
        $contract = $this->contract($schema, $version);
        $operation = $contract->operation('GET /x');
        $cases = (new ResponseCaseArbitrary())->forOperation($operation, 200);
        $factory = new Psr17Factory();
        $random = new Random(7);
        $left = $seen;
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $case = $cases->generate($random)->value;
            $response = (new ResponseMaterializer($factory, $factory))->materialize($operation, $case);
            $result = $contract->validateResponse($operation->key, $response);
            Assert::true($result->isValid(), $response->getBody() . ' ' . ($result->violations[0]->message ?? ''));
            $left = array_filter($left, static fn(\Closure $is): bool => !$is($case['body']['value']));
        }

        Assert::same(array_keys($left), []);
    }

    public static function schemaProvider(): iterable
    {
        $string = ['type' => 'string', 'maxLength' => 4];
        $integer = ['type' => 'integer'];
        $has = static fn(string ...$names): \Closure => static fn(mixed $value): bool => is_array($value) && array_diff($names, array_keys($value)) === [];
        $only = static fn(string ...$names): \Closure => static fn(mixed $value): bool => is_array($value) && array_keys($value) === $names;
        $object = static fn(array $properties, array $required = [], array $more = []): array => ['type' => 'object', 'properties' => $properties] + ($required === [] ? [] : ['required' => $required]) + $more;

        yield 'nullable beside anyOf' => [['anyOf' => [$string, $integer], 'nullable' => true], ['string' => is_string(...), 'integer' => is_int(...)]];
        yield 'nullable beside oneOf' => [['oneOf' => [$string, $integer], 'nullable' => true], ['string' => is_string(...), 'integer' => is_int(...)]];
        yield 'readOnly beside a union' => [$object(['a' => ['readOnly' => true, 'anyOf' => [$string, $integer]]], ['a']), ['a' => $has('a')]];
        yield 'a type beside anyOf' => [['type' => 'object', 'anyOf' => [$object(['a' => $string], ['a']), $object(['b' => $integer], ['b'])]], ['a' => $only('a'), 'b' => $only('b')]];
        yield 'branches that only require' => [$object(['a' => $string, 'b' => $integer]) + ['anyOf' => [['required' => ['a']], ['required' => ['b']]]], ['a' => $only('a'), 'b' => $only('b'), 'both' => $only('a', 'b')]];
        yield 'exactly one of the required' => [$object(['a' => $string, 'b' => $integer, 'c' => $integer], ['c'], ['additionalProperties' => false]) + ['oneOf' => [['required' => ['a']], ['required' => ['b']]]], ['a' => $has('a'), 'b' => $has('b')]];
        yield 'a branch of another type' => [['type' => 'string', 'anyOf' => [['maxLength' => 2], ['type' => 'integer'], ['enum' => ['long one']]]], ['short' => static fn(mixed $value): bool => is_string($value) && strlen($value) < 3, 'long' => static fn(mixed $value): bool => $value === 'long one']];
        yield 'a type list beside a type' => [['type' => ['object', 'string', 'null'], 'anyOf' => [$object(['a' => $integer], ['a']), ['type' => ['string', 'null'], 'maxLength' => 2]]], ['object' => $only('a'), 'string' => is_string(...), 'null' => is_null(...)], '3.1.0'];
        yield 'a number of an integer' => [['type' => 'integer', 'minimum' => 3, 'anyOf' => [['type' => 'number', 'maximum' => 5]]], ['integer' => is_int(...)]];
        yield 'an integer of a number' => [['type' => 'number', 'minimum' => 3, 'anyOf' => [['type' => 'integer', 'maximum' => 5]]], ['integer' => is_int(...)]];
        yield 'enums that meet' => [$object(['s' => ['type' => 'string', 'enum' => ['a', 'b', 'c']]], ['s']) + ['anyOf' => [['properties' => ['s' => ['enum' => ['x', 'c', 'b']]]]]], ['b' => static fn(mixed $value): bool => $value === ['s' => 'b'], 'c' => static fn(mixed $value): bool => $value === ['s' => 'c']]];
        yield 'a union beside a union' => [$object(['a' => $string, 'b' => $string, 'c' => $string]) + ['anyOf' => [['required' => ['a']], ['required' => ['b']]], 'oneOf' => [['required' => ['c']]]], ['a' => $has('a', 'c'), 'b' => $has('b', 'c')]];
        yield 'a union beside a conjunction' => [['allOf' => [$object(['a' => $string], ['a'])], 'anyOf' => [$object(['b' => $integer], ['b']), $object(['c' => $integer], ['c'])]], ['b' => $only('a', 'b'), 'c' => $only('a', 'c')]];
        yield 'a union inside a conjunction' => [['allOf' => [$object(['a' => $string], ['a']), ['type' => 'object', 'anyOf' => [$object(['b' => $integer], ['b']), $object(['c' => $integer], ['c'])]]]], ['b' => $only('a', 'b'), 'c' => $only('a', 'c')]];

        yield 'members the others require' => [['oneOf' => [$object(['login' => $string, 'id' => $integer], ['login']), $object(['slug' => $string, 'id' => $integer, 'login' => $string], ['slug'])]], ['login' => $has('login'), 'slug' => $has('slug')]];
        yield 'a literal one branch does not require' => [['oneOf' => [$object(['s' => ['type' => 'string', 'enum' => ['done']], 'c' => $string], ['s', 'c']), $object(['s' => ['type' => 'string', 'enum' => ['queued']]])]], ['done' => $has('s', 'c'), 'queued' => $only('s'), 'none' => $only()]];
        yield 'a member the other forbids' => [['oneOf' => [$object(['a' => $string, 'b' => $string], ['a', 'b']), $object(['a' => $string], ['a'], ['additionalProperties' => false])]], ['both' => $only('a', 'b'), 'one' => $only('a')]];
        yield 'members of different types' => [['oneOf' => [$object(['v' => $string], ['v']), $object(['v' => $integer], ['v'])]], ['string' => static fn(mixed $value): bool => is_string($value['v']), 'integer' => static fn(mixed $value): bool => is_int($value['v'])]];
        yield 'strings by their literals' => [['oneOf' => [['type' => 'string', 'enum' => ['a']], ['type' => 'string', 'enum' => ['b']], $integer]], ['a' => static fn(mixed $value): bool => $value === 'a', 'b' => static fn(mixed $value): bool => $value === 'b', 'integer' => is_int(...)]];
        yield 'a single conjunction' => [['oneOf' => [['allOf' => [$object(['a' => $string], ['a'])]]]], ['a' => $only('a')]];
        yield 'conjunctions by what they require' => [['oneOf' => [['allOf' => [$object(['r' => $string]), $object(['a' => $string], ['a'])]], ['allOf' => [$object(['r' => $string]), $object(['b' => $string], ['b'])]]]], ['a' => $has('a', 'r'), 'b' => $has('b')]];
        yield 'definitions by what they require' => [['type' => 'object', 'oneOf' => [['allOf' => [['$ref' => '#/components/schemas/A']]], ['$ref' => '#/components/schemas/B']]], ['a' => $has('a'), 'b' => $has('b')]];
        yield 'two nullable branches' => [['oneOf' => [$string + ['nullable' => true], $integer + ['nullable' => true]]], ['string' => is_string(...), 'integer' => is_int(...)]];
        yield 'nullable branches apart by a member' => [['oneOf' => [$object(['a' => $string], ['a'], ['nullable' => true]), $object(['b' => $string], ['b'], ['nullable' => true])]], ['a' => $only('a'), 'b' => $only('b')]];

        yield 'one nullable branch of a oneOf' => [['oneOf' => [$string + ['nullable' => true], $integer]], ['null' => is_null(...), 'string' => is_string(...)]];
        yield 'two nullable branches of an anyOf' => [['anyOf' => [$string + ['nullable' => true], $integer + ['nullable' => true]]], ['null' => is_null(...)]];
        yield 'one nullable branch apart by a member' => [['oneOf' => [$object(['a' => $string], ['a'], ['nullable' => true]), $object(['b' => $string], ['b'])]], ['null' => is_null(...), 'a' => $only('a'), 'b' => $only('b')]];
        yield 'three branches apart by members' => [['oneOf' => [$object(['a' => $string], ['a']), $object(['b' => $string], ['b']), $object(['c' => $string], ['c'])]], ['a' => $has('a'), 'b' => $has('b'), 'c' => $has('c')]];
        $all = ['a' => $string, 'b' => $string, 'c' => $string];
        yield 'every branch declares what the others require' => [['oneOf' => [$object($all, ['a']), $object($all, ['b']), $object($all, ['c'])]], ['a' => $only('a'), 'b' => $only('b'), 'c' => $only('c')]];
        yield 'an empty object by a conjunction' => [['oneOf' => [['allOf' => [$object(['n' => ['type' => 'array', 'items' => $string]], ['n'])]], ['allOf' => [$object(['m' => ['type' => 'object']], ['m'])]]]], ['m' => static fn(mixed $value): bool => ($value['m'] ?? null) === []]];
        yield 'an empty object beside a union' => [['type' => 'object', 'anyOf' => [$object(['m' => ['type' => 'object']], ['m']), $object(['m' => ['type' => 'array', 'items' => $string], 'n' => $integer], ['m', 'n'])]], ['object' => static fn(mixed $value): bool => $value === ['m' => []], 'array' => $only('m', 'n')]];

        yield 'a required member nobody describes' => [$object(['a' => $string], ['a', 'b']), ['b' => $has('b')]];
        yield 'a required member of the extras' => [$object([], ['b'], ['additionalProperties' => $integer]), ['b' => static fn(mixed $value): bool => is_int($value['b'])]];
        yield 'a required member no pattern matches' => [['type' => 'object', 'required' => ['b'], 'patternProperties' => ['^x' => $string], 'additionalProperties' => $integer], ['b' => static fn(mixed $value): bool => is_int($value['b'])], '3.1.0'];
        yield 'a required member by a pattern' => [['type' => 'object', 'required' => ['x1'], 'patternProperties' => ['^x' => $integer], 'additionalProperties' => false], ['x1' => static fn(mixed $value): bool => is_int($value['x1'])], '3.1.0'];
    }

    /** References the contract leaves in place: the proof reads through them. */
    public function definitionsAreReadByTheProof(): void
    {
        $string = ['type' => 'string', 'maxLength' => 3];
        $member = static fn(string $name): array => ['type' => 'object', 'required' => [$name], 'properties' => [$name => $string, 'r' => $string]];
        $schema = ['$defs' => ['A' => $member('a'), 'B' => $member('b'), 'R' => ['type' => 'object', 'required' => ['r']], 'C' => ['allOf' => [['$ref' => '#/$defs/R'], ['allOf' => [['$ref' => '#/$defs/R'], $member('c')]]]]], 'oneOf' => [
            ['$ref' => '#/$defs/A'],
            ['allOf' => [['$ref' => '#/$defs/R'], ['$ref' => '#/$defs/B']], 'maxProperties' => 2],
            ['$ref' => '#/$defs/C'],
        ]];
        $seen = [];
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 200, seed: 5) as $value) {
            $tags = array_values(array_intersect(['a', 'b', 'c'], array_keys($value)));
            Assert::same(count($tags), 1);
            Assert::true($tags === ['a'] || isset($value['r']));
            Assert::true($tags !== ['b'] || count($value) === 2);
            $seen[$tags[0]] = true;
        }

        Assert::same(count($seen), 3);
    }

    public function aConjunctionOfItselfIsRefused(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['$defs' => ['A' => ['type' => 'object', 'allOf' => [['$ref' => '#/$defs/A']]]], 'oneOf' => [['$ref' => '#/$defs/A'], ['type' => 'object', 'required' => ['b']]]]);
    }

    /** At the last level a union of nothing but references still has to choose. */
    public function aUnionOfReferencesIsStillDrawnAtTheLastLevel(): void
    {
        $definitions = ['L' => ['type' => 'object', 'required' => ['l'], 'properties' => ['l' => ['type' => 'integer']]], 'M' => ['type' => 'object', 'required' => ['m'], 'properties' => ['m' => ['type' => 'integer']]]];
        for ($index = 0; $index < 12; ++$index) {
            $properties = ['u' => ['anyOf' => [['$ref' => '#/$defs/L'], ['$ref' => '#/$defs/M']]], 'v' => ['oneOf' => [['$ref' => '#/$defs/L'], ['$ref' => '#/$defs/M']]], 'n' => ['oneOf' => [['type' => 'object', 'nullable' => true, 'required' => ['q'], 'properties' => ['q' => ['$ref' => '#/$defs/L']]], ['type' => 'object', 'nullable' => true, 'required' => ['w'], 'properties' => ['w' => ['type' => 'integer']]]]]];
            for ($other = 0; $other < 12; ++$other) {
                $properties['p' . $other] = ['$ref' => '#/$defs/S' . $other];
            }
            $definitions['S' . $index] = ['type' => 'object', 'required' => ['u', 'v', 'n'], 'properties' => $properties];
        }
        $seen = [];
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile(['$ref' => '#/$defs/S0', '$defs' => $definitions]), count: 60, seed: 4) as $value) {
            foreach ([$value, ...array_values(array_diff_key($value, ['u' => 1, 'v' => 1, 'n' => 1]))] as $node) {
                $seen['u ' . array_key_first($node['u'])] = true;
                $seen['v ' . array_key_first($node['v'])] = true;
                Assert::true($node['n'] !== null);
            }
        }
        ksort($seen);

        Assert::same(array_keys($seen), ['u l', 'u m', 'v l', 'v m']);
    }

    /** @param array<string, mixed> $schema */
    #[DataProvider('refusedProvider')]
    public function whatCannotBeProvedIsRefused(array $schema, string $reason): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: ' . $reason);

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    public static function refusedProvider(): iterable
    {
        $object = static fn(array $properties, array $required = [], array $more = []): array => ['type' => 'object', 'properties' => $properties, 'required' => $required] + $more;
        $string = ['type' => 'string'];
        $apart = 'oneOf branches must be provably disjoint';
        yield 'nothing told apart' => [['oneOf' => [$object(['a' => $string]), $object(['b' => $string])]], $apart];
        yield 'one within the other' => [['oneOf' => [$object(['a' => $string, 'b' => $string], ['a', 'b']), $object(['a' => $string], ['a'])]], $apart];
        yield 'a member one direction drops' => [['oneOf' => [$object(['a' => $string + ['readOnly' => true]], ['a']), $object(['b' => $string + ['writeOnly' => true]], ['b'])]], $apart];
        yield 'a member that may be null in both' => [['oneOf' => [$object(['v' => ['type' => ['string', 'null']]], ['v']), $object(['v' => ['type' => ['integer', 'null']]], ['v'])]], $apart];
        yield 'a pattern that may admit it' => [['oneOf' => [$object(['a' => $string], ['a']), $object([], [], ['additionalProperties' => false, 'patternProperties' => ['^a' => $string]])]], $apart];
        yield 'strings that overlap' => [['oneOf' => [$string, ['type' => 'string', 'enum' => ['a']]]], $apart];
        yield 'a union that has to leave a member out' => [['oneOf' => [$object(['a' => $string], ['a'], ['anyOf' => [['required' => ['c']]]]), $object(['b' => $string], ['b'])]], $apart . ', and "anyOf" keeps one from leaving out "b"'];
        yield 'no branch of the type' => [['type' => 'string', 'anyOf' => [['type' => 'integer'], ['type' => 'object']]], 'anyOf admits no value of the type declared beside it'];
        yield 'enums that never meet' => [['enum' => ['a'], 'anyOf' => [['enum' => ['b']]]], 'allOf constraint "enum" cannot be merged safely'];
        yield 'a required member nothing admits' => [$object(['a' => $string], ['a', 'b'], ['additionalProperties' => false]), 'a required member is neither declared nor admitted by additionalProperties'];
        yield 'a required member left unevaluated' => [$object(['a' => $string], ['b'], ['unevaluatedProperties' => false]), 'a required member is neither declared nor admitted by additionalProperties'];
    }

    /**
     * Fourteen definitions that each refer to every other: unfolding them on
     * every path would not end. Nothing but short ways is left at the last
     * level, and the first levels are still there.
     */
    public function definitionsConnectedWidelyAreTakenLevelByLevel(): void
    {
        $schemas = [];
        for ($index = 0; $index < 14; ++$index) {
            $properties = ['id' => ['type' => 'integer']];
            for ($other = 0; $other < 14; ++$other) {
                $reference = ['$ref' => '#/components/schemas/S' . $other];
                $properties['p' . $other] = match ($other % 5) {
                    0 => ['anyOf' => [['type' => 'string', 'maxLength' => 2], $reference]],
                    1 => ['type' => 'array', 'items' => $reference],
                    2 => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['s'], 'properties' => ['s' => $reference]]],
                    3 => ['type' => 'object', 'nullable' => true, 'required' => ['s'], 'properties' => ['s' => $reference]],
                    default => $reference,
                };
            }
            $schemas['S' . $index] = ['type' => 'object', 'required' => ['id', 'p0', 'p1', 'p2', 'p3'], 'properties' => $properties];
        }
        $contract = $this->contract(['$ref' => '#/components/schemas/S0'], '3.0.3', $schemas);
        $operation = $contract->operation('GET /x');
        $cases = (new ResponseCaseArbitrary())->forOperation($operation, 200);
        $factory = new Psr17Factory();
        $seen = [];
        foreach (range(1, 40) as $seed) {
            $case = $cases->generate(new Random($seed))->value;
            Assert::true($contract->validateResponse($operation->key, (new ResponseMaterializer($factory, $factory))->materialize($operation, $case))->isValid());
            $value = $case['body']['value'];
            $seen[is_string($value['p0']) ? 'short' : 'unfolded'] = true;
            $seen['items ' . min(2, count($value['p1']))] = true;
            Assert::true(count($value['p1']) <= 2 && count($value['p2']) <= 2);
            // The contract writes the first occurrence in place, so the items of the items are the last level.
            foreach (array_merge(...array_column($value['p1'], 'p1')) as $item) {
                $seen['last level'] = true;
                Assert::true(is_string($item['p0']));
                Assert::same([$item['p1'], $item['p2'], $item['p3']], [[], [], null]);
                Assert::same(array_keys($item), ['id', 'p0', 'p1', 'p2', 'p3']);
            }
        }
        ksort($seen);

        Assert::same(array_keys($seen), ['items 0', 'items 1', 'items 2', 'last level', 'short', 'unfolded']);
    }

    /** A def that holds itself in a required member has no value at any level. */
    public function aWideDefinitionThatNeedsItselfIsRefused(): void
    {
        $definitions = [];
        for ($index = 0; $index < 12; ++$index) {
            $properties = [];
            for ($other = 0; $other < 12; ++$other) {
                $properties['p' . $other] = ['$ref' => '#/$defs/S' . $other];
            }
            $definitions['S' . $index] = ['type' => 'object', 'properties' => $properties, 'required' => $index === 11 ? ['p11'] : []];
        }
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: recursive schema "S11" has no finite instance');

        (new SchemaArbitraryCompiler())->compile(['type' => 'object', 'required' => ['a', 'z'], 'properties' => ['a' => ['$ref' => '#/$defs/S0'], 'z' => ['$ref' => '#/$defs/S11']], '$defs' => $definitions]);
    }

    /** @param array<string, mixed> $next */
    #[DataProvider('endingProvider')]
    public function aRecursionEndsWithNull(array $next): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile(['$ref' => '#/$defs/N', '$defs' => ['N' => ['type' => 'object', 'required' => ['next'], 'properties' => ['next' => $next]]]]), count: 40, seed: 3);
        $deepest = 0;
        foreach ($values as $value) {
            for ($depth = 0; $value !== null; ++$depth) {
                Assert::same(array_keys($value), ['next']);
                $value = $value['next']['n'] ?? null;
            }
            $deepest = max($deepest, $depth);
        }

        Assert::true($deepest > 1);
    }

    public static function endingProvider(): iterable
    {
        $holder = ['required' => ['n'], 'properties' => ['n' => ['$ref' => '#/$defs/N']]];
        yield 'nullable' => [['type' => 'object', 'nullable' => true] + $holder];
        yield 'a type list' => [['type' => ['object', 'null']] + $holder];
    }

    /** A narrow recursion keeps its own unfolding, and the next root starts anew. */
    public function aWideRootLeavesTheNextOneAlone(): void
    {
        $wide = [];
        for ($index = 0; $index < 12; ++$index) {
            $properties = [];
            for ($other = 0; $other < 12; ++$other) {
                $properties['p' . $other] = ['$ref' => '#/$defs/S' . $other];
            }
            $wide['S' . $index] = ['type' => 'object', 'properties' => $properties];
        }
        $narrow = ['$ref' => '#/$defs/N', '$defs' => ['N' => ['type' => 'object', 'required' => ['c'], 'properties' => ['c' => ['type' => 'array', 'items' => ['$ref' => '#/$defs/N']]]]]];
        $compiler = new SchemaArbitraryCompiler();
        $expected = Gen::sample($compiler->compile($narrow), count: 20, seed: 2);
        Gen::sample($compiler->compile(['$ref' => '#/$defs/S0', '$defs' => $wide]), count: 5, seed: 2);

        Assert::same(Gen::sample($compiler->compile($narrow), count: 20, seed: 2), $expected);
        Assert::true(max(array_map(static fn(array $value): int => count($value['c']), $expected)) > 2);
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $schemas
     */
    private function contract(array $schema, string $version, array $schemas = []): Contract
    {
        return Contract::fromArray(['openapi' => $version, 'info' => ['title' => 't', 'version' => '1'], 'paths' => ['/x' => ['get' => ['responses' => ['200' => [
            'description' => 'ok', 'content' => ['application/json' => ['schema' => $schema]],
        ]]]]], 'components' => ['schemas' => $schemas + [
            'A' => ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string'], 'c' => ['type' => 'integer']]],
            'B' => ['type' => 'object', 'required' => ['b'], 'properties' => ['b' => ['type' => 'string'], 'c' => ['type' => 'integer']]],
        ]]]);
    }
}
