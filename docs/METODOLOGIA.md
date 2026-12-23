# Working methodology

This document describes how the project was developed: what the person did, what was delegated to AI tools, how each step was verified, and which modules were worked on in parallel or in series. Its goal is that any code decision can be traced back to its origin.

## Principle

The AI proposes and the person decides. The person is accountable for every line delivered. No AI output enters the repository without human review and independent verification.

## Pipeline per module

The modules (M00 to M11) followed the same cycle:

```mermaid
flowchart LR
    subgraph MXX[Module MXX]
        direction LR
        I[Research] --> K[Context]
        N[Overnight research] --> K
        K --> P[Proposal, spec and design]
        P --> T[Atomic tasks]
        T --> A[Apply]
        A --> V[Verify with another model]
        V -->|findings| A
        V --> R[Manual review]
        R -->|finding| A
        R -->|approved| L[PR ready]
    end
```

Daytime research and overnight research run in parallel, and both feed the module's context.

| Phase | Output |
|---|---|
| Research (daytime) | Findings verified against the brief and the code |
| Overnight research | Reports from the overnight chain, as input without prior review |
| Context | Guardrails, requirements with their source line and the real repo state |
| Proposal, spec and design | Scope, verifiable requirements and decisions with alternatives |
| Tasks | Single-action tasks, with a single owner per file and PR cut |
| Apply | Code and tests per slice |
| Verify | Verdict: approved, approved with warnings, or rejected |
| Manual review | Reading and testing in the browser. Approves or returns findings |
| PR ready | Slice that passed verify and manual review |

**Cycle rules:**

- Each task cites the requirement it fulfills and the decision behind it.
- Each file has a single owner within a module. Two tasks never write the same file.
- Verify is run by a different model than apply, in a new context. The reviewer does not inherit the author's assumptions. In practice, the verify model was switched by hand at each review.
- Manual review is the last gate. If it approves, the PR is ready. If it finds an issue, it goes back to Apply.
- Verify and manual review findings are fixed and verified again. No progress is made with open high-severity findings.

## Parallel and serial work

**Worktrees.** Each active module had its own working tree (`git worktree`), with its branch and folder. This allowed two modules to advance without mixing changes. Since the Docker stack is one per machine, only one environment was kept running at a time (recorded by M08). The worktrees were removed after the merge. The overnight sandbox copies no longer exist on disk.

**Dependencies.** The order between modules follows the graph in `MODULOS.md`. M07 and M08 do not depend on the domain and could advance in parallel with M03 to M06.

```mermaid
flowchart LR
    M00 --> M01 --> M02 --> M03 --> M04
    M02 --> M07 --> M08
    M03 --> M05
    M03 --> M06
    M04 --> M09
    M05 --> M09
    M06 --> M10
    M08 --> M09
    M08 --> M10
    M09 --> M11
    M10 --> M11

    subgraph PAR[Observed overlaps]
        direction TB
        P1[M05 ∥ M06 · Dec 22]
        P2[M02 ∥ M08 · Dec 21]
        P3[M09 ∥ M10 · Dec 23, about 30 min]
        P4[M10 ∥ M11 Phase A · Dec 23]
    end
```

**In parallel (with evidence):**

- **M05 and M06 (Dec 22):** they overlapped from 19:54 to 20:18. M06's `tasks.md` records it as planned.
- **M02 and M08 (Dec 21):** M08 was done within M02's window. M08's package records it.
- **M09 and M10 (Dec 23):** about 30 minutes, while M09 was closing its tracker branch.
- **M10 and M11 (Dec 23):** M11's Phase A (documentation) ran while M10 was in progress.
- **Overnights:** research ran in parallel (lane A, read-only) and writing ran in series (lane B).

**In series (by dependency):** M00 → M01 → M02 → M03 → M04 → M09 → M11, and M03 → M05 and M06 → M10 → M11. Within each module, the phases run in series, and the apply slices too, because each branch depends on the previous PR.

**Exception to record:** M07 was first done in the night-1 sandbox and then moved to its branch. It is not parallel to M01: its commit is earlier, and the dependency on the real branch was met when integrating it.

## Cases per module

