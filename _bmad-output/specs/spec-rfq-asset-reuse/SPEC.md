---
id: SPEC-rfq-asset-reuse
companions:
  - brownfield.md
sources:
  - ../../forge/rfq-asset-reuse/forged-idea.md
---

> **Canonical contract.** This spec and its companion define the agreed behavior. Open questions require decisions before implementation.

# RFQ asset reuse

## Why

RAC may judge that an asset still assigned to a finishing project can be reused before its tentative expected check-in date. Date-based Due Back estimates can miss that asset, while RFQ teams need to see available reuse stock and RAC needs to see which RFQs currently qualify to reuse the same asset.

## Capabilities

- **CAP-1**
  - **intent:** RAC can record or withdraw an asset-wide early-release assessment for its current assignment without current-project approval.
  - **success:** The assessment persists independently of `expected_checkin` while the same assignment remains; RAC can withdraw it, and check-in, reassignment, or loss of availability clears it without changing the expected date.
- **CAP-2**
  - **intent:** Every open RFQ requesting the same asset model includes RAC-assessed assets in its available-stock estimate until they are exclusively reserved elsewhere, even when expected check-in is later than needed-by or the asset is at another Site or discipline.
  - **success:** One unreserved assessed asset appears in each open same-model RFQ's estimate across Sites and disciplines, even if requested quantity is covered; remaining need is then zero. Site and discipline remain visible context, and per-RFQ estimates are never presented as additive global inventory.
- **CAP-3**
  - **intent:** The system identifies each open RFQ for which an asset is currently eligible for reuse, and viewers can see those RFQs according to their role.
  - **success:** No RAC nomination is required. Physically ready, RAC-assessed assigned, and eligible Due Back-only assets automatically appear for each open RFQ they qualify for, once per asset, provided the asset has a usable status. Due Back-only consideration is labeled as an estimated return, not availability now; an overdue expected check-in cannot qualify on its own. RAC sees RFQ identities across Sites; an RFQ/RFI Leader sees their own RFQ and an indication/count of other current RFQs without their identities. The list updates when eligibility changes, an RFQ closes, or an asset is exclusively reserved.
- **CAP-4**
  - **intent:** RAC can give one RFQ an exclusive reservation while the asset remains deployed, with competing RFQ estimates updated and an unfulfilled reservation visible.
  - **success:** A second RFQ cannot reserve the same asset; after reservation, other RFQs no longer count it as available or currently considering it, the winning RFQ appears as reserved instead of considered, and a failed release leaves a visible unfulfilled claim.
- **CAP-5**
  - **intent:** The workflow can complete physical release and handover after planning or reservation.
  - **success:** Handover to the new project follows release and check-in from the current assignment; an assessment, reservation, or RFQ win alone does not transfer the asset. A won RFQ's reservation becomes a fulfilled delivery allocation only after actual checkout to the winning project.
- **CAP-6**
  - **intent:** The RFQ/RFI Leader can explicitly close an RFQ project after it is won, lost, or canceled, using their project-management rights.
  - **success:** The RFQ/RFI Leader can close the project and RAC cannot close it through the reuse workflow; a closed RFQ stops receiving current availability estimates, while covering its requested quantity or passing its needed-by date does not close it automatically.
- **CAP-7**
  - **intent:** The workflow can resolve reservations according to RFQ closure outcome.
  - **success:** Closing a won RFQ removes it from current consideration but keeps its exclusive reservation visible as awaiting delivery until check-in and checkout to the winning project fulfill it; closing a lost or canceled RFQ removes it from current consideration and releases its reservation for other RFQs. After release, current consideration is recalculated for still-open eligible RFQs.
- **CAP-8**
  - **intent:** RFQ viewers can distinguish physically ready stock from RAC-assessed assigned stock within the “Available for RFQ planning” total.
  - **success:** The total equals usable unassigned ready assets plus usable RAC-assessed still-assigned assets, with no duplicate when an assessed asset also appears in Due Back. Unassessed date-based Due Back assets remain a separate figure outside this total.
- **CAP-9**
  - **intent:** RFQ viewers can see procurement shortfall and Pending to Buy estimated from ready, RAC-assessed, and eligible Due Back assets together.
  - **success:** Projected coverage is the lesser of requested quantity and distinct assets in those three groups; a past expected check-in does not qualify an asset as Due Back. Shortfall is requested quantity minus projected coverage, and Pending to Buy is shortfall times the model reference price. With 5 needed, 2 planning-available, 3 eligible Due Back, and a 100 unit price, shortfall and Pending to Buy are both zero.
- **CAP-10**
  - **intent:** RFQ viewers can see potential Estimated Savings that include assets due back by the needed-by date, even when RAC has not assessed them for early release.
  - **success:** Estimated Savings equals projected coverage from CAP-9 times the model reference price. In the 5 needed, 2 planning-available, 3 eligible Due Back, 100 unit price example, Estimated Savings is 500.
