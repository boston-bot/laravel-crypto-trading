@extends('layouts.console')
@section('title', 'Prediction Markets')
@section('heading', 'Prediction Markets')
@section('nav', 'prediction-markets')
@section('eyebrow', 'RESEARCH / PAPER ONLY')
@section('content')
<x-panel title="Read-only research">
    <p><strong>RESEARCH / PAPER ONLY</strong></p>
    <p>Public Kalshi CPI research and explicitly labeled synthetic fixtures. Baselines are uncalibrated. Contracts are unmapped to Robinhood; displayed external-venue prices are not Robinhood-executable opportunities. Real-market simulation is unavailable; a separate synthetic accounting exercise requires explicit paper enablement.</p>
    <p>Last read: {{ $run ? $run->status.' · '.\Carbon\CarbonImmutable::parse($run->finished_at)->setTimezone('America/Chicago')->format('Y-m-d H:i:s T') : 'Unavailable' }}. Real-market paper entries remain blocked.</p>
</x-panel>
<x-panel title="Synthetic accounting experiments">
    @forelse($paperAccounts as $paperAccount)
        <p><a href="{{ route('mcp.prediction-paper', ['account' => $paperAccount->id]) }}">Synthetic paper account #{{ $paperAccount->id }}</a></p>
    @empty
        <p>No synthetic paper accounts. The fixture paper feature defaults off.</p>
    @endforelse
</x-panel>
<x-panel title="Market explorer">
    <form method="get">
        <label>Category <select name="category"><option value="">All supported categories</option>
        @foreach(config('prediction_markets.categories') as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>@endforeach
        </select></label><button type="submit" class="btn btn-sm">Filter</button>
    </form>
    @forelse($rows as $row)
        @php($data = $row['snapshot']?->payload)
        <article>
            <h2>{{ $data['title'] ?? 'Unavailable' }}</h2>
            <p><strong>{{ $row['market']->provider === 'synthetic_fixture_v1' ? 'SYNTHETIC FIXTURE' : 'EXTERNAL VENUE — UNVERIFIED CONTRACT SEMANTICS' }}</strong></p>
            <p>{{ $row['market']->provider }} · {{ $row['market']->external_id }} · {{ $row['market']->category }}</p>
            @if($data)
                <p>Status: {{ $data['normalized_status'] }}. Source: {{ $row['snapshot']->sourceAt->setTimezone('America/Chicago')->format('Y-m-d H:i:s T') }}.
                Retrieved: {{ \Carbon\CarbonImmutable::parse($row['record']->retrieved_at)->setTimezone('America/Chicago')->format('Y-m-d H:i:s T') }}.</p>
                <p>USD YES bid / ask: {{ $data['quote']['yes_bid'] ?? 'Unavailable' }} / {{ $data['quote']['yes_ask'] ?? 'Unavailable' }}.
                NO bid / ask: {{ $data['quote']['no_bid'] ?? 'Unavailable' }} / {{ $data['quote']['no_ask'] ?? 'Unavailable' }}.</p>
                <details><summary>Rules and provenance</summary>
                    <p>{{ $data['rules']['text'] }}</p>
                    <p>Rule version {{ $data['rules']['version'] }} · source hash {{ $row['record']->source_hash }} · rules hash {{ $row['record']->rules_hash }}</p>
                    <pre>{{ json_encode($data['rules'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            @endif
            <p>Blocked: {{ implode(', ', $row['reasons']) }}.</p>
            @if($row['forecast'] ?? null)
                @php($forecast = $row['forecast'])
                <h3>Descriptive CPI baseline — {{ $forecast['status'] }}</h3>
                <p>YES probability: {{ $forecast['p_yes'] ?? 'Unavailable' }}. Conservative range: {{ $forecast['interval_low'] ?? 'Unavailable' }} to {{ $forecast['interval_high'] ?? 'Unavailable' }}.
                {{ $forecast['model_version'] }} · observations: {{ $forecast['sample_size'] ?? 'Unavailable' }} · calibration: none.</p>
                <p>Forecast reasons: {{ implode(', ', $forecast['reasons']) }}. These are descriptive research estimates, not calibrated odds or entry signals.</p>
                @if($row['evidence'])
                    <details><summary>Evidence provenance</summary><p>{{ $row['evidence']->source_uri }}</p>
                    <p>Available at retrieval: {{ $row['evidence']->available_at }} UTC. Original publication time: unknown. Vintage: current at retrieval, not first release.</p>
                    <p>Evidence hash {{ $row['evidence']->source_hash }}. Forecast fingerprint {{ $row['forecast_record']->fingerprint }}.</p></details>
                @endif
                @foreach($row['evaluations'] as $evaluation)
                    @php($result = json_decode($evaluation->payload, true))
                    <p>{{ strtoupper($evaluation->side) }} midpoint benchmark (unverified timestamp): {{ $result['market_midpoint_benchmark'] ?? 'Unavailable' }}.
                    Expected value: {{ $result['expected_value'] ?? 'Unavailable' }} — {{ $result['ev_unavailable_reason'] }}.</p>
                @endforeach
            @else
                <p>Forecast / expected value: Unavailable.</p>
            @endif
        </article>
    @empty
        <p>No research snapshots. Explicit fixture or public CPI ingestion is available to an authorized operator.</p>
    @endforelse
    {{ $markets->links() }}
</x-panel>
@endsection
