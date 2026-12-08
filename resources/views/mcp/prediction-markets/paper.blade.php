@extends('layouts.console')
@section('title', 'Synthetic prediction paper')
@section('heading', 'Synthetic prediction paper')
@section('nav', 'prediction-markets')
@section('eyebrow', 'SYNTHETIC FIXTURE / PAPER ONLY')
@section('content')
<x-panel title="Synthetic accounting experiment">
    <p><strong>SYNTHETIC FIXTURE / PAPER ONLY</strong> · Account {{ $data['account_id'] }} · {{ $data['state'] }}</p>
    <p>This is a synthetic accounting exercise, not actual market performance. Public Kalshi/BLS research cannot create these orders. No broker account, buying power or real money is involved.</p>
    <p>Pause reason: {{ $data['pause_reason'] ?? 'None' }}. Reconciliation: {{ $data['reconciliation_errors'] ? implode(', ', $data['reconciliation_errors']) : 'Balanced' }}.</p>
    <p>USD opening cash: {{ $data['policy']['starting_cash'] }} · Available cash: {{ $data['balances']['cash'] }} · Reserved cash: {{ $data['balances']['reserved'] }}.</p>
    <p>Fees paid: {{ $data['balances']['fees'] }} · Net realized P&amp;L: {{ $data['realized_net'] }} · Net unrealized P&amp;L: {{ $data['valuation']['unrealized_net'] ?? 'Unavailable' }}.</p>
    <p>Conservative simulated NAV: {{ $data['valuation']['nav'] ?? 'Unavailable' }} · Drawdown (%): {{ $data['valuation']['drawdown_pct'] ?? 'Unavailable' }} · {{ $data['valuation']['reason'] ?? 'Complete marks' }}.</p>
    <p>Policy {{ $data['policy']['version'] }} · {{ $data['policy']['fee_version'] }} · Last synthetic effective time {{ $data['last_effective_at'] }} UTC.</p>
    <p>Account history remains available with the paper flag off. Pause, expiry and settlement recovery use authenticated operator CLI actions. A paused experiment never resumes automatically.</p>
</x-panel>
<x-panel title="Orders and positions">
    @forelse($data['orders'] as $order)
        <p>#{{ $order['id'] }} · {{ $order['scenario'] }} · {{ strtoupper($order['side']) }} {{ $order['intent'] }} · {{ $order['filled'] }} / {{ $order['quantity'] }} contracts · limit USD {{ $order['price_limit'] }} · {{ $order['status'] }}</p>
    @empty
        <p>No synthetic orders.</p>
    @endforelse
    @foreach($data['positions'] as $position)
        <p>{{ $position['scenario'] }} {{ strtoupper($position['side']) }} · quantity {{ $position['quantity'] }} · gross basis USD {{ $position['gross_basis'] }} · allocated entry fees {{ $position['fee_basis'] }}</p>
    @endforeach
</x-panel>
<x-panel title="Immutable accounting history">
    @foreach($data['journals'] as $journal)
        <details><summary>#{{ $journal['id'] }} · {{ $journal['kind'] }} · effective {{ $journal['effective_at'] }} UTC · recorded {{ $journal['recorded_at'] }} UTC</summary>
            <p>{{ $journal['event_key'] }}</p>
            @foreach($journal['entries'] as $entry)<p>{{ $entry['ledger_account'] }}: USD {{ $entry['amount'] }}</p>@endforeach
            <pre>{{ $journal['payload'] }}</pre>
        </details>
    @endforeach
</x-panel>
@endsection
