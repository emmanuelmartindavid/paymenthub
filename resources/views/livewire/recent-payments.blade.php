<section class="panel section">
    <div class="section-title">
        <h2>Recent payments</h2>
        <div class="flex flex-wrap items-center gap-3">
            <label for="status-filter" class="muted">Filter by status</label>
            <select id="status-filter" wire:model.live="status" class="rounded-md border border-slate-600 bg-slate-900 px-3 py-2 text-sm text-slate-100">
                <option value="">All statuses</option>
                @foreach (\App\Domain\Payments\PaymentStatus::cases() as $state)
                    <option value="{{ $state->value }}">{{ ucfirst(str_replace('_', ' ', $state->value)) }}</option>
                @endforeach
            </select>
            <button type="button" class="secondary" wire:click="$refresh">Refresh</button>
        </div>
    </div>
    <p class="muted" role="status" wire:loading>Updating payments…</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Reference</th><th scope="col">Amount (minor)</th><th scope="col">Provider</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr wire:key="payment-{{ $payment->id }}"><td>{{ $payment->reference }}</td><td>{{ number_format($payment->amount_minor) }} {{ $payment->currency }}</td><td>{{ $payment->provider ?? '—' }}</td><td><span class="state {{ $payment->status }}">{{ str_replace('_', ' ', $payment->status) }}</span></td></tr>
                @empty
                    <tr><td colspan="4" class="muted">No matching synthetic payments.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
