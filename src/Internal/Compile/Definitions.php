<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * The `$defs` of the Schema Object being compiled and the bindings a
 * recursive def is compiled under.
 *
 * The contract compiles a schema that refers to itself — a tree whose
 * `children` are trees — as `$defs` plus a local `{$ref: '#/$defs/<name>'}`
 * for every reference back into the cycle. Generation unfolds that a
 * bounded number of levels: a def is compiled once with its own name bound
 * to the previous level's arbitrary, and once with the name bound to
 * nothing — the leaf, where every reference back to it is unproducible and
 * the containers around it leave it out. This is the mutable state that
 * threads through the compiler's recursion; the compiler itself stays
 * immutable.
 *
 * @internal
 */
final class Definitions
{
    /** Definition bodies one root compiles before it is taken level by level. */
    private const int UNFOLDING_BUDGET = 500;

    /** Levels a widely connected root unfolds before it takes the short ways. */
    private const int LEVELS = 1;

    /** Items of a list in such a root that unfold more definitions. */
    private const int LEVELLED_ITEMS = 2;

    private int $unfolded = 0;

    /** The levels left to unfold, `null` while every path unfolds its own. */
    private ?int $level = null;

    /** @var array<string, ArbitraryInterface<mixed>> a def by its name and level */
    private array $levels = [];

    /** @var array<string, true> defs whose last level is being compiled */
    private array $closing = [];

    /** @var array<string, array<string, mixed>> */
    private array $defs = [];

    /**
     * A def name bound to an arbitrary while its body is compiled, or to
     * `null` while its leaf is: the level below the last one.
     *
     * @var array<string, ArbitraryInterface<mixed>|null>
     */
    private array $bindings = [];

    /** @var array<string, true> defs whose body is being merged into an `allOf` */
    private array $merging = [];

    /**
     * Runs $compile with the `$defs` of a Schema Object root in scope. Roots
     * do not nest — a `$defs` map sits on the root the contract emits it on,
     * and every reference into it is resolved against that one map.
     *
     * @template T
     *
     * @param array<array-key, mixed> $defs
     * @param callable(): T $compile
     *
     * @return T
     */
    public function within(array $defs, callable $compile): mixed
    {
        $outer = $this->defs;
        /** @var mixed $body */
        foreach ($defs as $name => $body) {
            if (!is_array($body) || ($body !== [] && array_is_list($body))) {
                throw UnsupportedGeneration::forSchema(sprintf('$defs member "%s" must be a schema object', (string) $name));
            }
            /** @var array<string, mixed> $body */
            $this->defs[(string) $name] = $body;
        }

        try {
            $this->unfolded = 0;

            try {
                return $compile();
            } catch (UnfoldingBudgetExceeded) {
                $this->level = self::LEVELS;

                try {
                    return $compile();
                } catch (Unproducible $leaf) {
                    throw UnsupportedGeneration::forSchema(sprintf('recursive schema "%s" has no finite instance', $leaf->getMessage()));
                }
            }
        } finally {
            $this->defs = $outer;
            $this->level = null;
            $this->levels = [];
        }
    }

    /**
     * Whether the schema is to be done without where the one around it can: the
     * root is past its levels, and a reference anywhere inside would unfold
     * more of it. An optional member is left out then, a list stays empty, a
     * nullable value is `null` and a union takes another branch, so that the
     * value ends.
     *
     * @param array<array-key, mixed> $schema
     */
    public function isSpared(array $schema): bool
    {
        return $this->level === 0 && $this->refers($schema);
    }

    /**
     * The longest list of such items: each unfolds its definitions anew.
     *
     * @param array<array-key, mixed> $items
     * @param int<0, max> $minimum
     * @param int<0, max> $maximum
     * @return int<0, max>
     */
    public function atMost(array $items, int $minimum, int $maximum): int
    {
        return $this->level === null || !$this->refers($items) ? $maximum : min($maximum, max($minimum, self::LEVELLED_ITEMS));
    }

