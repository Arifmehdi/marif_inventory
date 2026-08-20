<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Support\Sequence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Posts double-entry journal entries.
 *
 * Every entry goes through here, which is what guarantees the ledger stays in
 * balance: an unbalanced set of lines is refused outright rather than written
 * and reconciled later.
 */
class LedgerService
{
    /**
     * Cached account id lookup, keyed by account code.
     *
     * @var array<string, int>|null
     */
    private ?array $accountIds = null;

    /**
     * @param  list<array{code: string, debit?: float, credit?: float, memo?: string}>  $lines
     */
    public function post(
        string $narration,
        array $lines,
        ?CarbonInterface $date = null,
        ?Model $source = null,
        bool $isManual = false,
    ): JournalEntry {
        $lines = array_values(array_filter(
            $lines,
            fn (array $line) => round((float) ($line['debit'] ?? 0), 2) !== 0.0
                || round((float) ($line['credit'] ?? 0), 2) !== 0.0,
        ));

        if (count($lines) < 2) {
            throw new RuntimeException('A journal entry needs at least two lines.');
        }

        $debit = round(array_sum(array_map(fn ($l) => (float) ($l['debit'] ?? 0), $lines)), 2);
        $credit = round(array_sum(array_map(fn ($l) => (float) ($l['credit'] ?? 0), $lines)), 2);

        if (abs($debit - $credit) >= 0.01) {
            throw new RuntimeException(
                "Journal entry is out of balance: debits {$debit}, credits {$credit}."
            );
        }

        return DB::transaction(function () use ($narration, $lines, $date, $source, $isManual) {
            $entry = JournalEntry::create([
                'reference' => $this->nextReference(),
                'entry_date' => ($date ?? now())->toDateString(),
                'narration' => $narration,
                'user_id' => Auth::id(),
                'source_type' => $source ? $source::class : null,
                'source_id' => $source?->getKey(),
                'is_manual' => $isManual,
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'account_id' => $this->accountId($line['code']),
                    'debit' => round((float) ($line['debit'] ?? 0), 2),
                    'credit' => round((float) ($line['credit'] ?? 0), 2),
                    'memo' => $line['memo'] ?? null,
                ]);
            }

            return $entry;
        });
    }

    /**
     * Remove the entries a document generated, used when a document is edited
     * or cancelled so the ledger never carries a stale posting.
     */
    public function reverseFor(Model $source): void
    {
        JournalEntry::where('source_type', $source::class)
            ->where('source_id', $source->getKey())
            ->each(fn (JournalEntry $entry) => $entry->delete());
    }

    public function accountId(string $code): int
    {
        $this->accountIds ??= Account::pluck('id', 'code')->all();

        if (! isset($this->accountIds[$code])) {
            throw new RuntimeException("Unknown ledger account code [{$code}].");
        }

        return (int) $this->accountIds[$code];
    }

    private function nextReference(): string
    {
        return Sequence::next('journal_entries', 'JV');
    }
}
