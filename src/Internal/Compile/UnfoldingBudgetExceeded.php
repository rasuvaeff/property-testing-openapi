<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile;

/**
 * The definitions of a schema refer to each other so widely that unfolding
 * each on every path would not end in a useful time. Not a refusal: the root
 * is compiled again with a definition unfolded once per level
 * ({@see Definitions::within()}).
 *
 * @internal
 */
final class UnfoldingBudgetExceeded extends \RuntimeException {}
