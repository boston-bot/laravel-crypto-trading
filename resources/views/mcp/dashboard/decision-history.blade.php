<x-panel title="Decision history" subtitle="Owner choices and blocked submissions. Original rule evaluations remain in the strategy history." icon="database">
    <p class="note">A selling suspension applies only to the current position episode. Signals continue to be recorded. Resuming permits the next eligible automatic exit. Orders already sent may still fill. Offline intervals with no observations are unknown; retrospective notes do not create signals or fills.</p>
    @foreach($live['positions'] as $position)
        @if($position['entry'])
        <div class="panel-body">
            <strong>{{ $position['symbol'] }}</strong> · entry intent {{ $position['entry'] }} · {{ $position['hold'] ? 'Automatic selling suspended by owner' : 'Automatic selling follows strategy rules' }}
            <form method="post" action="{{ route('mcp.live.decision') }}" class="form-grid">@csrf
                <input type="hidden" name="account_scope" value="{{ $scopeKey }}">
                <input type="hidden" name="request_id" value="{{ Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="symbol" value="{{ $position['symbol'] }}">
                <input type="hidden" name="entry_intent_id" value="{{ $position['entry'] }}">
                <input type="hidden" name="kind" value="{{ $position['hold'] ? 'selling_resumed' : 'selling_suspended' }}">
                <label class="field span-full">Reason<textarea name="reason" required maxlength="6000" rows="2"></textarea></label>
                <label><input type="checkbox" name="confirm_control" value="1" required> Confirm {{ $position['hold'] ? 'resuming' : 'suspending' }} automatic selling for this position</label>
                <button class="btn btn-secondary" type="submit">{{ $position['hold'] ? 'Resume selling' : 'Suspend selling' }}</button>
            </form>
        </div>
        @endif
    @endforeach
    <details><summary>Record a decision or outage review</summary>
        <form method="post" action="{{ route('mcp.live.decision') }}" class="form-grid">@csrf
            <input type="hidden" name="account_scope" value="{{ $scopeKey }}">
            <input type="hidden" name="request_id" value="{{ Illuminate\Support\Str::uuid() }}">
            <label class="field">Symbol<input name="symbol" required maxlength="16" pattern="[A-Z][A-Z0-9.\-]{0,15}"></label>
            <label class="field">Record type<select name="kind"><option value="owner_note">Owner decision (no execution change)</option><option value="retrospective">Retrospective / outage review</option></select></label>
            <label class="field span-full">Decision and evidence<textarea name="reason" required maxlength="6000" rows="4"></textarea></label>
            <button class="btn btn-primary" type="submit">Record decision</button>
        </form>
    </details>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>Recorded / occurred</th><th>Symbol / kind</th><th>Decision and evidence</th></tr></thead><tbody>
        @forelse($live['decisions'] as $decision)
            <tr><td><x-time :at="$decision->recorded_at" /><small class="muted block">Occurred: <x-time :at="$decision->occurred_at" fallback="Unknown / see evidence" /></small></td>
                <td>{{ $decision->symbol }}<small class="block">{{ $decision->kind }} · #{{ $decision->id }}</small>@if($decision->signal_id)<small>Signal #{{ $decision->signal_id }}</small>@endif</td>
                <td style="white-space:pre-wrap">{{ $decision->payload['reason'] }}<details><summary>Stored evidence</summary><pre>{{ json_encode($decision->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details></td></tr>
        @empty<tr><td colspan="3">No decision records.</td></tr>@endforelse
        </tbody></table></div>
    {{ $live['decisions']->withQueryString()->links() }}
</x-panel>
