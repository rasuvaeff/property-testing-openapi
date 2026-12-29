<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

/**
 * Process-local record of the operations a suite exercised and the response
 * statuses it observed, attached with {@see ContractSuite::coverage()}.
 *
 * Hold one instance for the whole run — a static property of the test class
 * is enough — because a suite rebuilt per test case must share it to
 * accumulate. Nothing here is global: a second instance is a second,
 * independent record.
 *
 * @api
 */
final class OperationCoverage
{
    /** @var array<string, array<int, positive-int>> */
    private array $statuses = [];

    /** @var array<string, array<string, string>> */
    private array $skipped = [];

    public function record(string $operationKey, int $status): void
    {
        $this->statuses[$operationKey][$status] = ($this->statuses[$operationKey][$status] ?? 0) + 1;
    }

    /**
     * Records a part of an operation the run did not exercise — a phase the
     * document gives no constructible case for, a request media type the
     * generator does not draw — with the reason. A report with a skip is not
     * complete: "covered" no longer claims what never ran (#185).
     */
    public function skip(string $operationKey, string $part, string $reason): void
    {
        $this->skipped[$operationKey][$part] = $reason;
    }

    /**
     * The exercised operation keys in first-seen order.
     *
     * @return list<string>
     */
    public function exercised(): array
    {
        return array_keys($this->statuses);
    }

    /**
     * Restricts the record to the given selection: covered and uncovered keys
     * keep the selection order, and statuses are reported only for selected
     * operations, sorted ascending per operation.
     *
     * @param list<string> $selected
     * @param \Closure(string): (null|string)|null $refusal why an uncovered
     *        operation cannot be generated, asked for those only
     */
    public function report(array $selected, ?\Closure $refusal = null): CoverageReport
    {
        $selected = array_values(array_unique($selected));
        $covered = [];
        $uncovered = [];
        $statuses = [];
        $skipped = [];
        $reasons = [];
        foreach ($selected as $key) {
            if (isset($this->skipped[$key])) {
                $skipped[$key] = $this->skipped[$key];
            }
            if (!isset($this->statuses[$key])) {
                $uncovered[] = $key;
                $reason = $refusal instanceof \Closure ? $refusal($key) : null;
                if ($reason !== null) {
                    $reasons[$key] = $reason;
                }

                continue;
            }
            $covered[] = $key;
            $observed = $this->statuses[$key];
            ksort($observed);
            $statuses[$key] = $observed;
        }

        return new CoverageReport(selected: $selected, covered: $covered, uncovered: $uncovered, statuses: $statuses, skipped: $skipped, reasons: $reasons);
    }
}
