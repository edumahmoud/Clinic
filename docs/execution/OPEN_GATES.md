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

## 2. Why no live route is gated yet

The gates exist and the middleware is registered, but none of the routes currently in the codebase belongs to a gated feature: there are no payment, commission, clinical-record, booking or dependent routes yet. Attaching a closed gate to a route that exists today would take the product down by default — gating patient registration on G-04, for example, would block every registration until the dependent rules are decided, which is not what that gate means.

Each gate is attached when its feature's first route is written, in the phase named above. The tests prove the boundary works today: closed refuses with 503 and a message, open lets the request through, an unknown gate is closed.

## 3. Turning a gate on

1. The owner records the decision in `erd-v2-decisions-and-open-gates.md`.
2. Set the environment flag (`GATE_G01_MERCHANT_OF_RECORD=true`, and so on) for that environment.
3. Attach `gate:<id>` to the feature's routes in the same change that adds the feature.

No code change is needed for step 2, and no gate can be turned on by accident: every flag defaults to false, and the test suite asserts it.
