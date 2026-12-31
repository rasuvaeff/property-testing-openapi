<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

/**
 * Raised by {@see CoverageReport::assertComplete()} when a selected operation
 * never ran a trial; the full report stays available in {@see $report}.
 *
 * @api
 */
final class CoverageIncomplete extends \RuntimeException implements OpenApiPropertyTestingException
{
    private function __construct(
        public readonly CoverageReport $report,
        string $message,
    ) {
        parent::__construct($message);
    }

    /** @internal the package raises its own failures */
    public static function forReport(CoverageReport $report): self
    {
        $parts = [];
        if ($report->uncovered !== []) {
            $parts[] = sprintf('%d of %d selected operation(s) never ran a trial (%s)', count($report->uncovered), count($report->selected), implode(', ', $report->uncovered));
        }
        foreach ($report->reasons as $key => $reason) {
            $parts[] = sprintf('operation "%s" cannot be generated: %s', $key, $reason);
        }
        foreach ($report->skipped as $key => $skipped) {
            foreach ($skipped as $part => $reason) {
                $parts[] = sprintf('operation "%s" skipped %s: %s', $key, $part, $reason);
            }
        }

        return new self($report, 'Operation coverage is incomplete: ' . implode('; ', $parts));
    }
}
