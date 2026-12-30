<?php

declare(strict_types=1);

namespace App\Application\SendOrderAlerts;

use App\Application\SendOrderAlerts\Component\SendDueAlerts;
use App\Application\SendOrderAlerts\Data\AlertRound;
use App\Application\SendOrderAlerts\Data\AlertsSent;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind the worker's minute: what is due to be told of the orders sent, once each. */
final readonly class SendOrderAlerts
{
    /** @return Pipeline<AlertRound, AlertsSent, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AlertRound::class, 'Send order alerts')
            ->pipe(SendDueAlerts::class);
    }
}
