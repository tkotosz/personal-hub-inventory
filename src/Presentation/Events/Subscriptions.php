<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the service listens to: its queue on the `events` exchange (named after the service;
 * the platform lets its broker user use only `inventory` and `inventory.*`) and the routing key
 * patterns bound to it: the search service asking for every search document again
 * (personal-hub contract/search.md), and files whose bytes are others now, or which were moved to
 * where this service may not read them (contract/files.md), as the site's pictures are made of
 * some. `db:migrate` declares them; the worker consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'inventory';

    /** @var list<string> */
    public const array PATTERNS = [
        'search.reindex.requested',
        'files.file.updated',
        'files.file.moved',
        'files.file.deleted',
        'files.file.restored',
        'files.file.purged',
    ];
}
