<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ContainerArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ObjectMembers;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\Random;
use Rasuvaeff\PropertyTesting\Shrinkable;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(ObjectMembers::class)]
#[Covers(ContainerArbitraries::class)]
final class ObjectMembersTest
{
    /**
     * @param array<string, true> $required
     * @param list<string> $expected every member list a draw may have
     */
    #[DataProvider('cardinalityProvider')]
    public function keepsTheCardinality(array $required, int $floor, int $maximum, array $expected): void
    {
        $members = new ObjectMembers(['a' => Gen::constant(1), 'b' => Gen::constant(2), 'c' => Gen::constant(3)], $required, $floor, $maximum);
        $drawn = [];
        $random = new Random(1);
        for ($draw = 0; $draw < 100; ++$draw) {
            $drawn[implode('', array_keys($members->generate($random)->value))] = true;
        }
        $enumerated = [];
        foreach ($members->enumerate() as $node) {
            $enumerated[implode('', array_keys($node->value))] = true;
            foreach ($node->value as $name => $value) {
                Assert::same($value, ['a' => 1, 'b' => 2, 'c' => 3][$name]);
            }
        }
        ksort($drawn);
        ksort($enumerated);

        Assert::same(array_map(strval(...), array_keys($drawn)), $expected);
        Assert::same(array_map(strval(...), array_keys($enumerated)), $expected);
    }

    public static function cardinalityProvider(): iterable
    {
        yield 'free' => [[], 0, 9, ['', 'a', 'ab', 'abc', 'ac', 'b', 'bc', 'c']];
        yield 'one required' => [['b' => true], 0, 9, ['ab', 'abc', 'b', 'bc']];
        yield 'a floor brings the first absent ones in last' => [[], 2, 9, ['ab', 'abc', 'ac', 'ba', 'bc', 'ca']];
        yield 'a maximum leaves the last ones out' => [[], 0, 1, ['', 'a', 'b', 'c']];
        yield 'a required member past the maximum' => [['c' => true], 0, 1, ['ac', 'bc', 'c']];
    }

    /** Recorded cases replay by seed: the presence is drawn first, then the value, absent or not. */
    public function drawsThePresenceBeforeTheValue(): void
    {
        $value = Gen::intBetween(0, 1000);
        $members = new ObjectMembers(['a' => $value, 'r' => $value, 'b' => $value], ['r' => true], 0, 9);
        for ($seed = 0; $seed < 20; ++$seed) {
            $random = new Random($seed);
            $expected = [];
            foreach (['a', 'r', 'b'] as $name) {
                $kept = $name === 'r' || Gen::bool()->generate($random)->value;
                $drawn = $value->generate($random)->value;
                if ($kept) {
                    $expected[$name] = $drawn;
                }
            }

            Assert::same($members->generate(new Random($seed))->value, $expected);
        }
    }

    public function dropsEveryOptionalFirstThenOneByOneThenShrinksWhatIsSent(): void
    {
        $node = $this->drawWith(static fn(array $value): bool => array_keys($value) === ['a', 'b', 'r'] && $value['a'] === 2 && $value['b'] === 1 && $value['r'] === 1);
        $candidates = [];
        foreach ($node->shrinks() as $candidate) {
            $candidates[] = $candidate->value;
        }

        Assert::same(array_slice($candidates, 0, 3), [['r' => 1], ['b' => 1, 'r' => 1], ['a' => 2, 'r' => 1]]);
        foreach (array_slice($candidates, 3) as $candidate) {
            Assert::same(array_keys($candidate), ['a', 'b', 'r']);
        }
        Assert::true(count($candidates) > 5);
        Assert::same(count(array_unique($candidates, SORT_REGULAR)), count($candidates));
    }

