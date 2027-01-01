<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Infrastructure\Hub\HubFiles;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Files read from a stand-in of personal-hub's files service: what it is asked, and what is made of each answer. */
final class HubFilesTest extends TestCase
{
    public function testAFileIsAskedForAsThisService(): void
    {
        $answer = new MockResponse("\xFF\xD8 photo");

        self::assertSame("\xFF\xD8 photo", self::files($answer)->read('f/1'));
        self::assertSame(['GET', 'http://files:8080/ids/f%2F1'], [
            $answer->getRequestMethod(),
            $answer->getRequestUrl(),
        ]);
        self::assertContains('authorization: Bearer token-1', array_map(
            static fn (mixed $header): string => is_string($header) ? lcfirst($header) : '',
            (array) ($answer->getRequestOptions()['headers'] ?? []),
        ));
    }

    /** One that is gone, and one that is not this service's. */
    #[TestWith([404])]
    #[TestWith([403])]
    public function testNone(int $status): void
    {
        self::assertNull(self::files(new MockResponse('', ['http_code' => $status]))->read('f1'));
    }

    #[TestWith([500])]
    #[TestWith([401])]
    public function testItCanBeDown(int $status): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches("/It answered HTTP $status/");

        self::files(new MockResponse('', ['http_code' => $status]))->read('f1');
    }

    private static function files(MockResponse $answer): HubFiles
    {
        return new HubFiles(
            new Psr18Client(new MockHttpClient($answer), new Psr17Factory()),
            'http://files:8080',
            'token-1',
        );
    }
}
