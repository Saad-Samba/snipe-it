<?php

namespace App\Http\Requests;

use App\Models\CheckoutRequest;
use App\Models\Setting;
use Illuminate\Validation\Rule;

class AssetCheckoutRequest extends Request
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $settings = \App\Models\Setting::getSettings();
        $requestContext = $this->routeIs('hardware.bulkcheckout.store') && $this->filled('request_id')
            ? CheckoutRequest::with('project')->find($this->input('request_id'))
            : null;
        $reservedStatusId = $requestContext?->project?->is_rfq ? Setting::rfqReservedStatusId() : null;

        $rules = [
            'assigned_user' => 'numeric|nullable|required_without_all:assigned_asset,assigned_location',
            'assigned_asset' => 'numeric|nullable|required_without_all:assigned_user,assigned_location',
            'assigned_location' => 'numeric|nullable|required_without_all:assigned_user,assigned_asset',
            'status_id'             => Rule::exists('status_labels', 'id')->where(function ($query) use ($reservedStatusId) {
                $query->where(function ($query) use ($reservedStatusId) {
                    $query->where('deployable', 1);
                    if ($reservedStatusId) {
                        $query->orWhere('id', $reservedStatusId);
                    }
                });
            }),
            'checkout_to_type'      => 'required|in:asset,location,user',
            'checkout_at' => [
                'nullable',
                'date',
            ],
            'expected_checkin' => [
                'nullable',
                'date'
            ],
            'project_id' => [
                'nullable',
                'integer',
                'exists:projects,id,deleted_at,NULL',
            ],
            'discipline_id' => [
                'nullable',
                'integer',
                'exists:disciplines,id,deleted_at,NULL',
            ],
            ];

            if($settings->require_checkinout_notes) {
                $rules['note'] = 'required|string';
            }

        return $rules;
    }
}