### M00 · Plan and architecture
- **What was done:** `ARCHITECTURE.md` as a draft, with the minimal ADRs and diagrams, merged into `main` by PR #1.
- **Decision:** "Pest" was corrected to "PHPUnit 12", because PHP 8.3 does not meet Pest 5's requirements.
- **Verification:** review against section 7.2 of the brief. There is no verify report for the module.
- **Lesson:** verify the actual version of each dependency before pinning it in an ADR.

### M01 · Docker and environment
- **What was done:** six-service environment with a multi-stage Dockerfile and `.env.example`, merged by PR #2.
- **Decision:** PHP 8.5 was tried, discarded, and 8.4 was kept (approved on Dec 19).
- **Verification:** clean install from a clean copy, `composer check` and independent review, which produced fixes (empty APP_KEY, test database, healthcheck).
- **Lesson:** the defense notes must match what was actually run. In M01 there are two notes that do not match about the startup without cache; this must be resolved before citing it.

### M02 · Authentication
- **What was done:** Fortify in headless mode, custom Blade views, validation in `CreateNewUser` and a per-IP limit on login attempts.
- **Decision:** a single PR to `main` with `size:exception` (D51, D66), with sub-branches A and B (D64).
- **Verification:** verify A found null bytes that truncated data, a 500 with invalid UTF-8, and a misused `old()`. They were fixed with D70, D71 and `bail` in the Action. Verify B flagged a conflict with D75 and JS with no recorded decision.
- **Lesson:** each verify pass found real failures.

### M03 · Report domain
- **What was done:** `Outage` model with `geography`, enums, `OutageRules`, DTOs, Policy and four Actions.
- **Decision:** published in a PR of about 2,038 lines with `size:exception`, versus a forecast of about 930 (D122). The failed forecast was documented instead of rewriting commits.
- **Verification:** tests against real PostgreSQL and an `EXPLAIN` over 100,000 rows. The domain tests from the overnight queue were never run.
- **Lesson:** the line forecast failed mostly because of the tests, not the production code.

### M04 · Abuse prevention
- **What was done:** two per-user limits (5 reports per hour and 3 active), inside the `CreateOutage` Action with `lockForUpdate`.
- **Decision:** the limit lives in the Action and not in the route, because Livewire does not go through routes (D127 to D133).
- **Verification:** PR #9 review with no critical issues and two warnings. Manual test with two parallel processes: the active maximum was not exceeded.
- **Lesson:** enforce the rule where all entry points pass, not where one of them does.

### M05 · Expiration
- **What was done:** `due()`, `isDue()` and `effectiveStatus()` on the model, an `ExpireOutages` job and a scheduler every minute. Delivered in three PRs.
- **Decision:** `active()` uses `>` and `due()` uses `<=` (D135). Two to three PRs based on the planned size (D139).
- **Verification:** verify 1a and 1b with warnings. A shared-database failure was attributed to tests running in parallel, and since then they run in series. Verify 2 approved the suite.
- **Lesson:** the read defines what "active" means and the job only persists. Tests that share a database run in series.

### M06 · Public map API
- **What was done:** `GET /api/v1/outages` with bbox validation, query with `ST_DWithin`, allowlist Resource, results cap, throttle and per-cell cache.
- **Decision:** the OpenAPI contract was written before the controller (D140 to D144).
- **Verification:** there are no verify reports in the module folder. Verification is recorded in the tests and the later review.
- **Fix:** the cache cell rounding did not contain the visible bbox; it was fixed and a test was added (`4516019`).
- **Lesson:** the contract before the implementation. A change that does not respect it shows up in the documentation.

### M07 · Design system
- **What was done:** tokens in `@theme`, six Blade components, layout with navbar and error pages.
- **Decision:** the `#E5484D` accent was kept even though it does not meet AA for normal text, and it was documented as a limitation (D35).
- **Verification:** the overnight verification (12 tests, Pint and build) is the only dated record. The independent review and Lighthouse mentioned in the defense have no report.
- **Lesson:** when two requirements clash, document the conflict instead of silently changing the color.

