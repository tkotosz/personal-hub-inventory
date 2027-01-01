<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `inventory_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the items in use, the mails
 * waiting to be read (they do not drain when the Claude API cannot be asked), and the kits visitors of the
 * owner's site see.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP inventory_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE inventory_outbox_pending gauge',
            'inventory_outbox_pending ' . $this->count('outbox'),
            '# HELP inventory_items_in_use Items in use (not gone, not deleted).',
            '# TYPE inventory_items_in_use gauge',
            'inventory_items_in_use ' . $this->count("items WHERE status = 'IN_USE' AND deleted_at IS NULL"),
            '# HELP inventory_order_mails_waiting Mails about orders not read yet.',
            '# TYPE inventory_order_mails_waiting gauge',
            'inventory_order_mails_waiting ' . $this->count('order_mails WHERE read_at IS NULL'),
            '# HELP inventory_kits_on_site Kits visitors of the owner\'s site see.',
            '# TYPE inventory_kits_on_site gauge',
            'inventory_kits_on_site ' . $this->count('site_kits WHERE content IS NOT NULL'),
        ]) . "\n";
    }

    /**
     * @param 'outbox'|"items WHERE status = 'IN_USE' AND deleted_at IS NULL"|'order_mails WHERE read_at IS NULL'
     *     |'site_kits WHERE content IS NOT NULL' $table
     */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
