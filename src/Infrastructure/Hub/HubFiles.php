<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\Files;
use Nyholm\Psr7\Request;
use Psr\Http\Client\ClientInterface;
use RuntimeException;
use Throwable;

/** Files of personal-hub's files service (its contract/files.md), as this service: its own folder, `inventory/`. */
final readonly class HubFiles implements Files
{
    public function __construct(private ClientInterface $http, private string $url, private string $token)
    {
    }

    public function read(string $fileId): ?string
    {
        try {
            $answer = $this->http->sendRequest(new Request(
                'GET',
                "$this->url/ids/" . rawurlencode($fileId),
                ['authorization' => "Bearer $this->token"],
            ));
            $status = $answer->getStatusCode();

            return match (true) {
                $status === 200 => (string) $answer->getBody(),
                $status === 403, $status === 404 => null,
                default => throw new RuntimeException("It answered HTTP $status"),
            };
        } catch (Throwable $exception) {
            throw new RuntimeException('The files service did not answer: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
