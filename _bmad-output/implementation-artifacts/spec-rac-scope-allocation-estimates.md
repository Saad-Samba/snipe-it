---
title: 'Align RAC scope and allocation estimates'
type: 'bugfix'
created: '2026-12-07'
status: 'done'
route: 'oneshot'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent">

## Intent

**Problem:** Procurement estimates omit allocations and RACs can see assets outside their routed scopes while stale inbox entries appear actionable without availability context.

**Approach:** Count request allocations once in live estimates; enforce routed site and discipline on RAC candidate discovery, suggestions, and checkout; show current scoped availability while preserving RAC history and no-stock workflow.

</frozen-after-approval>

## Implementation Notes

Maintain existing allocation lifecycle and request history; project-wide reservation totals are not a substitute for request-specific allocations. Validate role authorization and multi-pair scope.

Request allocations are included once; RAC scope uses exact site-discipline pairs for discovery and checkout; inbox retains history with current scoped count. Group estimates process each remaining deadline; checkout locks request before final capacity check. SQLite: 101 tests, 662 assertions.

## Review Triage Log

- Historic allocation lifecycle: pre-existing allocation link persists at check-in; current estimate follows existing allocation-status semantics. Deferred lifecycle reconciliation.
- Excess allocations: fixed with request row lock and capacity check.
- Group deadlines: fixed with chronological stock allocation and tests.
- Superuser count/list mismatch: fixed by matching visibility.
- Multiple scope pairs and unauthorized checkout: covered by targeted tests.
