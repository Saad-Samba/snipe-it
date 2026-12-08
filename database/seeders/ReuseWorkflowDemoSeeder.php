<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Discipline;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Project;
use App\Models\RegionalAssetCoordinatorAssignment;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ReuseWorkflowDemoSeeder extends Seeder
{
    private const PASSWORD = 'password';

    private const LEGACY_PREPARED_SUBMISSION_BATCH_ID = '00000000-0000-4000-8000-000000000001';

    private const ASSET_TAGS = [
        'DEMO-RF-VN-001',
        'DEMO-RF-VN-002',
        'DEMO-RF-VN-003',
        'DEMO-RF-VN-004',
        'DEMO-RF-VN-005',
        'DEMO-RF-VN-006',
        'DEMO-RF-PCAN-001',
        'DEMO-RF-SCOPE-001',
        'DEMO-RF-SCOPE-002',
        'DEMO-RF-KEYSCOPE-001',
        'DEMO-RF-JLINK-001',
        'DEMO-RF-TRACE32-001',
        'DEMO-RF-PSU-001',
        'DEMO-RF-PSU-002',
        'DEMO-RF-EAPSU-001',
    ];

    public function run(): void
    {
        $users = $this->seedUsers();
        $admin = $users['admin'];

        $statuses = $this->seedStatuses($admin);
        $this->seedSettings($statuses['reserved']);

        $companies = $this->seedCompanies($admin);
        $locations = $this->seedLocations($companies, $admin);
        $disciplines = $this->seedDisciplines($admin);

        $this->assignUserScopes($users, $companies, $locations);

        $fieldsets = $this->seedFieldsets($admin);
        $categories = $this->seedCategories($users, $fieldsets, $admin);
        $manufacturers = $this->seedManufacturers();
        $models = $this->seedModels($categories, $manufacturers, $admin);
        $this->seedDemoSpecifications($models);
        $this->seedDemoModelImages($models);

        $projects = $this->seedProjects($users['epl']);
        $this->seedRacAssignments($users, $companies, $disciplines, $admin);
        $this->seedAssets(
            $users,
            $companies,
            $locations,
            $disciplines,
            $statuses,
            $models,
            $projects,
            $admin
        );
        $this->removeLegacyPreparedWorkflowSubmission();
        $this->assertDemoAssetsExist();
        $this->assertAfmCategoryCoverage($categories);

        $this->printManifest();
    }

    private function seedUsers(): array
    {
        $admin = $this->upsertUser(
            username: 'demo-GSA',
            firstName: 'Demo',
            lastName: 'GSA',
            email: 'demo-gsa@example.com',
            permissions: ['superuser' => '1'],
            createdBy: null,
            legacyUsername: 'demo-reuse-admin'
        );

        $users = [
            'admin' => $admin,
            'epl' => $this->upsertUser(
                'demo-REQUESTER',
                'Demo',
                'Requester',
                'demo-epl@example.com',
                [
                    'models.request' => '1',
                    'models.request.all_companies' => '1',
                ],
                $admin->id,
                'demo-EPL',
                'demo-EPM'
            ),
            'afm_network' => $this->upsertUser(
                'demo-AFM-COMMUNICATION',
                'Demo',
                'AFM Communication',
                'demo-afm-communication@example.com',
                $this->afmPermissionOverrides(),
                $admin->id,
                'demo-reuse-afm-network'
            ),
            'afm_lab' => $this->upsertUser(
                'demo-AFM-LAB',
                'Demo',
                'AFM Lab',
                'demo-afm-lab@example.com',
                $this->afmPermissionOverrides(),
                $admin->id,
                'demo-reuse-afm-lab'
            ),
            'rac_valls_software' => $this->upsertUser(
                'demo-RAC-VALLS-SOFTWARE',
                'Demo',
                'RAC Valls SOFTWARE',
                'demo-rac-valls-software@example.com',
                $this->racPermissions(),
                $admin->id,
                'demo-RAC-VALLS'
            ),
            'rac_valls_hardware' => $this->upsertUser(
                'demo-RAC-VALLS-HARDWARE',
                'Demo',
                'RAC Valls HARDWARE',
                'demo-rac-valls-hardware@example.com',
                $this->racPermissions(),
                $admin->id
            ),
            'rac_rabat_hardware' => $this->upsertUser(
                'demo-RAC-RABAT-HARDWARE',
                'Demo',
                'RAC Rabat HARDWARE',
                'demo-rac-rabat-hardware@example.com',
                $this->racPermissions(),
                $admin->id,
                'demo-RAC-RABAT'
            ),
            'rac_rabat_systems' => $this->upsertUser(
                'demo-RAC-RABAT-SYSTEMS',
                'Demo',
                'RAC Rabat SYSTEMS',
                'demo-rac-rabat-systems@example.com',
                $this->racPermissions(),
                $admin->id
            ),
            'rac_rabat_software' => $this->upsertUser(
                'demo-RAC-RABAT-SOFTWARE',
                'Demo',
                'RAC Rabat SOFTWARE',
                'demo-rac-rabat-software@example.com',
                $this->racPermissions(),
                $admin->id
            ),
            'engineer' => $this->upsertUser(
                'demo-REQUESTOR',
                'Demo',
                'Requestor',
                'demo-requestor@example.com',
                ['assets.view.requestable' => '1'],
                $admin->id,
                'demo-reuse-engineer'
            ),
        ];

        // Reused demo accounts may retain group grants beyond the RAC role.
        foreach (['rac_valls_software', 'rac_valls_hardware', 'rac_rabat_hardware', 'rac_rabat_systems', 'rac_rabat_software'] as $racKey) {
            $users[$racKey]->groups()->sync([]);
        }

        return $users;
    }

    private function upsertUser(
        string $username,
        string $firstName,
        string $lastName,
        string $email,
        array $permissions,
        ?int $createdBy,
        ?string $legacyUsername = null,
        ?string $olderLegacyUsername = null
    ): User {
        $user = User::withoutGlobalScopes()->where('username', $username)->first()
            ?? ($legacyUsername
                ? User::withoutGlobalScopes()->where('username', $legacyUsername)->first()
                : null)
            ?? ($olderLegacyUsername
                ? User::withoutGlobalScopes()->where('username', $olderLegacyUsername)->first()
                : null)
            ?? new User();

        $user->forceFill([
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'display_name' => $username,
            'email' => $email,
            'activated' => 1,
            'company_id' => null,
            'location_id' => null,
            'locale' => 'en-US',
            'permissions' => json_encode($permissions),
            'password' => Hash::make(self::PASSWORD),
            'notes' => 'Isolated environment account created by ReuseWorkflowDemoSeeder.',
            'created_by' => $createdBy,
        ]);

        if (! $user->save()) {
            throw new \RuntimeException(sprintf(
                'Unable to seed demo user %s: %s',
                $username,
                implode('; ', $user->getErrors()->all())
            ));
        }

        return $user;
    }

    private function racPermissions(): array
    {
        return [
            'assets.view' => '1',
            'assets.edit' => '1',
            'assets.checkin' => '1',
            'assets.checkout' => '1',
            'assets.audit' => '1',
            'models.view' => '1',
            'locations.view' => '1',
        ];
    }

    private function afmPermissionOverrides(): array
    {
        // Category-manager assignment derives the least-privilege AFM
        // permission set. Keep explicit denials for sensitive capabilities
        // that are deliberately outside the role.
        return [
            'users.view' => '-1',
            'depreciations.view' => '-1',
            'depreciations.create' => '-1',
            'depreciations.edit' => '-1',
        ];
    }

    private function seedStatuses(User $admin): array
    {
        return [
            'ready' => $this->upsertStatus('Ready to Deploy', true, false, false, $admin),
            'transfer' => $this->upsertStatus('In Transfer', false, true, false, $admin),
            'reserved' => $this->upsertStatus('Reserved for RFQ', false, true, false, $admin),
            'archived' => $this->upsertStatus('Archived', false, false, true, $admin),
            'repair' => $this->upsertStatus('Out for Repair', false, false, false, $admin),
        ];
    }

    private function upsertStatus(
        string $name,
        bool $deployable,
        bool $pending,
        bool $archived,
        User $admin
    ): Statuslabel {
        return Statuslabel::withoutGlobalScopes()->updateOrCreate(
            ['name' => $name],
            [
                'deployable' => $deployable,
                'pending' => $pending,
                'archived' => $archived,
                'default_label' => $name === 'Ready to Deploy',
                'created_by' => $admin->id,
                'notes' => 'Status prepared for the reuse-first demo.',
            ]
        );
    }

    private function seedSettings(Statuslabel $reservedStatus): void
    {
        $settings = Setting::query()->firstOrNew();
        $settings->forceFill([
            'site_name' => 'LEAMS',
            'per_page' => 25,
            'auto_increment_assets' => 0,
            'alert_email' => 'demo-gsa@example.com',
            'alerts_enabled' => 1,
            'brand' => 2,
            'locale' => 'en-US',
            'default_currency' => 'EUR',
            'full_multiple_companies_support' => 1,
            'scope_locations_fmcs' => 1,
            'rfq_reserved_statuslabel_id' => $reservedStatus->id,
        ]);
        $settings->save();
        Setting::$_cache = $settings->fresh();
    }

    private function seedCompanies(User $admin): array
    {
        return [
            'rabat' => $this->upsertCompany('Rabat', $admin, 'LEAR Electronics Rabat'),
            'valls' => $this->upsertCompany('Valls', $admin, 'LEAR Electronics Casablanca'),
            'pune' => $this->upsertCompany('Pune', $admin, 'LEAR Electronics Tangier'),
        ];
    }

    private function upsertCompany(string $name, User $admin, ?string $legacyName = null): Company
    {
        $company = Company::withoutGlobalScopes()->where('name', $name)->first()
            ?? ($legacyName ? Company::withoutGlobalScopes()->where('name', $legacyName)->first() : null)
            ?? new Company();

        $company->forceFill([
            'name' => $name,
            'created_by' => $admin->id,
        ])->save();

        return $company;
    }

    private function seedLocations(array $companies, User $admin): array
    {
        return [
            'valls' => $this->upsertLocation(
                'Valls Electronics Reuse Store',
                'Valls',
                $companies['valls'],
                $admin,
                'Casablanca Electronics Reuse Store'
            ),
            'rabat' => $this->upsertLocation(
                'Rabat Electronics Lab',
                'Rabat',
                $companies['rabat'],
                $admin
            ),
            'pune' => $this->upsertLocation(
                'Pune Validation Store',
                'Pune',
                $companies['pune'],
                $admin,
                'Tangier Validation Store'
            ),
        ];
    }

    private function upsertLocation(
        string $name,
        string $city,
        Company $company,
        User $admin,
        ?string $legacyName = null
    ): Location
    {
        $location = Location::withoutGlobalScopes()->where('name', $name)->first()
            ?? ($legacyName ? Location::withoutGlobalScopes()->where('name', $legacyName)->first() : null)
            ?? new Location();

        $location->forceFill([
            'name' => $name,
            'city' => $city,
            'country' => $city === 'Pune' ? 'India' : ($city === 'Valls' ? 'Spain' : 'Morocco'),
            'company_id' => $company->id,
            'created_by' => $admin->id,
            'notes' => 'Location prepared for the reuse-first demo.',
        ])->save();

        return $location;
    }

    private function seedDisciplines(User $admin): array
    {
        return [
            'validation' => $this->upsertDiscipline('HARDWARE', 'Electronics Validation', $admin),
            'embedded' => $this->upsertDiscipline('SOFTWARE', 'Embedded Systems', $admin),
            'power' => $this->upsertDiscipline('SYSTEMS', 'Power Electronics', $admin),
        ];
    }

    private function upsertDiscipline(string $name, string $legacyName, User $admin): Discipline
    {
        $discipline = Discipline::withoutGlobalScopes()->where('name', $name)->first()
            ?? Discipline::withoutGlobalScopes()->where('name', $legacyName)->first()
            ?? new Discipline();

        $discipline->forceFill([
            'name' => $name,
            'notes' => 'Engineering discipline prepared for the reuse-first demo.',
            'created_by' => $admin->id,
        ]);

        if (! $discipline->save()) {
            throw new \RuntimeException(sprintf(
                'Unable to seed demo discipline %s: %s',
                $name,
                implode('; ', $discipline->getErrors()->all())
            ));
        }

        return $discipline;
    }

    private function assignUserScopes(array $users, array $companies, array $locations): void
    {
        $scopes = [
            'epl' => ['rabat', 'rabat'],
            'rac_valls_software' => ['valls', 'valls'],
            'rac_valls_hardware' => ['valls', 'valls'],
            'rac_rabat_hardware' => ['rabat', 'rabat'],
            'rac_rabat_systems' => ['rabat', 'rabat'],
            'rac_rabat_software' => ['rabat', 'rabat'],
            'engineer' => ['rabat', 'rabat'],
        ];

        foreach ($scopes as $userKey => [$companyKey, $locationKey]) {
            $users[$userKey]->forceFill([
                'company_id' => $companies[$companyKey]->id,
                'location_id' => $locations[$locationKey]->id,
            ])->save();
        }
    }

    private function seedFieldsets(User $admin): array
    {
        $fieldsets = [];
        foreach ([
            'network' => ['Demo Communication Interfaces', ['Bus protocols', 'Bus channels', 'Host interface']],
            'measurement' => ['Demo Oscilloscopes', ['Analog bandwidth', 'Analog channels', 'Maximum sample rate']],
            'embedded' => ['Demo Embedded Debugging', ['Device type', 'Host interface', 'Target interface']],
            'power' => ['Demo DC Power Supplies', ['Maximum output voltage (V)', 'Maximum output current (A)', 'Maximum output power (W)']],
        ] as $key => [$name, $fields]) {
            $fieldset = CustomFieldset::updateOrCreate(['name' => $name], ['created_by' => $admin->id]);
            $fieldset->fields()->sync($this->fieldPivotIds($fields, $admin));
            $fieldsets[$key] = $fieldset;
        }

        return $fieldsets;
    }

    private function fieldPivotIds(array $names, User $admin): array
    {
        $pivots = [];
        foreach ($names as $index => $name) {
            $numericPowerField = in_array($name, ['Maximum output voltage (V)', 'Maximum output current (A)', 'Maximum output power (W)'], true);
            $field = CustomField::updateOrCreate(
                ['name' => $name],
                [
                    'element' => 'text',
                    'format' => $numericPowerField ? 'NUMERIC' : '',
                    'help_text' => $numericPowerField
                        ? 'Maximum individual rating; voltage and current maxima may apply to different outputs and cannot necessarily be achieved simultaneously.'
                        : 'Governed technical attribute for the reuse workflow demo.',
                    'show_in_requestable_list' => true,
                    'created_by' => $admin->id,
                ]
            );
            $pivots[$field->id] = ['order' => $index + 1, 'required' => false];
        }

        return $pivots;
    }

    private function seedCategories(array $users, array $fieldsets, User $admin): array
    {
        return [
            'network' => $this->upsertCategory(
                'Communication',
                $users['afm_network'],
                $fieldsets['network'],
                $admin
            ),
            'lab' => $this->upsertCategory(
                'Test and Measurement Equipment',
                $users['afm_lab'],
                $fieldsets['measurement'],
                $admin
            ),
            'embedded' => $this->upsertCategory(
                'Embedded Development Tools',
                $users['afm_network'],
                $fieldsets['embedded'],
                $admin
            ),
            'power' => $this->upsertCategory(
                'Power Electronics Lab Equipment',
                $users['afm_lab'],
                $fieldsets['power'],
                $admin
            ),
        ];
    }

    private function seedDemoSpecifications(array $models): void
    {
        // Base model specifications; installed options and hardware revisions may vary.
        // Sources: vector.com/en/product/vn1600/ and peak-system.com/products/hardware/external-pc-interfaces/pcan-usb-fd/
        // tek.com/en/datasheet/mixed-domain-oscilloscopes and keysight.com/us/en/product/DSOX1204G/
        // kb.segger.com/J-Link_PRO and lauterbach.com/products/LA-3500
        // go.keysight.com/us/en/assets/7018-05629/data-sheets/5992-2124.pdf and EA PS 9080-60 datasheets.
        foreach ([
            'network_interface' => ['Bus protocols' => 'CAN, CAN FD, LIN (configuration dependent)', 'Bus channels' => 'Up to 4', 'Host interface' => 'USB'],
            'pcan_interface' => ['Bus protocols' => 'CAN, CAN FD', 'Bus channels' => '1', 'Host interface' => 'USB-A'],
            'oscilloscope' => ['Analog bandwidth' => '200 MHz', 'Analog channels' => '4', 'Maximum sample rate' => '2.5 GS/s'],
            'keysight_scope' => ['Analog bandwidth' => '70 MHz (base; upgradable)', 'Analog channels' => '4', 'Maximum sample rate' => '2 GSa/s (interleaved)'],
            'debug_probe' => ['Device type' => 'Debug probe', 'Host interface' => 'USB, Ethernet', 'Target interface' => 'JTAG, SWD'],
            'trace32_probe' => ['Device type' => 'PowerDebug base module', 'Host interface' => 'USB 3.x', 'Target interface' => 'Requires compatible TRACE32 debug probe'],
            'power_supply' => ['Maximum output voltage (V)' => '25', 'Maximum output current (A)' => '10', 'Maximum output power (W)' => '160'],
            'ea_power_supply' => ['Maximum output voltage (V)' => '80', 'Maximum output current (A)' => '60', 'Maximum output power (W)' => '1500'],
        ] as $modelKey => $values) {
            $fields = $models[$modelKey]->fieldset?->fields ?? collect();
            foreach ($values as $name => $value) {
                $field = $fields->firstWhere('name', $name);
                if (! $field) {
                    throw new \RuntimeException('Missing demo specification field: '.$name);
                }
                $models[$modelKey]->defaultValues()->syncWithoutDetaching([
                    $field->id => ['default_value' => $value],
                ]);
            }
        }
    }

    private function seedDemoModelImages(array $models): void
    {
        // These are illustrative category images, not photographs of the actual models.
        foreach ([
            'communication' => ['network_interface', 'pcan_interface'],
            'oscilloscope' => ['oscilloscope', 'keysight_scope'],
            'debugging' => ['debug_probe', 'trace32_probe'],
            'power-supply' => ['power_supply', 'ea_power_supply'],
        ] as $image => $modelKeys) {
            $source = database_path('seeders/demo-model-images/'.$image.'.png');
            $contents = file_get_contents($source);
            $filename = 'demo-'.$image.'.png';
            if ($contents === false || ! Storage::disk('public')->put(app('models_upload_path').$filename, $contents)) {
                throw new \RuntimeException('Unable to install demo model image: '.$image);
            }

            foreach ($modelKeys as $modelKey) {
                $models[$modelKey]->forceFill(['image' => $filename])->save();
            }
        }
    }

    private function upsertCategory(
        string $name,
        User $manager,
        ?CustomFieldset $fieldset,
        User $admin
    ): Category {
        return Category::withoutGlobalScopes()->updateOrCreate(
            ['name' => $name, 'category_type' => 'asset'],
            [
                'manager_id' => $manager->id,
                'fieldset_id' => $fieldset?->id,
                'checkin_email' => 0,
                'require_acceptance' => 0,
                'use_default_eula' => 0,
                'created_by' => $admin->id,
                'notes' => 'LEAR Electronics asset family prepared for the reuse-first demo.',
            ]
        );
    }

    private function seedManufacturers(): array
    {
        return [
            'vector' => Manufacturer::updateOrCreate(['name' => 'Vector Informatik']),
            'tektronix' => Manufacturer::updateOrCreate(['name' => 'Tektronix']),
            'segger' => Manufacturer::updateOrCreate(['name' => 'SEGGER']),
            'keysight' => Manufacturer::updateOrCreate(['name' => 'Keysight Technologies']),
            'peak' => Manufacturer::updateOrCreate(['name' => 'PEAK-System Technik']),
            'lauterbach' => Manufacturer::updateOrCreate(['name' => 'Lauterbach']),
            'ea' => Manufacturer::updateOrCreate(['name' => 'EA Elektro-Automatik']),
        ];
    }

    private function seedModels(array $categories, array $manufacturers, User $admin): array
    {
        return [
            'network_interface' => $this->upsertModel(
                'VN1630A',
                'VN1630A',
                1850.00,
                $categories['network'],
                $manufacturers['vector'],
                $admin
            ),
            'pcan_interface' => $this->upsertModel(
                'PCAN-USB FD',
                'IPEH-004022',
                490.00,
                $categories['network'],
                $manufacturers['peak'],
                $admin
            ),
            'oscilloscope' => $this->upsertModel(
                'MDO3024',
                'MDO3024',
                6900.00,
                $categories['lab'],
                $manufacturers['tektronix'],
                $admin
            ),
            'keysight_scope' => $this->upsertModel(
                'DSOX1204G',
                'DSOX1204G',
                2400.00,
                $categories['lab'],
                $manufacturers['keysight'],
                $admin
            ),
            'debug_probe' => $this->upsertModel(
                'J-Link PRO',
                'J-LINK-PRO',
                1250.00,
                $categories['embedded'],
                $manufacturers['segger'],
                $admin
            ),
            'trace32_probe' => $this->upsertModel(
                'TRACE32',
                'LA-3500',
                4200.00,
                $categories['embedded'],
                $manufacturers['lauterbach'],
                $admin
            ),
            'power_supply' => $this->upsertModel(
                'E36313A',
                'E36313A',
                3100.00,
                $categories['power'],
                $manufacturers['keysight'],
                $admin
            ),
            'ea_power_supply' => $this->upsertModel(
                'PS 9080-60',
                'EA-PS-9080-60',
                3600.00,
                $categories['power'],
                $manufacturers['ea'],
                $admin
            ),
        ];
    }

    private function upsertModel(
        string $name,
        string $modelNumber,
        float $referencePrice,
        Category $category,
        Manufacturer $manufacturer,
        User $admin
    ): AssetModel {
        $model = AssetModel::withoutGlobalScopes()->where('name', $name)->first()
            ?? AssetModel::withoutGlobalScopes()->where('model_number', $modelNumber)->first()
            ?? new AssetModel();

        $model->forceFill([
            'name' => $name,
            'model_number' => $modelNumber,
            'category_id' => $category->id,
            'manufacturer_id' => $manufacturer->id,
            'reference_price' => $referencePrice,
            'require_serial' => 1,
            'obsolete' => 0,
            'fieldset_id' => null,
            'created_by' => $admin->id,
            'notes' => 'Model prepared for the LEAR Electronics reuse-first demo.',
        ]);

        $model->save();

        return $model;
    }

    private function seedProjects(User $epl): array
    {
        $live = $this->upsertProject('DEMO - BCM', 'BCM', 'Primary live request project for the reuse-first demonstration.', $epl);
        $secondary = $this->upsertProject('DEMO - C1A', 'C1A', 'Secondary project for filters and follow-up demonstrations.', $epl);
        $bdu = $this->upsertProject('DEMO - BDU', 'DEMO - BDU', 'Active project for the due-back demonstration.', $epl, false);
        $vcu = $this->upsertProject('DEMO - VCU1', 'DEMO - VCU1', 'Active project for the in-use demonstration.', $epl, false);

        Project::withoutGlobalScopes()
            ->where('name', 'DEMO - Cross-Site Debug Bench Transfer')
            ->delete();

        return compact('live', 'secondary', 'bdu', 'vcu');
    }

    private function upsertProject(string $name, string $legacyName, string $notes, User $creator, bool $isRfq = true): Project
    {
        $project = Project::withoutGlobalScopes()->where('name', $name)->first()
            ?? Project::withoutGlobalScopes()->where('name', $legacyName)->first()
            ?? new Project();

        $project->forceFill([
            'name' => $name,
            'notes' => $notes,
            'created_by' => $creator->id,
            'is_rfq' => $isRfq,
            'rfq_needed_by_date' => $isRfq ? now()->addDays(30)->toDateString() : null,
        ])->save();

        return $project;
    }

    private function seedRacAssignments(array $users, array $companies, array $disciplines, User $admin): void
    {
        $assignments = [
            [$users['rac_valls_hardware'], $companies['valls'], $disciplines['validation']],
            [$users['rac_valls_software'], $companies['valls'], $disciplines['embedded']],
            [$users['rac_rabat_hardware'], $companies['rabat'], $disciplines['validation']],
            [$users['rac_rabat_systems'], $companies['rabat'], $disciplines['power']],
            [$users['rac_rabat_software'], $companies['rabat'], $disciplines['embedded']],
        ];

        foreach ($assignments as [$coordinator, $company, $discipline]) {
            RegionalAssetCoordinatorAssignment::withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $company->id, 'discipline_id' => $discipline->id],
                ['user_id' => $coordinator->id, 'created_by' => $admin->id]
            );
        }

    }

    private function seedAssets(
        array $users,
        array $companies,
        array $locations,
        array $disciplines,
        array $statuses,
        array $models,
        array $projects,
        User $admin
    ): void {
        $this->upsertAsset('DEMO-RF-VN-001', 'VN1630A - Local allocation candidate', $models['network_interface'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['validation'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-VN-002', 'VN1630A - Rabat Systems', $models['network_interface'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-VN-003', 'VN1630A - Rabat Software', $models['network_interface'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['embedded'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-VN-004', 'VN1630A - Due Back Before Need', $models['network_interface'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['validation'], $admin, $users['engineer'], now()->addDays(14)->toDateString(), $projects['bdu']);
        $this->upsertAsset('DEMO-RF-VN-005', 'VN1630A - Reserved for Other RFQ', $models['network_interface'], $statuses['reserved'], $companies['rabat'], $locations['rabat'], $disciplines['validation'], $admin, $users['engineer'], now()->addDays(21)->toDateString(), $projects['secondary']);
        $this->upsertAsset('DEMO-RF-VN-006', 'VN1630A - In Use', $models['network_interface'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['validation'], $admin, $users['engineer'], null, $projects['vcu']);
        $this->upsertAsset('DEMO-RF-PCAN-001', 'PCAN-USB FD - Valls Hardware', $models['pcan_interface'], $statuses['ready'], $companies['valls'], $locations['valls'], $disciplines['validation'], $admin, project: $projects['live']);

        $this->upsertAsset('DEMO-RF-SCOPE-001', 'MDO3024 - Rabat Systems', $models['oscilloscope'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-SCOPE-002', 'MDO3024 - Archived Control', $models['oscilloscope'], $statuses['archived'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-KEYSCOPE-001', 'DSOX1204G - Rabat Systems', $models['keysight_scope'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);

        $this->upsertAsset('DEMO-RF-JLINK-001', 'J-Link PRO - Cross-site transfer candidate', $models['debug_probe'], $statuses['ready'], $companies['valls'], $locations['valls'], $disciplines['embedded'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-TRACE32-001', 'TRACE32 - Valls Software', $models['trace32_probe'], $statuses['ready'], $companies['valls'], $locations['valls'], $disciplines['embedded'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-PSU-001', 'E36313A - Verify before release', $models['power_supply'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-PSU-002', 'E36313A - Out for Repair Control', $models['power_supply'], $statuses['repair'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);
        $this->upsertAsset('DEMO-RF-EAPSU-001', 'EA-PS 9080-60 - Rabat Systems', $models['ea_power_supply'], $statuses['ready'], $companies['rabat'], $locations['rabat'], $disciplines['power'], $admin, project: $projects['live']);
    }

    private function removeLegacyPreparedWorkflowSubmission(): void
    {
        CheckoutRequest::withoutGlobalScopes()
            ->where('submission_batch_id', self::LEGACY_PREPARED_SUBMISSION_BATCH_ID)
            ->get()
            ->each->forceDelete();
    }

    private function upsertAsset(
        string $tag,
        string $name,
        AssetModel $model,
        Statuslabel $status,
        Company $company,
        Location $location,
        Discipline $discipline,
        User $admin,
        ?User $assignedTo = null,
        ?string $expectedCheckin = null,
        ?Project $project = null
    ): Asset {
        $asset = Asset::withoutGlobalScopes()->firstOrNew(['asset_tag' => $tag]);
        $asset->forceFill([
            'asset_tag' => $tag,
            'serial' => str_replace('DEMO-RF-', 'SN-RF-', $tag),
            'name' => $name,
            'model_id' => $model->id,
            'status_id' => $status->id,
            'company_id' => $company->id,
            'location_id' => $location->id,
            'rtd_location_id' => $location->id,
            'discipline_id' => $discipline->id,
            'created_by' => $admin->id,
            'assigned_to' => $assignedTo?->id,
            'assigned_type' => $assignedTo ? User::class : null,
            'expected_checkin' => $expectedCheckin,
            'project_id' => $project?->id,
            'requestable' => 1,
            'notes' => 'Deterministic asset created by ReuseWorkflowDemoSeeder.',
        ]);
        if (! $asset->save()) {
            throw new \RuntimeException(sprintf(
                'Unable to seed demo asset %s: %s',
                $tag,
                implode('; ', $asset->getErrors()->all())
            ));
        }

        return $asset;
    }

    private function assertDemoAssetsExist(): void
    {
        $seededTags = Asset::withoutGlobalScopes()
            ->whereIn('asset_tag', self::ASSET_TAGS)
            ->pluck('asset_tag');
        $missingTags = collect(self::ASSET_TAGS)->diff($seededTags);

        if ($missingTags->isNotEmpty()) {
            throw new \RuntimeException(
                'Reuse workflow demo seeding is incomplete. Missing asset tags: '.$missingTags->implode(', ')
            );
        }
    }

    private function assertAfmCategoryCoverage(array $categories): void
    {
        foreach ($categories as $category) {
            $modelCount = AssetModel::withoutGlobalScopes()
                ->where('category_id', $category->id)
                ->count();
            $assetCount = Asset::withoutGlobalScopes()
                ->whereHas('model', fn ($query) => $query->where('category_id', $category->id))
                ->count();

            if ($modelCount < 2 || $assetCount < 2) {
                throw new \RuntimeException(sprintf(
                    'AFM demo category %s needs at least two models and two assets; found %d models and %d assets.',
                    $category->name,
                    $modelCount,
                    $assetCount
                ));
            }
        }
    }

    private function printManifest(): void
    {
        $this->command?->info('Reuse-first demo dataset is ready.');
        $this->command?->line('Isolated demo database only. Rerunning restores seeded assets and accounts, so complete the exercise before reseeding.');
        $this->command?->newLine();
        $this->command?->line('Shared password: '.self::PASSWORD);
        $this->command?->line('Seeded assets: '.count(self::ASSET_TAGS).' (search Hardware for DEMO-RF-)');
        $this->command?->line('Model requester: demo-REQUESTER');
        $this->command?->line('AFM (Communication): demo-AFM-COMMUNICATION');
        $this->command?->line('AFM (Lab/Power): demo-AFM-LAB');
        $this->command?->line('Valls RAC / SOFTWARE: demo-RAC-VALLS-SOFTWARE');
        $this->command?->line('Valls RAC / HARDWARE: demo-RAC-VALLS-HARDWARE');
        $this->command?->line('Rabat RAC / HARDWARE: demo-RAC-RABAT-HARDWARE');
        $this->command?->line('Rabat RAC / SYSTEMS: demo-RAC-RABAT-SYSTEMS');
        $this->command?->line('Rabat RAC / SOFTWARE: demo-RAC-RABAT-SOFTWARE');
        $this->command?->line('Basic requestor: demo-REQUESTOR');
        $this->command?->line('GSA / Administrator: demo-GSA');
        $this->command?->newLine();
        $this->command?->line('No checkout requests are pre-created; submit the workflow live to trigger notifications.');
        $this->command?->line('RFQs: DEMO - BCM (primary), DEMO - C1A (other RFQ); Needed By is 30 days from seeding.');
        $this->command?->line('VN1630A: DEMO-RF-VN-004 is due back in 14 days; DEMO-RF-VN-005 is reserved for DEMO - C1A.');
        $this->command?->line('VN1630A: DEMO-RF-VN-006 is in use without an expected return date.');
        $this->command?->line('Companies: Rabat, Valls, Pune');
        $this->command?->line('FMCS and FMCS location scoping: enabled');
        $this->command?->line('Destination: Rabat');
        $this->command?->line('For each case, sign in as demo-REQUESTER and submit a separate request for DEMO - BCM / Rabat; Needed By comes from the RFQ.');
        $this->command?->line('Allocation: VN1630A, quantity 1 / HARDWARE; demo-RAC-RABAT-HARDWARE allocates DEMO-RF-VN-001.');
        $this->command?->line('Transfer: J-Link PRO, quantity 1 / SOFTWARE; demo-RAC-VALLS-SOFTWARE starts transfer of DEMO-RF-JLINK-001.');
        $this->command?->line('Unavailable after verification: E36313A, quantity 1 / SYSTEMS; demo-RAC-RABAT-SYSTEMS checks DEMO-RF-PSU-001, marks it Out for Repair, then records no more stock.');
        $this->command?->line('Submitting the cart sends the initial RAC notifications.');
        $this->command?->line('Demo RAC assignments include Rabat HARDWARE, SYSTEMS and SOFTWARE, and Valls HARDWARE and SOFTWARE.');
    }
}
