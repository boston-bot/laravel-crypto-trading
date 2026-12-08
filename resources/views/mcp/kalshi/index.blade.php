@extends('layouts.console')
@section('title', 'Kalshi monitoring')
@section('heading', 'Kalshi monitoring')
@section('nav', 'kalshi')
@section('eyebrow', 'BROKER OBSERVATIONS / READ ONLY')
@section('content')
<x-panel title="Kalshi account monitoring">
    <p>Automated Kalshi trading is disabled. These are broker observations, separate from synthetic prediction experiments.</p>
    <p>Coverage: primary subaccount, event exchange 0, unsettled positions and recent orders, fills and settlements. Archive coverage, when collected, is shown separately below. Other exchanges are unavailable. A completed read is an observation window, not an atomic broker snapshot.</p>
</x-panel>
@forelse($reports as $report)
<x-panel :title="'Connection '.$report['connection_id'].' · '.$report['environment']">
    <p>{{ $report['state'] }} · Latest read: {{ $report['latest_status'] }} · {{ $report['fresh'] ? 'Fresh observation' : 'Stale or unavailable — retained history only' }}.</p>
    @if($report['error_code'])<p>Read failure: {{ $report['error_code'] }}. The previous observation is retained.</p>@endif
    <p>Binding uses the authenticated native API key. Broker user identity {{ $report['broker_user_identity_observed'] ? 'observed in order history' : 'not yet observed' }}. Key rotation requires a separately reviewed binding; histories are not merged automatically.</p>
    @if($snapshot = $report['snapshot'])
        <p>Observed cash USD {{ $snapshot['data']['balance']['available_balance'] }} · Portfolio value USD {{ $snapshot['data']['balance']['portfolio_value'] ?? 'Unavailable' }}.</p>
        <p>Observation window {{ $snapshot['started_at'] }} — {{ $snapshot['completed_at'] }} UTC. Balance source {{ $snapshot['data']['balance']['source_at'] ?? 'Unknown' }}.</p>
        @if($history = $snapshot['history'] ?? null)
            <p>Archive pages collected: {{ count($history['settled_positions']) }} settled positions · {{ count($history['orders']) }} combined orders · {{ count($history['fills']) }} deduplicated fills.</p>
            <p>Archive handoff uncertainty remains. Historical settlement details and other subaccounts/exchanges are unavailable; this is not a full cash-flow or performance reconciliation.</p>
        @else<p>Archived history has not been collected in this observation.</p>@endif
        <p>No app attribution or realized trading performance is inferred from this history.</p>
        <h3>Unsettled positions</h3>
        @forelse($snapshot['data']['positions'] as $row)
            <p>{{ $row['ticker'] }} · net contracts {{ $row['position_fp'] }} · exposure USD {{ $row['market_exposure_dollars'] }} · source {{ $row['source_at'] ?? 'Unknown' }}.</p>
        @empty<p>No unsettled positions in this completed observation.</p>@endforelse
        <h3>Recent orders</h3>
        @forelse($snapshot['data']['orders'] as $row)
            <p>{{ $row['ticker'] }} · {{ $row['outcome_side'] }} / {{ $row['book_side'] }} · {{ $row['status'] }} · filled {{ $row['fill_count_fp'] }} · remaining {{ $row['remaining_count_fp'] }} · unattributed broker order.</p>
        @empty<p>No orders in the recent data set.</p>@endforelse
        <p>{{ count($snapshot['data']['fills']) }} recent fills · {{ count($snapshot['data']['settlements']) }} recent settlements. {{ ($snapshot['history'] ?? null) ? 'Detailed archived settlements remain unavailable.' : 'History outside the live data set is unknown.' }}</p>
        @foreach($report['position_changes'] as $change)
            <p>Observed change: {{ $change['ticker'] }} {{ $change['before'] }} → {{ $change['after'] }} contracts. This is not evidence of an app fill.</p>
        @endforeach
    @else<p>No complete portfolio observation yet.</p>@endif
    @if($policy = $report['prepared_policy'])
        <h3>Prepared risk policy v{{ $policy['version'] }}</h3>
        <p>This is a proposal; it does not authorize orders. USD capital {{ $policy['payload']['limits']['capital'] }} · event loss cap {{ $policy['payload']['limits']['event_loss_cap'] }} · daily loss cap {{ $policy['payload']['limits']['daily_loss_cap'] }} · total loss cap {{ $policy['payload']['limits']['total_loss_cap'] }}.</p>
        <p>Caps include fees. Conditional bonuses are excluded. New deposits cannot automatically increase limits. Daily loss uses America/Chicago; unknown loss or fees must block entries.</p>
    @endif
    @foreach($report['decision_history'] as $decision)
        <details><summary>Decision {{ $decision['id'] }} · {{ $decision['payload']['kind'] }} · recorded {{ $decision['recorded_at'] }} UTC</summary>
            <p>Recommendation: {{ $decision['payload']['recommendation'] ?? 'Not recorded' }}</p>
            <p>Owner choice: {{ $decision['payload']['owner_choice'] }}</p>
            <p>Reason: {{ $decision['payload']['reason'] }}</p>
            <p>Provenance: {{ $decision['payload']['provenance'] }} · Source time {{ $decision['payload']['source_at'] ?? 'Unknown' }} · Occurred {{ $decision['occurred_at'] ?? 'Unknown' }}.</p>
            <p>Execution outcome: {{ $decision['payload']['execution_outcome'] }}. This record has no execution effect.</p>
        </details>
    @endforeach
</x-panel>
@empty
<x-panel title="No Kalshi connection"><p>Bind an existing operator's native key with the local Kalshi monitoring command before collecting portfolio observations.</p></x-panel>
@endforelse
@endsection
