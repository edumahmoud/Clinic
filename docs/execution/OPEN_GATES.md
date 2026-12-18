# ClinicFlow — launch gates as configuration

**Status:** implemented as configurable boundaries
**Date:** 2026-12-18
**Source of truth for the decisions:** `docs/architecture/erd-v2-decisions-and-open-gates.md`

Every gate is a switch, not a policy. `config/gates.php` holds the switch and the message; `App\Support\FeatureGate` reads it; the `gate:<id>` middleware refuses the request with 503 while the gate is closed. Nothing in the codebase decides what the answer should be — that is the owner's decision, recorded in the gates document.

## 1. The gates

| Gate | Decision state | What is still missing | Route that will carry it |
|---|---|---|---|
| G-01 Merchant of record | product decision recorded (each clinic collects directly) | merchant-of-record identity, gateway contracting/KYC, refund and chargeback responsibility | payment attempt routes (Phase 5) |
| G-02 Commission policy | product decision recorded (agreement-driven, no default rate) | calculation base, issuer, cancellation/refund treatment, collection mechanism | commission assessment routes (Phase 5) |
| G-03 Record sharing | product decision recorded (prior explicit patient permission, default deny) | consent wording and proof, retention, lawful basis, break-glass | clinical record read/export routes (Phase 6) |
| G-04 Dependents and minors | deferred | guardian verification, scoped authority, age transition, exceptions | dependent account routes (later phase) |
| G-05 Clinical governance | open | clinical lead approval of typed facts, terminology, amendments, signatures | clinical entry routes (Phase 6) |
| G-06 Appointment/payment transition | recommended truth table written | owner confirmation of payment-first approval behaviour | booking transition routes (Phase 4) |
| G-07 Capacity targets | open | workload definition and load-test evidence | not a route gate: a release gate, read by deployment checks |

## 2. Which routes carry a gate today

Two gates now sit on routes that exist. Everything else stays a decision with no route
behind it yet, and is attached in the phase named above when its first route is written.

| Gate | Routes it refuses while closed | Why it is on those routes |
|---|---|---|
| G-05 Clinical governance | `POST /providers/{provider}/appointments/{appointment}/medical-record` (write) and `POST /providers/{provider}/medical-records/{record}/corrections` | both are clinical entry: they create the note and the amendment. Reading a note is not clinical entry and is not gated |
| G-06 Appointment/payment transition | `POST /providers/{provider}/appointments/{appointment}/{action}` (check-in, start, complete, no-show) | the transition truth table is what the owner still has to confirm, and this is the only route that moves an appointment through it. Approval was retired as a product, so `approve` and `reject` are no longer actions of this route |

Both are open in local development and in CI (`.env.example` sets the two flags and
`phpunit.xml` sets them for the suite), because the features behind them are the ones
being built and tested. `config/gates.php` keeps every gate closed by default, so a
deployment that does not set the flag serves 503 on those two routes and the message
names the missing decision. `tests/Feature/LaunchGateRouteTest.php` closes each gate
and proves the refusal, and that the rest of the provider surface still answers.

G-01, G-02, G-03 and G-04 have no route of their own yet; G-07 is a release gate read
by deployment checks, never a route.

## 3. Turning a gate on

1. The owner records the decision in `erd-v2-decisions-and-open-gates.md`.
2. Set the environment flag (`GATE_G01_MERCHANT_OF_RECORD=true`, and so on) for that environment.
3. Attach `gate:<id>` to the feature's routes in the same change that adds the feature.

No code change is needed for step 2, and no gate can be turned on by accident: every flag defaults to false, and the test suite asserts it.