    /** @param array<array-key, mixed> $schema */
    private function refers(array $schema): bool
    {
        if (isset($schema['$ref'])) {
            return true;
        }
        foreach (array_keys($schema) as $keyword) {
            if (is_array($schema[$keyword]) && $this->refers($schema[$keyword])) {
                return true;
            }
        }

        return false;
    }

    public function isLevelled(): bool
    {
        return $this->level !== null;
    }

    /**
     * A def at the present level, compiled once for all the paths to it. At
     * the last level a def that needs itself has no value there.
     *
     * @param callable(): ArbitraryInterface<mixed> $compile
     * @return ArbitraryInterface<mixed>
     */
    public function levelled(string $name, callable $compile): ArbitraryInterface
    {
        $level = $this->level ?? 0;
        $key = $level . ':' . $name;
        if (isset($this->levels[$key])) {
            return $this->levels[$key];
        }
        if (isset($this->closing[$name])) {
            throw new Unproducible($name);
        }
        if ($level === 0) {
            $this->closing[$name] = true;
        }
        $this->level = max(0, $level - 1);

        try {
            return $this->levels[$key] = $compile();
        } finally {
            $this->level = $level;
            unset($this->closing[$name]);
        }
    }

    /** Counts one more body compiled on a path of its own. */
    private function unfold(): void
    {
        if (++$this->unfolded > self::UNFOLDING_BUDGET) {
            throw new UnfoldingBudgetExceeded();
        }
    }

    /**
     * The def a local reference names, by the pointer the contract wrote —
     * `#/$defs/components.schemas.Node`, the name JSON-Pointer-escaped.
     *
     * @return array{string, array<string, mixed>} the name and its body
     */
    public function target(mixed $reference): array
    {
        if (!is_string($reference) || !str_starts_with($reference, '#/$defs/')) {
            throw UnsupportedGeneration::forSchema(sprintf(
                '$ref "%s" is not a local reference into the schema\'s $defs',
                is_string($reference) ? $reference : get_debug_type($reference),
            ));
        }
        /** @var non-empty-string $reference */
        $name = str_replace(['~1', '~0'], ['/', '~'], substr($reference, strlen('#/$defs/')));
        if (!array_key_exists($name, $this->defs)) {
            throw UnsupportedGeneration::forSchema(sprintf('$ref "%s" names no $defs member', $reference));
        }

        return [$name, $this->defs[$name]];
    }

    public function isBound(string $name): bool
    {
        return array_key_exists($name, $this->bindings);
    }

    /**
     * What a reference to a bound def compiles to: the previous level, or
     * nothing at the leaf.
     *
     * @return null|ArbitraryInterface<mixed>
     */
    public function bound(string $name): ?ArbitraryInterface
    {
        return $this->bindings[$name] ?? null;
    }

    /**
     * Runs $compile with $name bound — to the level below, or to nothing.
     *
     * @template T
     *
     * @param callable(): T $compile
     *
     * @param null|ArbitraryInterface<mixed> $level
     * @return T
     */
    public function bind(string $name, ?ArbitraryInterface $level, callable $compile): mixed
    {
        $this->unfold();
        $this->bindings[$name] = $level;

        try {
            return $compile();
        } finally {
            unset($this->bindings[$name]);
        }
    }

    /**
     * Runs $compile with $names marked as inlined into an `allOf`, so a body
     * that puts itself into its own conjunction is refused rather than
     * inlined without end.
     *
     * @template T
     *
     * @param list<string> $names
     * @param callable(): T $compile
     *
     * @return T
     */
    public function inlining(array $names, callable $compile): mixed
    {
        foreach ($names as $name) {
            if (isset($this->merging[$name])) {
                throw UnsupportedGeneration::forSchema(sprintf('$defs member "%s" is an allOf member of itself', $name));
            }
            $this->merging[$name] = true;
        }

        try {
            return $compile();
        } finally {
            foreach ($names as $name) {
                unset($this->merging[$name]);
            }
        }
    }
}
