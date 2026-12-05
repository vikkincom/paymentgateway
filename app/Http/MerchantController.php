<?php

namespace App\Http;

use App\Models\Invoice;
use App\Models\User;
use App\Rules\TronAddress;
use App\Services\IssueInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MerchantController
{
    public function dashboard(Request $request)
    {
        $store = $request->user()->store;
        $today = now('UTC')->startOfDay();
        $start = $today->copy()->subDays(29);
        $volume = $store ? (string) $store->invoices()->sum('amount') : '0';
        $counts = $store ? $store->invoices()
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('DATE(created_at) AS issued_day, COUNT(*) AS issued_count')
            ->groupBy('issued_day')->pluck('issued_count', 'issued_day') : collect();
        $activity = [];
        for ($day = $start->copy(); $day->lte($today); $day->addDay()) {
            $date = $day->toDateString();
            $activity[] = ['date' => $date, 'count' => (int) $counts->get($date, 0)];
        }
        $recent = $store ? $store->invoices()->latest('id')->limit(5)->get() : collect();
        return view('app', ['screen' => 'dashboard', 'data' => [
            'store' => $store?->only('name', 'receiving_address'),
            'settlement' => \App\Services\Ledger::totals($store?->id ?? 0), 'asset_activity'=>\App\Services\AssetInvoices::activity($store?->id??0), 'volume' => $volume, 'activity' => $activity,
            'total' => $store ? $store->invoices()->count() : 0,
            'invoices' => $recent->map(fn (Invoice $i) => $i->merchantDetails())->values(),
        ]]);
    }

    public function index(Request $request)
    {
        $input = $request->query('q', '');
        $query = is_string($input) ? mb_substr(trim($input), 0, 120) : '';
        return view('app', ['screen' => 'invoices', 'data' => [
            'store' => $request->user()->store?->only('name'), 'query' => $query,
        ] + $this->invoicePage($request, $query)]);
    }

    public function settings(Request $request)
    {
        return view('app', [
            'screen' => 'store',
            'data' => ['store' => $request->user()->store?->only('id', 'name', 'receiving_address')],
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'native_only' => ['sometimes','boolean'],
            'receiving_address' => ['exclude_if:native_only,true','bail','required','string',new TronAddress],
        ]);
        unset($data['native_only']);
        $store = DB::transaction(function () use ($request, $data) {
            $merchant = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            return $merchant->store()->updateOrCreate([], $data);
        }, 3);
        return response()->json(['store' => $store->only('id', 'name', 'receiving_address'), 'next' => $request->boolean('native_only') ? '/asset-invoices' : '/dashboard']);
    }

    public function storeDetails(Request $request, int $id)
    {
        $store = $request->user()->store()->whereKey($id)->firstOrFail();
        return response()->json($store->only('id', 'name', 'receiving_address'));
    }

    public function invoicePage(Request $request, string $query = ''): array
    {
        $store = $request->user()->store;
        if (!$store) {
            return ['invoices' => [], 'page' => 1, 'last_page' => 1, 'total' => 0];
        }
        $records = $store->invoices();
        if ($query !== '') {
            $records->where(function ($q) use ($query) {
                $q->whereRaw('LOCATE(?, description) > 0', [$query])
                    ->orWhereRaw('LOCATE(?, reference) > 0', [$query]);
            });
        }
        $page = $records->latest('id')->paginate(12);
        return [
            'invoices' => $page->getCollection()->map(fn (Invoice $i) => $i->merchantDetails())->values(),
            'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
        ];
    }

    public static function invoiceRules(): array
    {
        return [
            'description' => ['required', 'string', 'max:500'],
            'price_currency' => ['sometimes','required','string','regex:/^[A-Z]{3,8}$/D'],
            'request_key' => ['required', 'uuid'],
            'amount' => ['bail', 'required', 'string', 'regex:/\A(?!0+(?:\.0+)?\z)(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,6})?\z/'],
        ];
    }

    public function create(Request $request, IssueInvoice $issue)
    {
        $data = $request->validate(self::invoiceRules(), ['amount.regex' => 'Enter a positive amount with up to 14 whole digits and 6 decimal places.']);
        $invoice = $issue->create($request->user(), $data['description'], $data['amount'], $data['request_key'], null, $data['price_currency'] ?? 'USDT');
        return response()->json(['invoice' => $invoice->merchantDetails(), 'next' => '/invoices/'.$invoice->id], 201);
    }

    public function details(Request $request, int $id)
    {
        $store = $request->user()->store;
        abort_unless($store, 404);
        $invoice = $store->invoices()->whereKey($id)->firstOrFail()->merchantDetails();
        if ($request->is('api/*')) {
            return response()->json($invoice);
        }
        return view('app', ['screen' => 'detail', 'data' => ['invoice' => $invoice]]);
    }

    public function checkout(Request $request, string $token)
    {
        $invoice = Invoice::where('public_token', $token)->firstOrFail();
        $data = ['invoice' => $invoice->customerDetails()];
        return $request->expectsJson() ? response()->json($data) : view('app', ['screen' => 'public', 'data' => $data]);
    }
}
