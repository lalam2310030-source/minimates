<?php

namespace App\Console\Commands;

use App\Features\ProviderCommission\CommissionService;
use App\Models\TaskAssignment;
use Illuminate\Console\Command;

class SyncCommissionObligations extends Command
{
    protected $signature = 'commissions:sync';

    protected $description = 'Assess completed agreements and refresh financial closure from stored settlement evidence without changing work or original payment history';

    public function handle(): int
    {
        $count = 0;
        TaskAssignment::where('status', 'completed')->whereNotNull('completed_at')->select('id')->chunkById(100, function ($rows) use (&$count) {
            foreach ($rows as $row) {
                CommissionService::refresh($row->id, null, 'stored_financial_evidence_reviewed');
                $count++;
            }
        });
        $this->info('Commission assessments synchronized for '.$count.' completed assignments. No real funds moved.');

        return self::SUCCESS;
    }
}
