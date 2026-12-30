<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests\Internal\Compile;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\Definitions;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(Definitions::class)]
final class DefinitionsTest
{
    public function aListDefIsRefusedEvenWhenNothingRefersToIt(): void
    {
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: $defs member "N" must be a schema object');
        (new SchemaArbitraryCompiler())->compile(['$defs' => ['N' => [1]], 'type' => 'integer']);
    }

    public function theDefsGoOutOfScopeWithTheirRoot(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $compiler->compile(['$defs' => ['D' => ['type' => 'integer']], '$ref' => '#/$defs/D']);

        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: $ref "#/$defs/D" names no $defs member');
        $compiler->compile(['$ref' => '#/$defs/D']);
    }

    public function aDefReferencedTwiceCompilesTheSameBothTimes(): void
    {
        $schema = [
            '$defs' => ['D' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3]],
            'type' => 'object',
            'properties' => ['a' => ['$ref' => '#/$defs/D'], 'b' => ['$ref' => '#/$defs/D']],
            'required' => ['a', 'b'],
        ];
        $compiler = new SchemaArbitraryCompiler();

        $first = Gen::sample($compiler->compile($schema), count: 20, seed: 1);
        $second = Gen::sample($compiler->compile($schema), count: 20, seed: 1);

        Assert::same($second, $first);
        Assert::same($first, Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 20, seed: 1));
        foreach ($first as $value) {
            Assert::true(is_array($value) && is_int($value['a']) && is_int($value['b']));
        }
    }

    public function aRecursiveDefCompilesTheSameOnAReusedCompiler(): void
    {
        $schema = [
            '$defs' => ['Node' => ['type' => 'object', 'properties' => ['children' => ['type' => 'array', 'maxItems' => 2, 'items' => ['$ref' => '#/$defs/Node']]]]],
            '$ref' => '#/$defs/Node',
        ];
        $compiler = new SchemaArbitraryCompiler();

        $first = Gen::sample($compiler->compile($schema), count: 20, seed: 3);

        Assert::same(Gen::sample($compiler->compile($schema), count: 20, seed: 3), $first);
        Assert::same(Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 20, seed: 3), $first);
    }

    public function aDefInlinedIntoTwoConjunctionsIsNotItsOwnMember(): void
    {
        $schema = [
            '$defs' => ['D' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 5]],
            'type' => 'object',
            'properties' => [
                'a' => ['allOf' => [['$ref' => '#/$defs/D'], ['multipleOf' => 1]]],
                'b' => ['allOf' => [['$ref' => '#/$defs/D']]],
            ],
            'required' => ['a', 'b'],
        ];

        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 10, seed: 1) as $value) {
            Assert::true(is_array($value) && is_int($value['a']) && is_int($value['b']));
        }
    }

    /** Past its budget a root is compiled again, each definition once per level. */
    public function aRootPastItsBudgetIsTakenByLevels(): void
    {
        $definitions = new Definitions();
        $bodies = 0;
        $compiled = [];
        $reference = ['items' => ['$ref' => '#/$defs/A']];
        $plain = ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]];
        $root = static function () use ($definitions, &$bodies, &$compiled, $reference, $plain): string {
            if (!$definitions->isLevelled()) {
                Assert::same($definitions->atMost($reference, 0, 16), 16);
                Assert::false($definitions->isSpared($reference));
                for (; $bodies < 1000; ++$bodies) {
                    $definitions->bind('A', null, static fn(): bool => true);
                }

                return 'unfolded';
            }
            Assert::false($definitions->isSpared($reference));
            Assert::same($definitions->atMost($reference, 0, 16), 2);
            Assert::same($definitions->atMost($reference, 5, 16), 5);
            Assert::same($definitions->atMost($reference, 0, 1), 1);
            Assert::same($definitions->atMost($plain, 0, 16), 16);
            $last = static function () use ($definitions, &$compiled, $reference, $plain): ArbitraryInterface {
                $compiled[] = 'last';
                Assert::true($definitions->isSpared($reference));
                Assert::true($definitions->isSpared(['$ref' => '#/$defs/A']));
                Assert::false($definitions->isSpared($plain));

                return $definitions->levelled('C', static function () use ($definitions, &$compiled, $reference): ArbitraryInterface {
                    $compiled[] = 'below';
                    Assert::true($definitions->isSpared($reference));

                    return Gen::constant('below');
                });
            };
            $first = static function () use ($definitions, &$compiled, $last): ArbitraryInterface {
                $compiled[] = 'first';

                return $definitions->levelled('A', $last);
            };
            $value = $definitions->levelled('A', $first);
            Assert::same($definitions->levelled('A', $first), $value);
            Assert::false($definitions->isSpared($reference));
            Assert::notSame($definitions->levelled('B', static fn(): ArbitraryInterface => Gen::constant('other')), $value);

            return 'levelled';
        };

        Assert::same($definitions->within(['A' => []], $root), 'levelled');
        Assert::same($bodies, 500);
        Assert::same($compiled, ['first', 'last', 'below']);
        Assert::false($definitions->isLevelled());

        $bodies = 0;
        Assert::same($definitions->within(['A' => []], $root), 'levelled');
        Assert::same($bodies, 500);
        Assert::same($compiled, ['first', 'last', 'below', 'first', 'last', 'below']);
    }

    public function aDefinitionThatNeedsItselfAtTheLastLevelHasNoValue(): void
    {
        $definitions = new Definitions();
        $itself = static function () use ($definitions, &$itself): ArbitraryInterface {
            return $definitions->levelled('A', $itself);
        };
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: recursive schema "A" has no finite instance');

        $definitions->within(['A' => []], static function () use ($definitions, $itself): mixed {
            for ($body = 0; !$definitions->isLevelled(); ++$body) {
                $definitions->bind('A', null, static fn(): bool => true);
            }

            return $itself();
        });
    }
}
