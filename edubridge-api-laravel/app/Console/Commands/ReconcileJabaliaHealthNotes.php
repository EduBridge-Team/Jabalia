<?php

namespace App\Console\Commands;

use App\Support\JabaliaHealthNotes;
use Illuminate\Console\Command;

class ReconcileJabaliaHealthNotes extends Command
{
    protected $signature = 'jabalia:health-notes:reconcile
        {--status : Show the restore lock state without changing anything}
        {--force : Reconcile even when the notes are not locked}';

    protected $description = 'Reconcile restored Jabalia health notes against the content-free ledger, then lift the restore lock';

    public function handle(): int
    {
        $guard = JabaliaHealthNotes::guard();
        if (!$guard) {
            $this->error('The health note guard row is missing. Run migrations before reconciling.');

            return self::FAILURE;
        }
        $this->line('Locked: '.($guard->locked ? 'yes' : 'no'));
        $this->line('Reason: '.($guard->locked_reason ?? '-'));
        $this->line('Backup captured at: '.($guard->captured_at ?? '-'));
        $this->line('Last reconciled at: '.($guard->reconciled_at ?? '-'));
        if ($this->option('status')) {
            return self::SUCCESS;
        }
        if (!$guard->locked && !$this->option('force')) {
            $this->info('Health notes are not locked; nothing to reconcile. Use --force to re-check anyway.');

            return self::SUCCESS;
        }

        // Aggregate counts only: never print note text, file names or student names.
        foreach (JabaliaHealthNotes::reconcile() as $name => $count) {
            $this->line(str_pad($name, 28).$count);
        }
        $this->info('Reconciled. Health notes are unlocked; the director must review any note marked for review.');

        return self::SUCCESS;
    }
}
