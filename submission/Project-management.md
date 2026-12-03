# Sprint plans and risk register

Use incremental delivery. Each sprint should produce a working feature or reviewable artifact. This is the planned schedule. Use actual dates, owners, decisions and commit links when reporting what the team did.

| Weeks | Increment | Work and acceptance gate |
|---|---|---|
| 1–3 | Scope, requirements and accounts | Define the problem, confirm core features, choose the process model, and draft the SRS. Show student registration and sign-in. |
| 4–6 | Design, inventory and booking | Review UML and schema, implement room listing and inventory controls, and demonstrate administrator confirmation. Verify last-space booking under concurrency. |
| 7–9 | Payments and system testing | Verify simulated Paystack responses, offline references, optional SMS queueing and full refunds. Record test results and remaining issues. |
| 10 | Submission | Review deliverables and Git authorship. Rehearse a timed demo and collect individual reflections. |

## Role rotation

Replace A–E with assigned team members. If there are four members, distribute the fifth member's support duties among the four roles.

| Weeks | Project manager | Lead developer | Tester | Documentation lead | Support |
|---|---|---|---|---|---|
| 1–3 | A | B | C | D | E |
| 4–6 | B | C | D | E | A |
| 7–9 | C | D | E | A | B |
| 10 | D | E | A | B | C |

For a four-person group rotate A–D one column to the left every three weeks, moving the first member to the documentation role.

## Risk register

| Risk | Likelihood / impact | Owner role | Response and evidence |
|---|---|---|---|
| Two students request the final bed simultaneously | Medium / High | Lead developer | Use database locks. The HTTP suite tests two simultaneous requests. |
| Paystack test access or internet is unavailable on demo day | Medium / High | Project manager | Rehearse the sandbox. Keep a verified offline reference walkthrough and simulated gateway test output available. |
| A payment status is delayed or a notification repeats | Medium / High | Lead developer | Reconcile using the saved reference. The gateway suite tests repeated notifications and timeout handling. |
| Private details are included in evidence or source control | Medium / High | Documentation lead | Use sample accounts, check tracked files, and keep provider keys in private configuration. |
| Member contributions or reflections are missing at submission | Medium / High | Project manager | Check commit authors after each sprint and verify one personal reflection per member in Week 10. |
| Draft requirements drift from the implementation | Medium / Medium | Documentation lead | Review each final requirement against the app, assign follow-up items, and get team sign-off. |