### M08 · Map adapter
- **What was done:** Leaflet isolated in `outage-map.js` behind `<x-map>`, with one instance per element, full `destroy()` and polling that pauses when the tab is hidden.
- **Decision:** no JavaScript test runner, due to budget (D85). Coverage relies on view tests and a manual checklist.
- **Fix:** `Js::from` emitted an expression that `JSON.parse` could not read, and the map would not start. It was changed to `json_encode` (D91).
- **Lesson:** the serialization format is chosen based on what the client reads, not on the helper's convenience.

### M09 · Report screens
- **What was done:** three Livewire screens (list, create, edit) with Form Objects, a countdown and a map that talks to the adapter through DOM events.
- **Decision:** the person questioned the PR cut due to the 400-line cap. It was redone into seven slices plus one (D169) and `feature-branch-chain` was chosen (D170).
- **Verification:** verify per slice, test gate, Pint, PHPStan and build, and a manual browser checklist.
- **Fix:** PHPStan did not count usages from `tests/`, and T005 went from P1 to P3 (D171). The P3 slice measured 489 lines versus about 373 planned and was split into three PRs (D172).
- **Lesson:** measure the real size before publishing a PR.

### M10 · Public map
- **What was done:** home with the public map, `/mapa` route and a reusable panel with loading, empty and error states and an accessible list.
- **Decision:** the person approved recommendations M10-a to M10-m, and decided that "Retry" ignores the 429 backoff (F12).
- **Verification:** seven verifies, manual browser review and a clean clone of `main`.
- **Fix:** the P3 verify rejected the home for using voseo (CRITICAL), against the neutral-Spanish rule (the UI was in Spanish at the time; the project is now in English). The browser review found a `TypeError` when requesting "View all outages": the layer did not expose its bounds. It was fixed with a group of elements that does expose them (`e0501a2`).
- **Lesson:** tests can pass with broken code. The browser caught what the tests did not see.

### M11 · Documentation and delivery
- **What was done:** README in neutral Spanish, final ARCHITECTURE, OpenAPI and Retrospective. (This records the state at the time: the project is now documented in English.)
- **Decision:** the README in neutral Spanish, against the initial recommendation (D192). The seeder was kept with 7 outages and the tests were aligned (D193).
- **Verification:** two clean installs from a public clone. The second without prior images or containers.
- **Fix:** in the `main` clone the suite was red, because the test expected 3 outages and the seeder creates 7. It was fixed in PR #45.
- **Lesson:** a README and a test out of sync go unnoticed until tested from scratch.

## Overnight research chain

To research without slowing down daytime work, an overnight chain was used:

- **Lane A:** read-only subagents that research in parallel and return reports.
- **Lane B:** a single orchestrator in series, the only one that writes the deliverables, in a sandbox.
- **Time-boxed queue:** each task has an ID, a deliverable with an exact path, dependencies and a maximum time.
- **Nothing enters the repo without review.** The reports are inputs, not final documents.
- **On waking:** first the summary, then the partial or failed reports, and then the useful parts are moved into the canonical documents.

The nights logged their failures (one failed task and one partial). A recorded failure is worth more than a result without context.

## Control rules

1. **Permission before delegating.** No subagent is launched, and no git write operation is performed, without explicit approval.
2. **Do not decide silently.** Each decision is recorded with its alternatives, its reason and its cost.
3. **Verify with a different model and context.** The reviewer is not the apply model and does not keep its conversation.
4. **Manual testing before delivery.** A module is not closed without going through it in the browser.
5. **Conventional and atomic commits.** One commit per reviewable unit of work, with no tool attribution.
6. **Dated figures.** Any number (tests, lines, times) is taken from a verified run, with its date.

## Planning structure

The planning lives outside the repository and is not published:

```
planificacion/
├── DECISIONES.md        technical decisions with alternatives and rationale
├── MODULOS.md           module map and their order
├── modulos/MXX/         per module: research, proposal, spec, design, tasks, pending
├── noche/               overnight chain: one folder per night (queue, protocol, reports)
├── defensa/             review preparation: notes per module and study cards
└── referencias/         cross-cutting research (security, optimization, style)
```

The relevant decisions are summarized in the repository, in `ARCHITECTURE.md` (ADR).
