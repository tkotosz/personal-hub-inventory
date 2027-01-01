<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** The request executed on the public subgraph, its result (data and errors) answered as JSON with 200. */
final readonly class ExecutePublic
{
    public function __construct(private PublicSubgraph $public, private Respond $respond)
    {
    }

    public function __invoke(GraphQLRequest $request): ResponseInterface
    {
        return $this->respond->json(
            200,
            $this->public->subgraph()->execute($request->query, $request->variables, $request->operationName),
        );
    }
}
