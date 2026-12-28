<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests\Support\Mutation;

use Rasuvaeff\PropertyTesting\Property;
use Testo\Core\Context\SuiteInfo;
use Testo\Core\Context\SuiteResult;
use Testo\Core\Context\TestInfo;
use Testo\Core\Context\TestResult;
use Testo\Core\Definition\CaseDefinition;
use Testo\Core\Definition\TestDefinition;
use Testo\Core\Value\Status;
use Testo\Pipeline\Attribute\InterceptorOptions;
use Testo\Pipeline\Middleware\TestRunInterceptor;
use Testo\Pipeline\Middleware\TestSuiteRunInterceptor;

/**
 * Ends a mutant's process at its first failed test. One failure already decides
 * the verdict, and Testo has no stop-on-failure of its own, so a killed mutant
 * used to pay for every other test that covers it, the 1550-run zoo property
 * included.
 *
 * Shrinking is left out for the same reason: nobody reads a mutant's
 * counterexample. The phase is dropped around #[Property] tests only — other
 * tests run properties of their own and assert what they shrink to.
 *
 * Cheap tests go first, by the largest number of runs a property asks for:
 * otherwise a mutant that a unit test kills in milliseconds waits for the zoo
 * property first. Testo's own order is the file system's.
 *
 * None of this may fail a test on unmutated source: every mutant that test
 * covers would count as killed. `composer mutation` runs the suite this way
 * once before Infection starts.
 *
 * Sits inside the data provider, so a failing data set ends the run too.
 *
 * @internal
 */
#[InterceptorOptions(order: InterceptorOptions::ORDER_DATA_PROVIDER + 1)]
final readonly class MutantFailFastInterceptor implements TestRunInterceptor, TestSuiteRunInterceptor
{
    private const string PHASES = 'PROPERTY_PHASES';

    /**
     * @param callable(SuiteInfo): SuiteResult $next
     */
    #[\Override]
    public function runTestSuite(SuiteInfo $info, callable $next): SuiteResult
    {
        foreach ($info->testCases->getCases() as $case) {
            $case->tests->sort(static fn(TestDefinition $a, TestDefinition $b): int => self::runs($a) <=> self::runs($b));
        }

        $info->testCases->sort(static fn(CaseDefinition $a, CaseDefinition $b): int => self::caseRuns($a) <=> self::caseRuns($b));

        return $next($info);
    }

    /**
     * @param callable(TestInfo): TestResult $next
     */
    #[\Override]
    public function runTest(TestInfo $info, callable $next): TestResult
    {
        $isProperty = $info->testDefinition->reflection->getAttributes(Property::class) !== [];

        if ($isProperty) {
            putenv(self::PHASES . '=examples,corpus,random');
        }

        try {
            $result = $next($info);
        } finally {
            if ($isProperty) {
                putenv(self::PHASES);
            }
        }

        if ($result->status->isFailure() || $result->status === Status::Aborted) {
            fwrite(\STDOUT, sprintf("Stopped at the first failed test: %s\n%s\n", $info->identity->fqn(), $result->failure?->getMessage() ?? ''));

            exit(1);
        }

        return $result;
    }

    private static function caseRuns(CaseDefinition $case): int
    {
        return max([0, ...array_values(array_map(self::runs(...), $case->tests->getTests()))]);
    }

    private static function runs(TestDefinition $test): int
    {
        $runs = 0;

        foreach ($test->reflection->getAttributes(Property::class) as $attribute) {
            $runs = max($runs, $attribute->newInstance()->runs);
        }

        return $runs;
    }
}
