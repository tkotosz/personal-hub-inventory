<?php

declare(strict_types=1);

namespace App\Infrastructure\Claude;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\ContractSpendLimitReachedException;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\EnforcedSpendLimitReachedException;
use App\Domain\Currency;
use App\Domain\MailReader;
use App\Domain\NotAnOrder;
use App\Domain\OrderMailFacts;
use App\Domain\ReadingFailed;
use App\Domain\ReadingNeeds;
use App\Domain\WaitingMail;
use Nyholm\Psr7\Factory\Psr17Factory;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Http\Client\ClientInterface;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;

/**
 * Mails read by Claude (Anthropic's API, one request a mail, about a cent each) with the key the
 * owner keeps in the hub's connections service. Every request has the same shape, so an error of
 * the API is never about one mail: the reading waits. What a reason says goes to the log: it holds
 * the kind of the error, never the mail or the key.
 */
final readonly class ClaudeMailReader implements MailReader
{
    public const string PROVIDER = 'anthropic';
    public const string MODEL = 'claude-opus-5-6';
    private const int MAX_TOKENS = 16000;

    /**
     * @param ClientInterface $http with a time limit of its own
     * @param Currency $currency of an amount the mail gives without one
     */
    public function __construct(
        private Connections $connections,
        private ClientInterface $http,
        private Currency $currency,
    ) {
    }

    public function read(WaitingMail $mail, array $shops, array $categories): OrderMailFacts|NotAnOrder|ReadingFailed
    {
        try {
            $key = $this->connections->credential(self::PROVIDER)->fields['key'] ?? '';
            if ($key === '') {
                return new ReadingFailed('The Anthropic connection has no key', true, ReadingNeeds::Key);
            }
            $message = $this->ask($key, OrderMailPrompt::about($mail, $shops, $categories));
        } catch (NoCredential $exception) {
            return new ReadingFailed($exception->getMessage(), true, ReadingNeeds::Key);
        } catch (ConnectionsUnavailable $exception) {
            return new ReadingFailed($exception->getMessage(), true);
        } catch (AuthenticationException) {
            // maybe the owner gave a new one: asked for anew next time
            $this->connections->forget(self::PROVIDER);

            return new ReadingFailed('Anthropic refused the key', true, ReadingNeeds::Key);
        } catch (APIStatusException $exception) {
            $type = $exception->getType();
            $needs = match (true) {
                $exception instanceof PaymentRequiredException,
                $exception instanceof EnforcedSpendLimitReachedException,
                $exception instanceof ContractSpendLimitReachedException => ReadingNeeds::Credit,
                $exception instanceof PermissionDeniedException => ReadingNeeds::Key,
                default => null,
            };

            return new ReadingFailed('Anthropic answered ' . ($type ?? "HTTP {$exception->status}"), true, $needs);
        } catch (AnthropicException) {
            return new ReadingFailed('Anthropic did not answer', true);
        }
        // a refusal, an answer cut off or out of shape: nothing in it can be used
        if ($message->stopReason !== 'end_turn') {
            return new ReadingFailed('The answer stopped: ' . ($message->stopReason ?? 'no reason'), false);
        }
        $answer = self::answerOf($message);

        return ($answer === null ? null : OrderMailAnswer::read(
            $answer,
            $mail,
            $shops,
            $categories,
            $this->currency,
        ))
            ?? new ReadingFailed('The answer does not have the shape asked for', false);
    }

    /** @throws AnthropicException */
    private function ask(string $key, string $content): BetaMessage
    {
        $factory = new Psr17Factory();
        $client = new Client(
            apiKey: $key,
            requestOptions: [
                'transporter' => $this->http,
                'requestFactory' => $factory,
                'streamFactory' => $factory,
                'uriFactory' => $factory,
                'maxRetries' => 1,
            ],
            // its spans would be the service's: no word of a mail belongs there
            openTelemetry: false,
        );

        return $client->beta->messages->create(
            maxTokens: self::MAX_TOKENS,
            messages: [['role' => 'user', 'content' => $content]],
            model: self::MODEL,
            // a request the model declines by mistake is answered by another one
            fallbacks: 'default',
            outputConfig: [
                'effort' => 'medium',
                'format' => ['type' => 'json_schema', 'schema' => OrderMailPrompt::answer()],
            ],
            system: OrderMailPrompt::INSTRUCTIONS,
            betas: ['server-side-fallback-2026-07-01'],
        );
    }

    /** @return array<array-key, mixed>|null */
    private static function answerOf(BetaMessage $message): ?array
    {
        foreach (array_reverse($message->content) as $block) {
            if ($block instanceof BetaTextBlock) {
                try {
                    $answer = json_decode($block->text, true);
                } catch (JsonException) {
                    return null;
                }

                return is_array($answer) ? $answer : null;
            }
        }

        return null;
    }
}
