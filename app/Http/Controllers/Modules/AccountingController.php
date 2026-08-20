<?php

namespace App\Http\Controllers\Modules;

use App\Facades\Setting;
use App\Http\Controllers\Concerns\RendersTables;
use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountingController extends Controller
{
    use RendersTables;

    public function accounts(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $type = $request->string('type')->trim()->value();

        $rows = DB::table('accounts')
            ->leftJoin('journal_lines', 'journal_lines.account_id', '=', 'accounts.id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('accounts.name', 'like', "%{$search}%")
                    ->orWhere('accounts.code', 'like', "%{$search}%");
            }))
            ->when($type, fn ($q) => $q->where('accounts.type', $type))
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type', 'accounts.normal_balance')
            ->orderBy('accounts.code')
            ->select(
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.type',
                'accounts.normal_balance',
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit'),
            )
            ->paginate(30)
            ->withQueryString()
            ->through(function ($r) {
                $debit = (float) $r->debit;
                $credit = (float) $r->credit;
                $balance = $r->normal_balance === 'debit' ? $debit - $credit : $credit - $debit;

                return [
                    'id' => $r->id,
                    'code' => $r->code,
                    'name' => $r->name,
                    'type' => $r->type,
                    'normal_balance' => $r->normal_balance,
                    'balance' => $this->money($balance),
                    '_tone' => $balance < 0 ? 'negative' : null,
                    '_form' => [
                        'code' => $r->code,
                        'name' => $r->name,
                        'type' => $r->type,
                        'normal_balance' => $r->normal_balance,
                    ],
                ];
            });

        return $this->table(
            title: 'Chart of accounts',
            description: 'The ledger accounts every transaction is posted against.',
            columns: [
                $this->column('code', 'Code'),
                $this->column('name', 'Account'),
                $this->column('type', 'Type', 'badge'),
                $this->column('normal_balance', 'Normal side', 'badge'),
                $this->column('balance', 'Balance', 'money', 'right'),
            ],
            rows: $rows,
            summary: [
                $this->tile('Accounts', (string) DB::table('accounts')->count()),
                $this->tile('Postings', (string) DB::table('journal_lines')->count()),
            ],
            filters: ['search' => $search, 'type' => $type],
            searchPlaceholder: 'Search code or account name',
            fields: [
                $this->field('code', 'Account code', 'text', required: true, width: 'half',
                    help: 'Assets 1xxx, liabilities 2xxx, equity 3xxx, income 4xxx, expenses 5xxx.'),
                $this->field('name', 'Account name', 'text', required: true, width: 'half'),
                $this->field('type', 'Type', 'select', required: true, width: 'half',
                    options: $this->enumOptions(['asset', 'liability', 'equity', 'income', 'expense'])),
                $this->field('normal_balance', 'Normal balance', 'select', required: true, width: 'half',
                    options: $this->enumOptions(['debit', 'credit']),
                    help: 'Assets and expenses are debit balances; everything else is credit.'),
            ],
            routes: [
                'store' => route('accounting.accounts.store', absolute: false),
                'update' => route('accounting.accounts.update', ['account' => '__ID__'], absolute: false),
                'destroy' => route('accounting.accounts.destroy', ['account' => '__ID__'], absolute: false),
            ],
            managePermission: 'accounts.manage',
            recordLabel: 'account',
        );
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $account = Account::create($this->validateAccount($request) + ['is_active' => true, 'is_system' => false]);

        $this->toast("Account {$account->code} was added.");

        return back();
    }

    public function updateAccount(Request $request, Account $account): RedirectResponse
    {
        $data = $this->validateAccount($request, $account);

        // System accounts are wired into the automatic postings, so their code
        // and type must stay put even though the name can be reworded.
        if ($account->is_system && ($data['code'] !== $account->code || $data['type'] !== $account->type)) {
            throw ValidationException::withMessages([
                'code' => 'This is a system account. Its code and type cannot be changed.',
            ]);
        }

        $account->update($data);

        $this->toast("Account {$account->code} was updated.");

        return back();
    }

    public function destroyAccount(Account $account): RedirectResponse
    {
        if ($account->is_system) {
            throw ValidationException::withMessages([
                'record' => 'System accounts cannot be deleted — the automatic postings depend on them.',
            ]);
        }

        if ($account->lines()->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This account already has postings and cannot be deleted.',
            ]);
        }

        $code = $account->code;
        $account->delete();

        $this->toast("Account {$code} was removed.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAccount(Request $request, ?Account $account = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('accounts', 'code')->ignore($account?->id)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['asset', 'liability', 'equity', 'income', 'expense'])],
            'normal_balance' => ['required', Rule::in(['debit', 'credit'])],
        ]);
    }

    public function journals(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = DB::table('journal_entries')
            ->join('journal_lines', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->leftJoin('users', 'users.id', '=', 'journal_entries.user_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('journal_entries.reference', 'like', "%{$search}%")
                    ->orWhere('journal_entries.narration', 'like', "%{$search}%");
            }))
            ->groupBy(
                'journal_entries.id', 'journal_entries.reference', 'journal_entries.narration',
                'journal_entries.entry_date', 'journal_entries.is_manual', 'users.name',
            )
            ->orderByDesc('journal_entries.entry_date')
            ->orderByDesc('journal_entries.id')
            ->select(
                'journal_entries.id',
                'journal_entries.reference',
                'journal_entries.narration',
                'journal_entries.entry_date',
                'journal_entries.is_manual',
                'users.name as user',
                DB::raw('SUM(journal_lines.debit) as debit'),
                DB::raw('SUM(journal_lines.credit) as credit'),
                // Aliased line_count, not lines: LINES is a reserved word in
                // MySQL and an unquoted alias is a syntax error there.
                DB::raw('COUNT(journal_lines.id) as line_count'),
            )
            ->paginate(20)
            ->withQueryString()
            ->through(function ($r) {
                $balanced = abs((float) $r->debit - (float) $r->credit) < 0.01;

                return [
                    'id' => $r->id,
                    'reference' => $r->reference,
                    'entry_date' => Carbon::parse($r->entry_date)->format('j M Y'),
                    'narration' => $r->narration,
                    'source' => $r->is_manual ? 'manual' : 'automatic',
                    'lines' => (string) $r->line_count,
                    'debit' => $this->money((float) $r->debit),
                    'credit' => $this->money((float) $r->credit),
                    '_tone' => $balanced ? null : 'negative',
                ];
            });

        return $this->table(
            'Journal entries',
            'Every posting to the general ledger, most generated automatically by stock and cash events.',
            [
                $this->column('reference', 'Reference'),
                $this->column('entry_date', 'Date'),
                $this->column('narration', 'Narration'),
                $this->column('source', 'Source', 'badge'),
                $this->column('lines', 'Lines', 'number', 'right'),
                $this->column('debit', 'Debit', 'money', 'right'),
                $this->column('credit', 'Credit', 'money', 'right'),
            ],
            $rows,
            [
                $this->tile('Entries', (string) DB::table('journal_entries')->count()),
                $this->tile('Total debits', $this->money((float) DB::table('journal_lines')->sum('debit'))),
                $this->tile('Total credits', $this->money((float) DB::table('journal_lines')->sum('credit'))),
            ],
            ['search' => $search],
            'Search reference or narration',
        );
    }

    /**
     * The trial balance is a statement rather than a browsable list, so it gets
     * its own page instead of the shared table component.
     */
    public function trialBalance(): Response
    {
        $accounts = DB::table('accounts')
            ->leftJoin('journal_lines', 'journal_lines.account_id', '=', 'accounts.id')
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type', 'accounts.normal_balance')
            ->havingRaw('SUM(journal_lines.debit) > 0 OR SUM(journal_lines.credit) > 0')
            ->orderBy('accounts.code')
            ->select(
                'accounts.code',
                'accounts.name',
                'accounts.type',
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit'),
            )
            ->get();

        $totalDebit = (float) $accounts->sum('debit');
        $totalCredit = (float) $accounts->sum('credit');

        // Income statement figures come straight from the ledger so they can
        // never drift from the trial balance shown above them.
        $income = (float) $accounts->where('type', 'income')->sum(fn ($a) => (float) $a->credit - (float) $a->debit);
        $expense = (float) $accounts->where('type', 'expense')->sum(fn ($a) => (float) $a->debit - (float) $a->credit);

        return Inertia::render('modules/trial-balance', [
            'currency' => Setting::string('localisation.currency_symbol'),
            'rows' => $accounts->map(fn ($a) => [
                'code' => $a->code,
                'name' => $a->name,
                'type' => $a->type,
                'debit' => (float) $a->debit > 0 ? $this->money((float) $a->debit) : '',
                'credit' => (float) $a->credit > 0 ? $this->money((float) $a->credit) : '',
            ])->values()->all(),
            'totals' => [
                'debit' => $this->money($totalDebit),
                'credit' => $this->money($totalCredit),
                'balanced' => abs($totalDebit - $totalCredit) < 0.01,
            ],
            'result' => [
                'income' => $this->money($income),
                'expense' => $this->money($expense),
                'net' => $this->money($income - $expense),
                'profitable' => $income - $expense >= 0,
            ],
        ]);
    }
}
