# Decision tracing and position selling controls

November 5, 2026. The owner requests historical records of every investment decision, including holding, declining advice, blocked submissions and outage-affected actions.

The Control Center now includes **Decision history**. Its append-only encrypted records distinguish owner notes, retrospective reviews, selling suspensions/resumptions, and automatic submission blockers. Existing immutable strategy signals continue to preserve every evaluated signal, wait and unavailable reason; execution intents, dispatch events and broker-confirmed fills preserve execution outcomes. No ledger marks an unexecuted trade as filled.

Record each owner/advisory discussion through `DecisionHistory::record`, retaining the recommendation, actual owner choice, rationale, data as-of times, original signal IDs, and later execution/non-execution. Free-text notes are evidence only and cannot alter trading. Source/occurred times can remain null when unknown; `recorded_at` is always the real insertion time. Backdated imports must be `retrospective` and describe their provenance. Do not synthesize live decisions for periods without observations. Historical reconstruction must be explicitly labeled and never imply an obtainable stop fill or overwrite contemporary records.

Only the authenticated owner can suspend or resume app selling. These controls are scoped to the account, symbol and app-attributed entry intent. A hold persists through restarts and an outage, covers every future app sell submission for that episode, and does not affect other symbols, paper trading or later positions. A full close ends the episode; a later entry does not inherit the hold. An explicit resume is required to release the current hold. It does not submit an order; a later eligible cycle can sell under current rules. Already-sent orders may still fill and are not canceled by this local control.

The submission boundary checks the hold for planning, claim, and immediately before sending (including after broker preview). Original stop signals keep being recorded while the hold blocks selling. The automatic loop additionally persists each distinct per-signal submission denial; intents and broker outcomes use their existing history. One row per signal/reason is idempotent. Historical denials from before this deployment can only be added as retrospective records, not falsely attributed to the old loop.

Schema: additive forward-only migration `2026_11_05_000039`, `mcp_decision_records`, encrypted payload, owner/account/source references, immutable PostgreSQL update/delete trigger. No policy or trading activation change is implied by deploying it.

## CRWD owner decision

On November 5 the owner chose HOLD because the remaining position was a small relative dollar amount, declined the assistant's recommendation to close, and separately instructed: **Record hold and suspend automatic CRWD selling**. Entry intent 1; app-attributed quantity at review 0.045547. Original stop $234.67398572; quote $219.98 at 10:47:28 Central. The owner reports an inadvertent device outage; exact outage boundaries remain unknown. Signal 57250 (`initial_stop_hit`) and signal 57472 (`exit_remains_pending`) remain historical facts. Research evidence source 1 stores the original detailed review. Position controls and journal record IDs are verified separately at runtime after deployment.

## Verification

Composer validation; feature checks for authorization, CSRF, encryption, idempotency, notes without effects, suspension/resumption, and position-episode boundaries; dedicated PostgreSQL coverage; real dispatch with a fake gateway demonstrates that a hold introduced during preview withdraws the sell before `place`. No live broker write is used as a test. Runtime rollout must verify migration, readiness, owner hold, read-only submission denial, unaffected other positions, and unchanged CRWD broker fills/dispatch history.
