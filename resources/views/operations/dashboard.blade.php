@extends('operations.layout')
@section('content')
<div class="heading"><div><p class="eyebrow">MERCHANT / {{ $merchant }}</p><h1>Operations overview</h1><p class="muted">Payment state, processing evidence and reconciliation snapshots.</p></div><form method="post" action="{{ route('operations.logout') }}">@csrf<button class="secondary">Sign out</button></form></div>
<div class="metrics">
    @foreach (['processing'=>'Processing','succeeded'=>'Succeeded','failed'=>'Failed','requires_review'=>'Needs review','pending'=>'Pending'] as $state => $label)
        <div class="panel metric"><span class="muted">{{ $label }}</span><strong>{{ $counts[$state] ?? 0 }}</strong><span class="state {{ $state }}">{{ str_replace('_', ' ', $state) }}</span></div>
    @endforeach
</div>
<livewire:recent-payments />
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
