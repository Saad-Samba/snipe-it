---
title: 'Requester In Use aggregate'
type: 'feature'
created: '2026-12-07'
status: 'done'
route: 'oneshot'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent">

## Intent

**Problem:** Requesters see a dash for In Use and the demo has no asset in that category.

**Approach:** Show request owners an aggregate count consistent with the requester sourcing export while keeping asset details permission-protected, and seed a matching example.

</frozen-after-approval>

## Implementation Notes

Reuse the existing In Use classification, exclude due-back and reserved items, preserve authorized staff visibility and avoid granting asset access. Verify request ownership and request permission, cross-company behavior, restricted detail access, and seeded count.

Shared the classification with export; requester-only counts are cross-site, while staff links and counts remain scoped. Seeded VN1630A-006. Focused SQLite tests passed: 23 tests, 167 assertions.

## Review Triage Log

- Count/link mismatch: medium, fixed by retaining staff-scoped counts.
- Tooltip scope: low, corrected.
- Cross-company verification gap: medium, fixed by testing requester API against seeded cross-site export with restricted detail access.
- Export parity: medium, fixed by comparing each model count with export; existing tests cover deadline and eligibility boundaries.