    public function theOnlyOptionalIsDroppedOnce(): void
    {
        $candidates = [];
        foreach ((new ObjectMembers(['a' => Gen::constant(1), 'b' => Gen::constant(2)], ['b' => true], 0, 9))->generate($this->keeping())->shrinks() as $candidate) {
            $candidates[] = $candidate->value;
        }

        Assert::same($candidates, [['b' => 2]]);
    }

    /** The order is what a recorded index of an exhaustive run points into. */
    public function enumeratesTheAbsentFirst(): void
    {
        $values = [];
        foreach ((new ObjectMembers(['a' => Gen::constant(1), 'b' => Gen::bool()], ['b' => true], 0, 9))->enumerate() as $node) {
            $values[] = $node->value;
        }

        Assert::same($values, [['b' => false], ['b' => true], ['a' => 1, 'b' => false], ['a' => 1, 'b' => true]]);
    }

    /** What an absent member would have been has no candidates of its own. */
    public function anAbsentMemberIsNotShrunk(): void
    {
        $node = $this->drawWith(static fn(array $value): bool => $value === ['r' => 0]);

        Assert::same(iterator_to_array($node->shrinks(), preserve_keys: false), []);
    }

    /** A member the floor brings in is sent, so it shrinks. */
    public function aMemberBroughtInByTheFloorShrinksToo(): void
    {
        $members = new ObjectMembers(['a' => Gen::intBetween(0, 3), 'b' => Gen::intBetween(0, 3)], [], 1, 9);
        $random = new Random(3);
        for ($draw = 0; $draw < 20; ++$draw) {
            $node = $members->generate($random);
            while (($next = $this->first($node)) instanceof Shrinkable) {
                Assert::true($next->value !== $node->value && $next->value !== []);
                $node = $next;
            }

            Assert::same($node->value, ['a' => 0]);
        }
    }

    public function anInfiniteMemberHasNoDomain(): void
    {
        Assert::same((new ObjectMembers(['a' => Gen::bool(), 'b' => Gen::constant(1)], ['b' => true], 0, 9))->domainSize(), 4);
        Assert::null((new ObjectMembers(['a' => Gen::string()], [], 0, 9))->domainSize());
    }

    /**
     * A body of many optional members, most of them absent, is minimised by
     * what it sends: its hidden values used to be tens of thousands of
     * candidates that changed nothing.
     */
    public function aWideObjectHasFewCandidates(): void
    {
        $list = ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'maxLength' => 20]];
        $properties = [];
        for ($index = 0; $index < 60; ++$index) {
            $properties['p' . $index] = $list;
        }
        $node = (new SchemaArbitraryCompiler())->compile(['type' => 'object', 'additionalProperties' => false, 'properties' => $properties])->generate(new Random(4));
        $steps = 0;
        while (($next = $this->first($node)) instanceof Shrinkable) {
            Assert::true($next->value !== $node->value);
            $node = $next;
            ++$steps;
        }

        Assert::same($node->value, []);
        Assert::same($steps, 1);
    }

    /** A source whose first boolean is true. */
    private function keeping(): Random
    {
        for ($seed = 0; ; ++$seed) {
            if (Gen::bool()->generate(new Random($seed))->value) {
                return new Random($seed);
            }
        }
    }

    /** @param Shrinkable<array<array-key, mixed>> $node */
    private function first(Shrinkable $node): ?Shrinkable
    {
        foreach ($node->shrinks() as $candidate) {
            return $candidate;
        }

        return null;
    }

    /** @param \Closure(array<array-key, mixed>): bool $wanted */
    private function drawWith(\Closure $wanted): Shrinkable
    {
        $members = new ObjectMembers(['a' => Gen::intBetween(0, 3), 'b' => Gen::intBetween(0, 3), 'r' => Gen::intBetween(0, 1)], ['r' => true], 0, 9);
        $random = new Random(9);
        for ($draw = 0; $draw < 2000; ++$draw) {
            $node = $members->generate($random);
            if ($wanted($node->value)) {
                return $node;
            }
        }

        throw new \LogicException('No such draw');
    }
}