- **CAP-11**
  - **intent:** RAC can inspect assets reserved by other RFQs without exposing other project identities to RFQ/RFI Leaders.
  - **success:** RAC's “Reserved by Other Project” count links to the filtered asset list with Project visible by default; an RFQ/RFI Leader sees the count without that link or project identities through this RFQ reuse view.

## Constraints

- The RAC assessment is distinct from the expected check-in date and cannot change it as a side effect.
- Current RFQ consideration is calculated from eligibility; RAC does not manually nominate an asset to, or remove it from, an individual RFQ. An exclusive reservation is a separate commitment.
- Due Back-only consideration requires an expected check-in that has not passed and is on or before that RFQ's needed-by date; label it as an estimated return and count an asset once when it qualifies through multiple routes.
- An assigned asset with an overdue expected check-in does not contribute through the Due Back route to RFQ consideration, projected coverage, Estimated Savings, shortfall, or Pending to Buy. Updating that date can restore Due Back eligibility; a current RAC early-release assessment qualifies independently.
- Unusable or unavailable asset statuses, including lost, broken, archived, or disposal states, override both Due Back dates and RAC assessments for all RFQ reuse lists and estimates. Correcting the status can restore eligibility if other criteria hold; map exact application statuses during implementation.
- A reservation removes competing RFQs from the current consideration list; release recalculates the list from current eligibility, without restoring historical nomination records.
- Only projects explicitly marked `is_rfq` participate; existing RFQ projects need their markers checked and corrected before this filter is enforced. Project names are not used to infer RFQ identity.
- Preserve “Reserved by Other Project” as a count of reserved assets, separate from current RFQ consideration. RAC retains its linked asset list; RFQ/RFI Leaders see the count only.
- Asset details remain subject to existing role and Site visibility. Aggregate estimates may exceed the asset rows a user can inspect; the UI must not imply that the visible rows are the full aggregate.
- Full cross-Site RFQ consideration identities are available to RAC; RFQ/RFI Leaders see only their own RFQ identity plus an indication of other currently eligible RFQs.
- RAC may see the current asset holder across Sites to coordinate release; RFQ/RFI Leaders see Site and availability state without holder identity.
- Site or discipline mismatch alone cannot exclude a RAC-assessed same-model asset from an open RFQ's planning estimate.
- Covering an RFQ's requested quantity does not close the RFQ or hide alternative available assets; remaining need and available stock are distinct figures.
- RFQ closure is explicit; the needed-by date and request coverage cannot substitute for it.
- An assigned asset may count in planning, but cannot be treated as physically handed over before release and check-in.
- Winning an RFQ does not fulfill its reservation. Fulfillment requires actual checkout to the winning project after check-in from the prior assignment; until then the exclusive claim remains visible as awaiting delivery.
- Do not label the combined planning total “Reusable Now”; that existing term denotes unassigned stock. Do not double-count an asset that qualifies under both an expected return date and RAC assessment.
- A tentative expected return date alone cannot move an assigned asset into “Available for RFQ planning.”
- Checking in an assessed asset clears its early-release assessment; current RFQ consideration continues if the asset becomes physically ready.
- Withdrawing an early-release assessment while the asset remains assigned removes the assessment eligibility route. The asset remains in current RFQ consideration where it independently qualifies as Due Back, labeled as an estimated return; reassessment restores the assessment route automatically.
- Closing an RFQ removes it from current consideration, regardless of outcome; a won RFQ's retained reservation remains visible as reserved.
- Estimated Savings, procurement shortfall, and Pending to Buy use the same projected coverage estimate; eligible Due Back reduces estimated shortfall even though it remains outside the immediate planning-availability breakdown.
- Count an asset once in Estimated Savings even when it is both RAC-assessed and Due Back; cap covered quantity at the RFQ's requested quantity.

## Non-goals

- Manual per-RFQ asset nomination, withdrawal, and nomination-history controls.
- Automatically checking in, reassigning, or transferring an asset when RAC marks it or reserves it.
- Replacing the expected check-in date with an early-release date.

## Success signal

For an asset assigned to a project with a tentative return in two months, RAC marks it for early reuse. Two relevant RFQs needing it sooner each include it in “Available for RFQ planning” under the still-assigned breakdown; both automatically appear as currently considering the asset. Reserving it for one RFQ removes it from the other's available estimate and current consideration without moving it physically. Handover occurs only after release and check-in.

## Open Questions

- For a won RFQ, who can release or replace a retained reservation when delivery cannot happen, and under which conditions?
- Which exact application status IDs and categories correspond to unusable or unavailable assets, and therefore clear CAP-1 assessments?
- What state and operator action resolve a reservation that cannot be fulfilled?
