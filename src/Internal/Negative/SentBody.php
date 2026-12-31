<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\Operation;

/**
 * The operation as a misuse of its body sees it: the body is always sent.
 *
 * An optional body is judged like a required one once it is there, so the
 * misuse is built on valid cases that all carry it.
 *
 * @internal
 */
final readonly class SentBody
{
    public static function of(Operation $operation): Operation
    {
        if ($operation->requestBody === [] || ($operation->requestBody['required'] ?? false) === true) {
            return $operation;
        }

        return new Operation(
            key: $operation->key,
            operationId: $operation->operationId,
            method: $operation->method,
            path: $operation->path,
            parameters: $operation->parameters,
            requestBody: array_replace($operation->requestBody, ['required' => true]),
            responses: $operation->responses,
            security: $operation->security,
            servers: $operation->servers,
            dialect: $operation->dialect,
            webhook: $operation->webhook,
            summary: $operation->summary,
            description: $operation->description,
            tags: $operation->tags,
            deprecated: $operation->deprecated,
            extensions: $operation->extensions,
        );
    }
}
