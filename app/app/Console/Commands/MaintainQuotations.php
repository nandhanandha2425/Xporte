<?php

namespace App\Console\Commands;

use App\Domain\Quotations\QuotationMaintenance;
use Illuminate\Console\Command;

class MaintainQuotations extends Command
{
    protected $signature = 'quotation:maintenance {task : deadlines, follow-ups, offers, or retention}';

    protected $description = 'Process quotation reminders, deadlines, expiration, or privacy retention';

    public function handle(QuotationMaintenance $maintenance): int
    {
        switch ($this->argument('task')) {
            case 'deadlines':
                $maintenance->deadlines();
                break;
            case 'follow-ups':
                $maintenance->followUps();
                break;
            case 'offers':
                $maintenance->offers();
                break;
            case 'retention':
                $maintenance->retention();
                break;
            default:
                $this->error('Choose deadlines, follow-ups, offers, or retention.');

                return self::INVALID;
        }

        return self::SUCCESS;
    }
}
