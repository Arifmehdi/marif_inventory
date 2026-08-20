<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Concerns\RendersTables;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\LedgerService;
use App\Support\Sequence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Response;

class FinanceController extends Controller
{
    use RendersTables;

    public function payments(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $direction = $request->string('direction')->trim()->value();

        $rows = DB::table('payments')
            ->leftJoin('users', 'users.id', '=', 'payments.user_id')
            ->when($search, fn ($q) => $q->where('payments.reference', 'like', "%{$search}%"))
            ->when($direction, fn ($q) => $q->where('payments.direction', $direction))
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payments.id')
            ->select(
                'payments.id',
                'payments.reference',
                'payments.direction',
                'payments.method',
                'payments.amount',
                'payments.paid_at',
                'payments.payable_type',
                'users.name as user',
            )
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'reference' => $r->reference,
                'paid_at' => Carbon::parse($r->paid_at)->format('j M Y'),
                'direction' => $r->direction === 'in' ? 'received' : 'paid out',
                'method' => $r->method,
                'against' => $r->payable_type ? class_basename($r->payable_type) : '—',
                'user' => $r->user ?? '—',
                'amount' => $this->money((float) $r->amount),
                '_tone' => $r->direction === 'in' ? 'positive' : 'negative',
            ]);

        $in = (float) DB::table('payments')->where('direction', 'in')->sum('amount');
        $out = (float) DB::table('payments')->where('direction', 'out')->sum('amount');

        return $this->table(
            'Payments',
            'Money received from customers and paid out to suppliers.',
            [
                $this->column('reference', 'Reference'),
                $this->column('paid_at', 'Date'),
                $this->column('direction', 'Direction', 'badge'),
                $this->column('method', 'Method', 'badge'),
                $this->column('against', 'Against'),
                $this->column('user', 'Recorded by'),
                $this->column('amount', 'Amount', 'money', 'right'),
            ],
            $rows,
            [
                $this->tile('Received', $this->money($in)),
                $this->tile('Paid out', $this->money($out)),
                $this->tile('Net', $this->money($in - $out)),
            ],
            ['search' => $search, 'direction' => $direction],
            'Search reference',
        );
    }

    public function expenses(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = DB::table('expenses')
            ->leftJoin('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->leftJoin('users', 'users.id', '=', 'expenses.user_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('expenses.reference', 'like', "%{$search}%")
                    ->orWhere('expense_categories.name', 'like', "%{$search}%");
            }))
            ->orderByDesc('expenses.spent_at')
            ->orderByDesc('expenses.id')
            ->select(
                'expenses.id',
                'expenses.reference',
                'expenses.amount',
                'expenses.spent_at',
                'expenses.note',
                'expenses.expense_category_id',
                'expense_categories.name as category',
                'users.name as user',
            )
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'reference' => $r->reference,
                'spent_at' => Carbon::parse($r->spent_at)->format('j M Y'),
                'category' => $r->category ?? 'Uncategorised',
                'note' => $r->note ?? '—',
                'user' => $r->user ?? '—',
                'amount' => $this->money((float) $r->amount),
                '_form' => [
                    'expense_category_id' => $r->expense_category_id,
                    'amount' => (float) $r->amount,
                    'spent_at' => $r->spent_at,
                    'note' => $r->note,
                ],
            ]);

        return $this->table(
            title: 'Expenses',
            description: 'Business costs recorded outside of stock purchases. Each one posts a journal entry against cash.',
            columns: [
                $this->column('reference', 'Reference'),
                $this->column('spent_at', 'Date'),
                $this->column('category', 'Category', 'badge'),
                $this->column('note', 'Note'),
                $this->column('user', 'Recorded by'),
                $this->column('amount', 'Amount', 'money', 'right'),
            ],
            rows: $rows,
            summary: [
                $this->tile('Entries', (string) DB::table('expenses')->count()),
                $this->tile('Total', $this->money((float) DB::table('expenses')->sum('amount'))),
            ],
            filters: ['search' => $search],
            searchPlaceholder: 'Search reference or category',
            fields: [
                $this->field('expense_category_id', 'Category', 'select', required: true,
                    options: $this->options(ExpenseCategory::orderBy('name')->get()), width: 'half'),
                $this->field('amount', 'Amount', 'money', required: true, width: 'half'),
                $this->field('spent_at', 'Date', 'date', required: true, width: 'half'),
                $this->field('note', 'Note', 'text', width: 'full'),
            ],
            routes: [
                'store' => route('expenses.store', absolute: false),
                'update' => route('expenses.update', ['expense' => '__ID__'], absolute: false),
                'destroy' => route('expenses.destroy', ['expense' => '__ID__'], absolute: false),
            ],
            managePermission: 'expenses.manage',
            recordLabel: 'expense',
        );
    }

    public function storeExpense(Request $request, LedgerService $ledger): RedirectResponse
    {
        $data = $this->validateExpense($request);

        $expense = Sequence::claiming(fn () => DB::transaction(function () use ($data, $ledger) {
            $expense = Expense::create($data + [
                'reference' => Sequence::next('expenses', 'EXP'),
                'user_id' => Auth::id(),
            ]);

            $ledger->post(
                narration: ($expense->category->name ?? 'Expense').' expense',
                lines: [
                    ['code' => $this->accountFor($expense), 'debit' => (float) $expense->amount],
                    ['code' => '1010', 'credit' => (float) $expense->amount],
                ],
                date: $expense->spent_at,
                source: $expense,
            );

            return $expense;
        }));

        $this->toast("Expense {$expense->reference} was recorded.");

        return back();
    }

    public function updateExpense(Request $request, Expense $expense, LedgerService $ledger): RedirectResponse
    {
        $data = $this->validateExpense($request);

        DB::transaction(function () use ($expense, $data, $ledger) {
            $expense->update($data);

            // Repost rather than patch, so the ledger always reflects the
            // current figures rather than an amended original.
            $ledger->reverseFor($expense);
            $ledger->post(
                narration: ($expense->fresh()->category->name ?? 'Expense').' expense',
                lines: [
                    ['code' => $this->accountFor($expense), 'debit' => (float) $expense->amount],
                    ['code' => '1010', 'credit' => (float) $expense->amount],
                ],
                date: $expense->spent_at,
                source: $expense,
            );
        });

        $this->toast("Expense {$expense->reference} was updated.");

        return back();
    }

    public function destroyExpense(Expense $expense, LedgerService $ledger): RedirectResponse
    {
        $reference = $expense->reference;

        DB::transaction(function () use ($expense, $ledger) {
            $ledger->reverseFor($expense);
            $expense->delete();
        });

        $this->toast("Expense {$reference} was deleted.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateExpense(Request $request): array
    {
        return $request->validate([
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'spent_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * Map an expense category onto its ledger account, falling back to the
     * catch-all "Other Expenses" account.
     */
    private function accountFor(Expense $expense): string
    {
        return match ($expense->category?->name) {
            'Salaries' => '5200',
            'Rent' => '5300',
            'Utilities' => '5400',
            'Transport' => '5500',
            default => '5700',
        };
    }
}
