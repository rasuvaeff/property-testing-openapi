<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Data\DataProvider;
use Testo\Test;

/** The quick start of both READMEs is the project PHPUnit runs in `examples/quick-start/`. */
#[Test]
#[CoversNothing]
final class QuickStartTest
{
    #[DataProvider('fileProvider')]
    public function theReadmeShowsTheRunnableProject(string $readme, string $language, string $file): void
    {
        $root = dirname(__DIR__);

        Assert::string((string) file_get_contents($root . '/' . $readme))
            ->contains(sprintf("```%s\n%s\n```", $language, trim((string) file_get_contents($root . '/examples/quick-start/' . $file))));
    }

    public static function fileProvider(): iterable
    {
        foreach (['README.md', 'README.ru.md'] as $readme) {
            yield $readme . ' document' => [$readme, 'json', 'openapi.json'];
            yield $readme . ' test' => [$readme, 'php', 'tests/ApiContractTest.php'];
        }
    }
}
