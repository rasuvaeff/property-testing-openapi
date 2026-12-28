<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests\Support\Mutation;

use Internal\Container\Container;
use Testo\Common\PluginConfigurator;
use Testo\Pipeline\InterceptorCollector;

/**
 * Registers {@see MutantFailFastInterceptor} in the processes Infection starts
 * for a mutant. It sets INFECTION=1 for those only, so the initial run and
 * every ordinary run are left as they are.
 *
 * @internal
 */
final readonly class MutantFailFastPlugin implements PluginConfigurator
{
    #[\Override]
    public function configure(Container $container): void
    {
        if (getenv('INFECTION') !== '1') {
            return;
        }

        $container->get(InterceptorCollector::class)->addInterceptor(new MutantFailFastInterceptor());
    }
}
