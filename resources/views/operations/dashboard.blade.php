@extends('operations.layout')
@section('content')
<div class="heading"><div><p class="eyebrow">MERCHANT / {{ $merchant }}</p><h1>Operations overview</h1><p class="muted">Payment state, processing evidence and reconciliation snapshots.</p></div><form method="post" action="{{ route('operations.logout') }}">@csrf<button class="secondary">Sign out</button></form></div>
<div class="metrics">
    @foreach (['processing'=>'Processing','succeeded'=>'Succeeded','failed'=>'Failed','requires_review'=>'Needs review','pending'=>'Pending'] as $state => $label)
        <div class="panel metric"><span class="muted">{{ $label }}</span><strong>{{ $counts[$state] ?? 0 }}</strong><span class="state {{ $state }}">{{ str_replace('_', ' ', $state) }}</span></div>
    @endforeach
</div>
<section class="panel section"><div class="section-title"><h2>Recent payments</h2><span class="muted">Latest 25</span></div>
<div class="table-wrap"><table><thead><tr><th>Reference</th><th>Amount (minor)</th><th>Provider</th><th>Status</th></tr></thead><tbody>
@forelse ($payments as $payment)
<tr><td>{{ $payment->reference }}</td><td>{{ number_format($payment->amount_minor) }} {{ $payment->currency }}</td><td>{{ $payment->provider ?? '—' }}</td><td><span class="state {{ $payment->status }}">{{ str_replace('_', ' ', $payment->status) }}</span></td></tr>
@empty
<tr><td colspan="4" class="muted">No synthetic payments yet.</td></tr>
@endforelse
</tbody></table></div></section>
<section class="panel section"><div class="section-title"><h2>Reconciliation snapshots</h2><span class="muted">Latest 10</span></div>
@forelse ($runs as $run)
<div class="run"><div><strong>{{ $run->batch }}</strong><p class="muted">{{ $run->provider }} · {{ $run->created_at }}</p></div><div class="findings">
@forelse ($findings->get($run->id, []) as $finding)
<span class="state">{{ str_replace('_', ' ', $finding->classification) }}: {{ $finding->total }}</span>
@empty
<span class="muted">No findings</span>
@endforelse
</div></div>
@empty
<p class="muted">No reconciliation snapshots yet.</p>
@endforelse
</section>
@endsection
