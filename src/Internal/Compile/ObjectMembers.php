<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Enumerable;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Random;
use Rasuvaeff\PropertyTesting\Shrinkable;

/**
 * The declared members of an object: every required one, and the optional ones
 * the draw keeps.
 *
 * An absent member is drawn too, so that the floor can bring it in without a
 * second draw, but it is not shrunk: its candidates are all the same object. A
 * body of a hundred optional members had tens of thousands of them, and
 * minimising one took a minute.
 *
 * @internal
 *
 * @implements Enumerable<array<array-key, mixed>>
 */
final readonly class ObjectMembers implements Enumerable
{
    /**
     * @param non-empty-array<array-key, ArbitraryInterface<mixed>> $members in declaration order
     * @param array<array-key, true> $required
     * @param int $floor the member count the optionals have to reach, absent
     *        ones brought in in declaration order
     * @param int $maximum the member count past which a present optional is
     *        left out, last declared first
     */
    public function __construct(
        private array $members,
        private array $required,
        private int $floor,
        private int $maximum,
    ) {}

    #[\Override]
    public function generate(Random $random): Shrinkable
    {
        $kept = [];
        $trees = [];
        foreach ($this->members as $name => $member) {
            $kept[$name] = isset($this->required[$name]) || Gen::bool()->generate($random)->value;
            $trees[$name] = $member->generate($random);
        }

        return $this->tree($trees, $kept);
    }

    #[\Override]
    public function domainSize(): ?int
    {
        return $this->domain()->domainSize();
    }

    #[\Override]
    public function enumerate(): iterable
    {
        foreach ($this->domain()->enumerate() as $node) {
            yield $node->map(function (array $fields): array {
                $kept = array_map(static fn(mixed $field): bool => is_array($field) && ($field['kept'] ?? false) === true, $fields);

                return $this->pick(array_map(static fn(mixed $field): mixed => is_array($field) ? ($field['value'] ?? null) : null, $fields), $kept);
            });
        }
    }

    /** @return Enumerable<array<array-key, mixed>> */
    private function domain(): Enumerable
    {
        $fields = [];
        foreach ($this->members as $name => $member) {
            $fields[(string) $name] = Gen::record(['kept' => isset($this->required[$name]) ? Gen::constant(value: true) : Gen::bool(), 'value' => $member]);
        }
        /** @var Enumerable<array<array-key, mixed>> $domain */
        $domain = Gen::record($fields);

        return $domain;
    }

    /**
     * @param array<array-key, Shrinkable<mixed>> $trees
     * @param array<array-key, bool> $kept
     * @return Shrinkable<array<array-key, mixed>>
     */
    private function tree(array $trees, array $kept): Shrinkable
    {
        $visible = $this->pick($trees, $kept);

        return Shrinkable::of(
            array_map(static fn(Shrinkable $tree): mixed => $tree->value, $visible),
            function () use ($trees, $kept, $visible): \Generator {
                $optional = array_keys(array_diff_key($visible, $this->required));
                foreach (count($optional) > 1 ? [$optional, ...array_chunk($optional, 1)] : [$optional] as $dropped) {
                    $fewer = array_replace($kept, array_fill_keys($dropped, value: false));
                    if (array_keys($this->pick($trees, $fewer)) !== array_keys($visible)) {
                        yield $this->tree($trees, $fewer);
                    }
                }
                foreach (array_keys($visible) as $name) {
                    foreach ($trees[$name]->shrinks() as $smaller) {
                        yield $this->tree(array_replace($trees, [$name => $smaller]), $kept);
                    }
                }
            },
        );
    }

    /**
     * The members that are sent, those the floor brings in last.
     *
     * @template T
     *
     * @param array<array-key, T> $members
     * @param array<array-key, bool> $kept
     * @return array<array-key, T>
     */
    private function pick(array $members, array $kept): array
    {
        $picked = [];
        $absent = [];
        foreach ($members as $name => $member) {
            if (isset($this->required[$name]) || ($kept[$name] && count($picked) < $this->maximum)) {
                $picked[$name] = $member;
            } else {
                $absent[$name] = $member;
            }
        }

        return $picked + array_slice($absent, 0, max(0, $this->floor - count($picked)), preserve_keys: true);
    }
}
