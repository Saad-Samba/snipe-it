# RFQ asset reuse — forged direction

- RAC can mark a still-assigned asset as available for early reuse based on its own assessment, without current-project approval. This asset-level signal is separate from the tentative expected check-in date.
- The marked asset counts as available in each relevant RFQ's planning estimate. Those RFQ estimates are alternative scenarios; their quantities must not be summed as global stock.
- RAC explicitly nominates an asset to an RFQ to record that the RFQ is *considering* it. An asset can be nominated to several RFQs, and its asset view should identify them.
- An exclusive reservation can belong to only one RFQ while the asset is still deployed. Other RFQs must recalculate. Actual release and check-in precede handover to the new project; an unfulfilled reservation stays visible.
- The existing linked “Reserved by Other Project” count remains useful. It lists reserved assets, not all RFQ nominations; its destination hides Project by default.
- Rejected: using expected check-in alone as the early-release signal, automatically treating every model match as a deliberate RFQ nomination, and requiring physical check-in before future reservation.
- Still to define: what makes an RFQ relevant, who can see other RFQ identities across Sites, how stale assessments/nominations expire, and how the planning count distinguishes assessed stock from physically ready stock.

Code baseline: `origin/feature/reuse-workflow` at `c99b0f4261` (fetched 2026-12-02). This is a product direction, not an implementation specification.
