---
title: 'Simplify RAC request asset toolbar'
type: 'feature'
created: '2026-12-07'
status: 'done'
route: 'oneshot'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent">

## Intent

**Problem:** The RAC request asset page has floating bucket filters and actions unlike the requester view.

**Approach:** Remove the bucket navigation, place sourcing export alongside the table toolbar like requester export, and keep the no-more-stock action compact without changing its authorization or other asset pages.

</frozen-after-approval>

## Implementation Notes

Keep direct bucket routes, read-only assigned candidates, bulk actions, and export scope intact. Verify request-scoped pages and other asset pages.

Moved existing export and no-stock form into the table toolbar with a non-JavaScript fallback. Removed bucket navigation only; routes and permissions remain. Targeted tests: 3 passed, 46 assertions.

## Review Triage Log

- Bucket navigation removal: intentional user request; existing direct links and routes remain.
- Narrow-screen overflow: mitigated with wrapping and max-width; live responsive rendering not verified.
- Removed navigation assertion: replaced by absence assertions; direct assigned view remains tested.
