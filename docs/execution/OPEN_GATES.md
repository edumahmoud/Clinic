# ClinicFlow — launch gates as configuration

**Status:** implemented as configurable boundaries. **G-05 and G-06 were opened by the owner on 18 December 2026.** **G-06 is no longer an open gate:** on 19 December 2026 the owner decided it collection-first (check-in, collect, start, note, close), the order is enforced in `AppointmentLifecycle`, and the switch that remains is a kill switch, not a pending decision.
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
| G-05 Clinical governance | **decided and open (18 Dec 2026)** | clinical lead approval of typed facts, terminology, amendments, signatures | clinical entry routes |
| G-07 Capacity targets | open | workload definition and load-test evidence | not a route gate: a release gate, read by deployment checks |

## 2. Which routes carry a gate today

Two gates now sit on routes that exist. Everything else stays a decision with no route
behind it yet, and is attached in the phase named above when its first route is written.

| Gate | Routes it refuses while closed | Why it is on those routes |
|---|---|---|
| G-05 Clinical governance | `POST /providers/{provider}/appointments/{appointment}/medical-record` (write) and `POST /providers/{provider}/medical-records/{record}/corrections` | both are clinical entry: they create the note and the amendment. Reading a note is not clinical entry and is not gated |

G-06 is decided, so it is not listed above: `POST /providers/{provider}/appointments/{appointment}/{action}`
still carries `gate:G-06`, but the gate is now only a kill switch on the desk's
transitions. What protects the order is the lifecycle itself, which refuses `start` with
`409 payment_not_collected` until the visit's obligation is paid. The doctor's own
`POST /me/doctor/appointments/{appointment}/confirm` no longer carries the gate: it
offers arrival and no-show, never the start, so it has no money transition to protect
and must keep working when a deployment closes the desk.

**Both are open by default in `config/gates.php` since 18 December 2026, in every
environment including production.** The flag remains, so a deployment can close either
gate with one variable (`GATE_G05_CLINICAL_GOVERNANCE=false`,
`GATE_G06_BOOKING_TRANSITIONS=false`), and the closed path still answers 503 with the
message that names the decision. `tests/Feature/LaunchGateRouteTest.php` proves both
states: closed refuses, open lets the write through.

G-01, G-02, G-03 and G-04 have no route of their own yet; G-07 is a release gate read
by deployment checks, never a route.

## 3. Turning a gate on

1. The owner records the decision in `erd-v2-decisions-and-open-gates.md`.
2. Set the environment flag (`GATE_G01_MERCHANT_OF_RECORD=true`, and so on) for that environment.
3. Attach `gate:<id>` to the feature's routes in the same change that adds the feature.

No code change is needed for step 2, and no gate can be turned on by accident: every flag defaults to false, and the test suite asserts it.
