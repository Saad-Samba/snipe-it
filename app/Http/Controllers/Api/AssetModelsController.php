<?php

namespace App\Http\Controllers\Api;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAssetModelRequest;
use App\Http\Transformers\AssetModelsTransformer;
use App\Http\Transformers\AssetsTransformer;
use App\Http\Transformers\SelectlistTransformer;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\CustomField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * This class controls all actions related to asset models for
 * the Snipe-IT Asset Management application.
 *
 * @version    v4.0
 * @author [A. Gianotto] [<snipe@snipe.net>]
 */
class AssetModelsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     */
    public function index(Request $request) : JsonResponse | array
    {
        $this->authorize('view', AssetModel::class);
        $allowed_columns =
            [
                'id',
                'image',
                'name',
                'model_number',
                'min_amt',
                'reference_price',
                'eol',
                'notes',
                'obsolete',
                'created_at',
                'manufacturer',
                'assets_count',
                'assets_assigned_count',
                'assets_archived_count',
                'remaining',
                'category',
                'fieldset',
                'deleted_at',
                'updated_at',
                'require_serial',
                // These are *relationships* so we wouldn't normally include them in this array,
                // since they would normally create a `column not found` error,
                // BUT we account for them in the ordering switch down at the end of this method
                // DO NOT ADD ANYTHING TO THIS LIST WITHOUT CHECKING THE ORDERING SWITCH BELOW!
                'manufacturer',
                'category',
            ];

        $selectedColumns = [
            'models.id',
            'models.image',
            'models.name',
            'models.model_number',
            'models.min_amt',
            'models.reference_price',
            'models.eol',
            'models.created_by',
            'models.notes',
            'models.obsolete',
            'models.created_at',
            'models.category_id',
            'models.manufacturer_id',
            'models.depreciation_id',
            'models.fieldset_id',
            'models.deleted_at',
            'models.updated_at',
            'models.require_serial',
        ];

        $assetmodels = AssetModel::select($selectedColumns)
            ->with('category.fieldset.fields', 'depreciation', 'manufacturer', 'fieldset.fields', 'adminuser')
            ->with(['requests' => function ($query) {
                $query->where('user_id', auth()->id())
                    ->whereNull('canceled_at');
            }])
            ->withCount('assets as assets_count')
            ->withCount('availableAssets as remaining')
            ->withCount('assignedAssets as assets_assigned_count')
            ->withCount('archivedAssets as assets_archived_count');

        $assetmodels->managedBy(auth()->user());

        $filter = [];

        if ($request->filled('filter')) {
            $filter = json_decode($request->input('filter'), true);

            $filter = array_filter($filter, function ($key) use ($allowed_columns) {
                return in_array($key, $allowed_columns);
            }, ARRAY_FILTER_USE_KEY);

        }

        if ((! is_null($filter)) && (count($filter)) > 0) {
            $assetmodels->ByFilter($filter);
        }


        if ($request->input('status')=='deleted') {
            $assetmodels->onlyTrashed();
        }

        if ($request->filled('name')) {
            $assetmodels = $assetmodels->where('models.name', '=', $request->input('name'));
        }

        if ($request->filled('model_number')) {
            $assetmodels = $assetmodels->where('models.model_number', '=', $request->input('model_number'));
        }

        if ($request->filled('notes')) {
            $assetmodels = $assetmodels->where('models.notes', '=', $request->input('notes'));
        }

        if ($request->filled('category_id')) {
            $assetmodels = $assetmodels->where('models.category_id', '=', $request->input('category_id'));
        }

        if ($request->boolean('available_models')) {
            $assetmodels = $assetmodels->whereHas('availableAssets');
        }

        if ($request->filled('obsolete')) {
            $assetmodels = $assetmodels->where('models.obsolete', '=', filter_var($request->input('obsolete'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('depreciation_id')) {
            $assetmodels = $assetmodels->where('models.depreciation_id', '=', $request->input('depreciation_id'));
        }

        $this->applySpecificationFilters($assetmodels, $request);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $category = $request->filled('category_id')
                ? Category::with('fieldset.fields')->find($request->input('category_id'))
                : null;
            $specificationFieldIds = $category?->fieldset?->fields
                ->filter(fn (CustomField $field) => ! $field->is_unique && ! $field->field_encrypted)
                ->pluck('id')->all() ?? [];

            $assetmodels->where(function (Builder $query) use ($search, $specificationFieldIds): void {
                $query->TextSearch($search);

                if ($specificationFieldIds) {
                    $escapedSearch = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                    $query->orWhereHas('defaultValues', function (Builder $fieldQuery) use ($specificationFieldIds, $escapedSearch): void {
                        $fieldQuery->whereIn('custom_fields.id', $specificationFieldIds)
                            ->whereRaw("models_custom_fields.default_value LIKE ? ESCAPE '!'", ['%'.$escapedSearch.'%']);
                    });
                }
            });
        }

        // Make sure the offset and limit are actually integers and do not exceed system limits
        $offset = ($request->input('offset') > $assetmodels->count()) ? $assetmodels->count() : abs($request->input('offset'));
        $limit = app('api_limit_value');

        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $sort = in_array($request->input('sort'), $allowed_columns) ? $request->input('sort') : 'models.created_at';

        switch ($request->input('sort')) {
            case 'manufacturer':
                $assetmodels->OrderManufacturer($order);
                break;
            case 'category':
                $assetmodels->OrderCategory($order);
                break;
            case 'fieldset':
                $assetmodels->OrderFieldset($order);
                break;
            case 'created_by':
                $assetmodels->OrderByCreatedByName($order);
                break;
            default:
                $assetmodels->orderBy($sort, $order);
                break;
        }

        $total = $assetmodels->count();
        $assetmodels = $assetmodels->skip($offset)->take($limit)->get();

        return (new AssetModelsTransformer)->transformAssetModels($assetmodels, $total);
    }

    /**
     * Apply category-owned specification filters to the server-side models table.
     */
    private function applySpecificationFilters(Builder $assetmodels, Request $request): void
    {
        if (! $request->exists('specification_filters')) {
            return;
        }

        $filters = $request->input('specification_filters');
        if (is_string($filters)) {
            $filters = json_decode($filters, true);
        }

        $validatedFilters = Validator::make(['specification_filters' => $filters], [
            'specification_filters' => ['required', 'array', 'max:10'],
            'specification_filters.*.field_id' => ['required', 'integer', 'min:1'],
            'specification_filters.*.operator' => ['required', Rule::in([':', '=', '>=', '<='])],
            'specification_filters.*.value' => ['required', 'string', 'max:255'],
        ])->validate()['specification_filters'];

        if (count($validatedFilters) === 0) {
            return;
        }

        if (! $request->filled('category_id') || ! filter_var($request->input('category_id'), FILTER_VALIDATE_INT)) {
            throw ValidationException::withMessages([
                'specification_filters' => ['Specification filters require an asset category.'],
            ]);
        }

        $category = Category::query()
            ->where('category_type', 'asset')
            ->find((int) $request->input('category_id'));

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => ['The selected asset category is invalid.'],
            ]);
        }

        $this->authorize('view', $category);
        $category->loadMissing('fieldset.fields');

        $supportedFields = $category->fieldset?->fields
            ->filter(fn (CustomField $field) => ! $field->is_unique && ! $field->field_encrypted)
            ->keyBy('id') ?? collect();

        foreach ($validatedFilters as $filter) {
            $field = $supportedFields->get((int) $filter['field_id']);
            if (! $field) {
                throw ValidationException::withMessages([
                    'specification_filters' => ['Each field must be a supported specification for the selected category.'],
                ]);
            }

            $isCheckbox = $field->element === 'checkbox';
            $isNumeric = ! $isCheckbox && strtolower((string) $field->format) === 'numeric';
            $isEnumerated = in_array($field->element, ['listbox', 'checkbox', 'radio'], true);
            $allowedOperators = $isNumeric ? ['=', '>=', '<='] : [':', '='];
            if (! in_array($filter['operator'], $allowedOperators, true) || ($isNumeric && ! is_numeric($filter['value']))) {
                throw ValidationException::withMessages([
                    'specification_filters' => ['The operator and value must be valid for the selected specification.'],
                ]);
            }

            $fieldId = (int) $field->id;
            $operator = $filter['operator'];
            $value = $filter['value'];

            $assetmodels->whereHas('defaultValues', function (Builder $fieldQuery) use ($fieldId, $operator, $value, $isNumeric, $isCheckbox, $isEnumerated): void {
                $fieldQuery->where('custom_fields.id', $fieldId);

                if ($isNumeric) {
                    $fieldQuery->whereRaw(
                        'CAST(models_custom_fields.default_value AS DECIMAL(20, 6)) '.$operator.' ?',
                        [(float) $value]
                    );
                } elseif ($operator === ':' && ! $isEnumerated) {
                    $fieldQuery->where('models_custom_fields.default_value', 'LIKE', '%'.$value.'%');
                } elseif ($isCheckbox) {
                    // Model checkbox selections are stored as "value, value". Match a
                    // complete selection, not a substring or the entire combined value.
                    $escapedValue = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
                    $fieldQuery->where(function (Builder $checkboxQuery) use ($value, $escapedValue): void {
                        $checkboxQuery->where('models_custom_fields.default_value', '=', $value)
                            ->orWhereRaw("models_custom_fields.default_value LIKE ? ESCAPE '!'", [$escapedValue.', %'])
                            ->orWhereRaw("models_custom_fields.default_value LIKE ? ESCAPE '!'", ['%, '.$escapedValue])
                            ->orWhereRaw("models_custom_fields.default_value LIKE ? ESCAPE '!'", ['%, '.$escapedValue.', %']);
                    });
                } else {
                    $fieldQuery->where('models_custom_fields.default_value', '=', $value);
                }
            });
        }
    }


    /**
     * Store a newly created resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     * @param  \App\Http\Requests\StoreAssetModelRequest  $request
     */
    public function store(StoreAssetModelRequest $request) : JsonResponse
    {
        $this->authorize('create', AssetModel::class);
        $assetmodel = new AssetModel;
        $assetmodel->fill($this->modelAttributes($request));
        $assetmodel = $request->handleImages($assetmodel);

        if ($assetmodel->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', (new AssetModelsTransformer)->transformAssetModel($assetmodel), trans('admin/models/message.create.success')));
        }
        return response()->json(Helper::formatStandardApiResponse('error', null, $assetmodel->getErrors()));


    }

    /**
     * Display the specified resource.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     * @param  int  $id
     */
    public function show($id) :  array
    {
        $assetmodel = AssetModel::withCount('assets as assets_count')->findOrFail($id);
        $this->authorize('view', $assetmodel);

        return (new AssetModelsTransformer)->transformAssetModel($assetmodel);
    }

    /**
     * Display the specified resource's assets
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     * @param  int  $id
     */
    public function assets($id) : array
    {
        $assetmodel = AssetModel::findOrFail($id);
        $this->authorize('view', $assetmodel);
        $assets = Asset::where('model_id', '=', $id)->get();

        return (new AssetsTransformer)->transformAssets($assets, $assets->count());
    }


    /**
     * Update the specified resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     * @param  \App\Http\Requests\ImageUploadRequest  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(StoreAssetModelRequest $request, $id) : JsonResponse
    {
        $assetmodel = AssetModel::findOrFail($id);
        $this->authorize('update', $assetmodel);
        $assetmodel->fill($this->modelAttributes($request));
        $assetmodel = $request->handleImages($assetmodel);

        /**
         * Allow custom_fieldset_id to override and populate fieldset_id.
         * This is stupid, but required for legacy API support.
         *
         * I have no idea why we manually overrode that field name
         * in previous versions. I assume there was a good reason for
         * it, but I'll be damned if I can think of one. - snipe
         */
        if (config('leams.model_fieldset_overrides') && $request->filled('custom_fieldset_id')) {
            $assetmodel->fieldset_id = $request->get('custom_fieldset_id');
        }


        if ($assetmodel->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', (new AssetModelsTransformer)->transformAssetModel($assetmodel), trans('admin/models/message.update.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $assetmodel->getErrors()));
    }

    /**
     * Replace the model-owned catalogue specifications for the model's effective fieldset.
     */
    public function replaceSpecs(Request $request, AssetModel $model) : JsonResponse
    {
        $this->authorize('update', $model);

        $specs = $request->validate([
            'specs' => ['present', 'array'],
        ])['specs'];

        $fieldsetFields = $model->fieldset?->fields
            ->filter(fn (CustomField $field) => $model->ownsSpecification($field))
            ->keyBy('id') ?? collect();
        $unsupportedFieldIds = collect(array_keys($specs))
            ->map(fn ($fieldId) => (int) $fieldId)
            ->reject(fn (int $fieldId) => $fieldsetFields->has($fieldId))
            ->values();

        if ($unsupportedFieldIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'specs' => ['Each specification must belong to the model category fieldset and support model-owned values.'],
            ]);
        }

        $data = [];
        foreach ($specs as $fieldId => $value) {
            $field = $fieldsetFields->get((int) $fieldId);
            $data[$field->db_column] = $value;
        }

        $rules = collect($model->fieldset?->validation_rules() ?? [])
            ->only($fieldsetFields->pluck('db_column'))
            ->map(function ($validation) {
                $requiredIndex = array_search('required', $validation, true);
                if ($requiredIndex !== false) {
                    $validation[$requiredIndex] = 'nullable';
                }

                return $validation;
            })
            ->all();
        Validator::make($data, $rules)->validate();

        $values = [];
        foreach ($specs as $fieldId => $value) {
            $value = is_array($value) ? implode(', ', $value) : $value;
            if (filled($value)) {
                $values[(int) $fieldId] = ['default_value' => $value];
            }
        }

        DB::transaction(function () use ($model, $fieldsetFields, $values) {
            $model->defaultValues()->detach($fieldsetFields->keys()->all());
            $model->defaultValues()->syncWithoutDetaching($values);
        });

        $model->load('category.fieldset.fields');

        return response()->json(Helper::formatStandardApiResponse(
            'success',
            (new AssetModelsTransformer)->transformAssetModel($model),
            'Model specifications updated successfully.'
        ));
    }

    private function modelAttributes(StoreAssetModelRequest $request): array
    {
        if (config('leams.model_fieldset_overrides')) {
            return $request->except('require_serial');
        }

        return $request->except([
            'fieldset_id',
            'custom_fieldset_id',
            'add_default_values',
            'default_values',
            'require_serial',
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     * @param  int  $id
     */
    public function destroy($id) : JsonResponse
    {
        $assetmodel = AssetModel::findOrFail($id);
        $this->authorize('delete', $assetmodel);

        if ($assetmodel->assets()->count() > 0) {
            return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/models/message.assoc_users')));
        }

        if ($assetmodel->image) {
            try {
                Storage::disk('public')->delete('assetmodels/'.$assetmodel->image);
            } catch (\Exception $e) {
                Log::info($e);
            }
        }

        $assetmodel->delete();

        return response()->json(Helper::formatStandardApiResponse('success', null, trans('admin/models/message.delete.success')));
    }

    /**
     * Gets a paginated collection for the select2 menus
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0.16]
     * @see \App\Http\Transformers\SelectlistTransformer
     */
    public function selectlist(Request $request) : array
    {

        $this->authorize('view.selectlists');
        $assetmodels = AssetModel::select([
            'models.id',
            'models.name',
            'models.image',
            'models.model_number',
            'models.manufacturer_id',
            'models.category_id',
            'models.require_serial',
        ])->with('manufacturer', 'category');

        // Asset registrars need to select existing models even when they do not
        // manage the models' categories. Keep the ownership filter for other users.
        if (! auth()->user()->can('create', Asset::class)) {
            $assetmodels->managedBy(auth()->user());
        }

        $settings = \App\Models\Setting::getSettings();

        if ($request->filled('search')) {
            $assetmodels = $assetmodels->SearchByManufacturerOrCat($request->input('search'));
        }

        $assetmodels = $assetmodels->OrderCategory('ASC')->OrderManufacturer('ASC')->orderby('models.name', 'asc')->orderby('models.model_number', 'asc')->paginate(50);

        foreach ($assetmodels as $assetmodel) {
            $assetmodel->use_text = '';

            if ($settings->modellistCheckedValue('category')) {
                $assetmodel->use_text .= (($assetmodel->category) ? $assetmodel->category->name.' - ' : '');
            }

            if ($settings->modellistCheckedValue('manufacturer')) {
                $assetmodel->use_text .= (($assetmodel->manufacturer) ? $assetmodel->manufacturer->name.' ' : '');
            }

            $assetmodel->use_text .= $assetmodel->name;


            $assetmodel->use_image = ($settings->modellistCheckedValue('image') && ($assetmodel->image)) ? Storage::disk('public')->url('models/'.e($assetmodel->image)) : null;
        }

        $results = (new SelectlistTransformer)->transformSelectlist($assetmodels);
        $modelsById = $assetmodels->getCollection()->keyBy('id');

        foreach ($results['results'] as $index => $result) {
            $results['results'][$index]['require_serial'] = (bool) $modelsById[$result['id']]->require_serial;
        }

        return $results;
    }
}
