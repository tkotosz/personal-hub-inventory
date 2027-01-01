<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Presentation\Http\GraphQL\PublicGraphQLEndpoint;
use App\Presentation\Http\Operations\HealthEndpoint;
use App\Presentation\Http\Operations\McpToolsEndpoint;
use App\Presentation\Http\Operations\MetricsEndpoint;
use App\Presentation\Http\Site\SitePictureEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/**
 * The service over HTTP, on the platform's network (the gateways reach it; from outside only the
 * pictures of the owner's site): its GraphQL subgraphs, the pictures, its tool file, and the contract's
 * operations endpoints; then a request no route takes (404), and an exception (500).
 */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'inventory')
            ->pipe(Pipeline::choose(
                AdminGraphQLEndpoint::class,
                PublicGraphQLEndpoint::class,
                SitePictureEndpoint::class,
                McpToolsEndpoint::class,
                HealthEndpoint::class,
                MetricsEndpoint::class,
            ))
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
