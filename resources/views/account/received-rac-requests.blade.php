@extends('layouts/default')

@section('title')
    {{ $pageTitle }}
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-body">
                    <div class="alert" style="background-color: {{ $snipeSettings->header_color ?: '#3c8dbc' }}; border-color: {{ $snipeSettings->header_color ?: '#3c8dbc' }}; color: #fff;">
                        <x-new-feature-label />
                        These requests were routed to you because reusable inventory falls within one or more of your site-and-discipline RAC scopes. Open a request to review and allocate the matching inventory.
                    </div>

                    <table
                        data-cookie-id-table="racReceivedRequests"
                        data-id-table="racReceivedRequests"
                        data-side-pagination="client"
                        data-advanced-search="false"
                        data-sort-order="desc"
                        data-sort-name="received_at"
                        id="racReceivedRequests"
                        class="table table-striped snipe-table"
                        data-url="{{ $dataUrl }}"
                        data-export-options='{
                          "fileName": "rac-received-requests-{{ date('Y-m-d') }}",
                          "ignoreColumn": ["actions"]
                        }'>
                        <thead>
                        <tr>
                            <th data-field="request_id" data-sortable="true" data-formatter="requestDetailLinkFormatter">ID</th>
                            <th data-field="name" data-sortable="true" data-formatter="requestModelLinkFormatter">Model</th>
                            <th data-field="project" data-sortable="true" data-formatter="requestProjectLinkFormatter">{{ trans('general.project') }}</th>
                            <th data-field="requested_by" data-sortable="true">Requestor</th>
                            <th data-field="company" data-sortable="true">Destination Site <x-new-feature-label /></th>
                            <th data-field="destination_discipline" data-sortable="true">Destination Discipline <x-new-feature-label /></th>
                            <th data-field="inventory_disciplines" data-sortable="true">Inventory Discipline(s) <x-new-feature-label /></th>
                            <th data-field="qty" data-sortable="true">Requested Qty</th>
                            <th data-field="scoped_available_count" data-sortable="true" title="Currently reusable assets in your routed sites and inventory disciplines.">Available in Your Scope</th>
                            <th data-field="assigned_candidates_count" data-sortable="false" data-formatter="requestAssignedCandidatesFormatter" title="Matching assets currently assigned, including assets with missing project links. Release confirmation is required; excludes assets due back by the needed date.">In Use</th>
                            <th data-field="remaining_quantity" data-sortable="true">Remaining</th>
                            <th data-field="needed_by_date" data-sortable="true" data-sorter="dateObjectSorter" data-formatter="dateDisplayFormatter">Needed By</th>
                            <th data-field="rac_status" data-sortable="true" data-formatter="requestStatusFormatter">Status</th>
                            <th data-field="received_at" data-sortable="true" data-sorter="dateObjectSorter" data-formatter="dateDisplayFormatter">Received</th>
                            <th data-field="updated_at" data-sortable="true" data-sorter="dateObjectSorter" data-formatter="dateDisplayFormatter">Updated</th>
                            <th data-field="actions" data-switchable="false" data-searchable="false" data-sortable="false" data-formatter="requestWorkflowActionsFormatter">{{ trans('table.actions') }}</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    @include('partials.bootstrap-table')
@stop
