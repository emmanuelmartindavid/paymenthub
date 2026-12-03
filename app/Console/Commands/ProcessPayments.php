<?php

namespace App\Console\Commands;

use App\Application\Payments\InboxProcessor;
use App\Application\Payments\PaymentOutbox;
use Illuminate\Console\Command;

final class ProcessPayments extends Command
{
    protected $signature = 'paymenthub:process {--limit=100 : Maximum processing rounds}';

    protected $description = 'Process due synthetic payment outbox and webhook inbox records';

    public function handle(PaymentOutbox $outbox, InboxProcessor $inbox): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');

            return self::INVALID;
        }

        $outbound = 0;
        $inbound = 0;
        for ($round = 0; $round < $limit; $round++) {
            $sent = $outbox->runOne();
            $received = $inbox->runOne();
            $outbound += (int) $sent;
            $inbound += (int) $received;
            if (! $sent && ! $received) {
                break;
            }
        }

        $this->info("Outbox rounds: {$outbound}; inbox rounds: {$inbound}");

        return self::SUCCESS;
    }
}
