<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * POST /graphql/public: the public subgraph (gateway-public calls it, for anyone). What it says comes from the copies
 * made for the owner's site and from nothing else.
 */
final readonly class PublicGraphQLEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Public GraphQL endpoint')
            ->pipe(Route::post('/graphql/public'))
            ->pipe(ReadGraphQLRequest::class)
            ->pipe(ExecutePublic::class)
            ->pipeError(AnswerNoGraphQLRequest::class);
    }
}
