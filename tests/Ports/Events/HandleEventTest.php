<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\AnswerReindex\AnswerReindex;
use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\AnswerReindex\Data\Reindexed;
use App\Application\ForgetSitePictures\Data\FileChanged;
use App\Application\ForgetSitePictures\Data\PicturesForgotten;
use App\Application\ForgetSitePictures\ForgetSitePictures;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: search's reindex request and a file's change made into the use case's command,
 * handled once (a repeat skipped), and a use case that broke thrown, so the message stays on the
 * queue.
 */
final class HandleEventTest extends TestCase
{
    public function testTheEventIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $answer = Pipeline::for(ReindexAsked::class)->pipe(
            static function (ReindexAsked $asked) use (&$received): Reindexed {
                $received[] = $asked;

                return new Reindexed(3);
            },
        );
        $handle = self::handler($answer);
        $event = new CloudEvent(
            'e1',
            'search',
            'search.reindex.requested',
            ['reindexId' => 'r1', 'services' => ['inventory', 'files']],
        );

        $handle($event);
        $handle($event);

        self::assertEquals([new ReindexAsked('r1', ['inventory', 'files'])], $received);
    }

    public function testEveryServiceIsNull(): void
    {
        $received = [];
        $answer = Pipeline::for(ReindexAsked::class)->pipe(
            static function (ReindexAsked $asked) use (&$received): Reindexed {
                $received[] = $asked;

                return new Reindexed(0);
            },
        );

        self::handler($answer)(new CloudEvent(
            'e2',
            'search',
            'search.reindex.requested',
            ['reindexId' => 'r2', 'services' => null],
        ));

        self::assertEquals([new ReindexAsked('r2', null)], $received);
    }

    public function testAFileThatIsAnotherOneNowOrElsewhere(): void
    {
        $received = [];
        $handle = self::handler(Pipeline::for(FileChanged::class)->pipe(
            static function (FileChanged $file) use (&$received): PicturesForgotten {
                $received[] = $file->fileId;

                return new PicturesForgotten();
            },
        ), ForgetSitePictures::class);

        foreach (['updated', 'moved', 'deleted', 'restored', 'purged'] as $change) {
            self::assertContains("files.file.$change", Subscriptions::PATTERNS);
            $data = ['id' => "f $change", 'path' => 'inventory/kits/k1/left.jpg'];
            $handle(new CloudEvent("e $change", 'files', "files.file.$change", $data));
        }

        self::assertSame(['f updated', 'f moved', 'f deleted', 'f restored', 'f purged'], $received);
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'ResendDocuments');
        $handle = self::handler(StandIn::giving($broke));

        try {
            $handle(new CloudEvent('e1', 'search', 'search.reindex.requested', ['reindexId' => 'r1']));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    /**
     * @param StandIn|Pipeline<ReindexAsked, Reindexed, BrokenPipe>
     *     |Pipeline<FileChanged, PicturesForgotten, BrokenPipe> $answer
     * @param class-string $useCase
     */
    private static function handler(StandIn|Pipeline $answer, string $useCase = AnswerReindex::class): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([$useCase => $answer]),
            Deduplication::class => new Deduplication($pdo),
        ])->get(HandleEvent::class);
    }
}
