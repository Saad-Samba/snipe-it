# RFQ asset reuse — analyst assessment

Status: superseded discovery draft; see `../forge/rfq-asset-reuse/forged-idea.md` for the adopted direction  
Source: request quoted by Saad and follow-up discussion on 2026-12-02  
Code baseline: `origin/feature/reuse-workflow` at `c99b0f4261` (fetched 2026-12-02)

## User need

The options and questions below record the earlier discovery state. The Forge session subsequently adopted a RAC-controlled early-release signal and explicit RFQ nomination; use the linked forged idea as the current decision record.

The requester wants to identify assets in finishing projects that could serve RFQs even while those assets remain deployed. They also want to see the RFQs in which an asset is being considered for reuse, including simultaneous consideration by several RFQs.

## What the official branch already does

| Behavior | Evidence | Assessment |
| --- | --- | --- |
| “Reusable Now” counts unassigned, deployable assets. | `app/Models/AssetModel.php` (`availableAssets`); `app/Models/Asset.php` (`scopeRTD`) | Deployed assets cannot enter this bucket. |
| “All Sites Due Back” counts assigned assets with `expected_checkin` on or before the request's needed-by date, excluding RFQ-reserved status. | `app/Models/AssetModel.php` (`dueBackAssetsByDate`); `app/Actions/CheckoutRequests/EstimateAssetModelReuseAction.php` | This is a date-based estimate, not a statement that the current project can release the asset now. |
| “Reserved by Other Project” is a linked count in the submitted-request table. | `resources/views/account/partials/submitted-requests-table.blade.php`; `resources/views/partials/bootstrap-table.blade.php`; `app/Http/Controllers/Api/ModelRequestsController.php` | Link opens the filtered asset list for users with asset-view access. No duplicate link is needed. |
| The destination list filters assets by model, configured RFQ-reserved status, and a different `project_id`. | `app/Http/Controllers/Api/AssetsController.php` (`reserved_other_project`) | It shows reserved assets, not every RFQ merely considering an asset. The filter does not check `projects.is_rfq`. |
| The destination asset table has a Project column, hidden by default. | `app/Presenters/AssetPresenter.php` | The list does not immediately answer which project holds each asset. |
| `checkout_request_assets` records allocation and has a unique constraint on `asset_id`. | `database/migrations/2026_05_01_160000_create_checkout_request_assets_table.php` | It cannot represent simultaneous consideration by several RFQs. |

The counts are aggregate across Sites, while the asset list is role scoped. A user may therefore see fewer rows than the linked count; the UI should explain this if the count and visible list differ.

## Options under evaluation — no solution selected

1. **Keep the date-based Due Back view.** Improve how people inspect and interpret assets expected back before an RFQ needs them. This uses the existing `expected_checkin` field but does not express whether an earlier release is possible.
2. **Add an early-release signal.** If stakeholders decide they need a distinct signal, RAC would be the role to mark an assigned asset. Saad said RAC would not need current-project approval to show the signal. The meaning, reliability, and effect on estimates are still undecided. No flag is approved yet.
3. **Record RFQ consideration separately.** If the requirement is to know exactly which RFQs are considering each asset, investigate a many-to-many planning relationship distinct from exclusive allocation. The meaning and lifecycle of “considered” need definition first.
4. **Improve the existing reserved list.** The linked “Reserved by Other Project” count already opens an asset list. Showing Project by default and explaining aggregate-count versus role-scoped-list differences are possible usability improvements, not agreed changes.

If an early-release signal is chosen, marking it should not by itself check in, reassign, reserve, or promise the asset; the actual release process still needs definition. These are analysis options, not approved requirements or implementation authorization.

## Decisions needed from requester and RAC/project owners

1. Is a separate early-release signal valuable enough to add, or can the need be met through the existing Due Back view and better asset details?
2. If a signal is chosen, what does it mean: RAC can arrange release today, release after a lead time, or only that release is open to negotiation? Should it change the RFQ estimate? **Initial recommendation:** keep it out of firm available stock until release is confirmed.
3. What does “considered in an RFQ” mean operationally: nominated candidate, requested by a person, approved option, or tentative reservation? Who creates and removes that relationship?
4. Should one asset be considered by several RFQs while at most one RFQ holds an actual reservation? **Initial recommendation:** distinguish consideration from exclusive commitment.
5. May requesters see other RFQ identities and current holders, or only RAC and other authorized roles? How should cross-Site visibility work?

## Recommended next BMad step

First decide whether the early-release signal is needed. Then resolve the remaining questions with the requester and RAC/project stakeholders before turning any selected behavior into a scoped `bmad-spec` artifact.
