<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\AssetCategory;
use App\Models\Bank;
use App\Models\City;
use App\Models\DocumentType;
use App\Models\LookupValue;
use App\Models\Province;
use App\Models\RequestType;
use App\Models\TerminationType;
use App\Services\Security\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MasterDataController extends Controller
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $lookupValues = LookupValue::query()
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        $categories = $lookupValues->pluck('category')->unique()->values()->all();

        $provinces = Province::query()
            ->withCount('cities')
            ->orderBy('code')
            ->get();

        $cities = City::query()
            ->with('province:id,code,name')
            ->orderBy('code')
            ->get()
            ->map(fn (City $city) => [
                'id' => $city->id,
                'province_id' => $city->province_id,
                'province_name' => $city->province?->name,
                'code' => $city->code,
                'name' => $city->name,
                'is_active' => $city->is_active,
            ]);

        return Inertia::render('MasterData/Index', [
            'canManage' => $user->hasPermission('master.manage'),
            'categories' => $categories,
            'lookupValues' => $lookupValues,
            'provinces' => $provinces,
            'cities' => $cities,
            'banks' => Bank::query()->orderBy('code')->get(),
            'documentTypes' => DocumentType::query()->orderBy('code')->get(),
            'terminationTypes' => TerminationType::query()->orderBy('code')->get(),
            'assetCategories' => AssetCategory::query()->orderBy('code')->get(),
            'requestTypes' => RequestType::query()->orderBy('code')->get(),
        ]);
    }

    public function storeLookup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:50'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('lookup_values', 'code')->where('category', $request->input('category')),
            ],
            'label_id' => ['required', 'string', 'max:120'],
            'label_en' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $item = LookupValue::query()->create([
            'category' => strtolower(trim($validated['category'])),
            'code' => strtoupper(trim($validated['code'])),
            'label_id' => trim($validated['label_id']),
            'label_en' => trim($validated['label_en']),
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'lookup_values',
            entityId: $item->id,
            newValues: $item->toArray(),
            request: $request,
        );

        return back()->with('success', "Lookup {$item->category}:{$item->code} berhasil ditambahkan.");
    }

    public function toggleLookup(Request $request, LookupValue $lookupValue): RedirectResponse
    {
        $old = ['is_active' => $lookupValue->is_active];
        $lookupValue->is_active = ! $lookupValue->is_active;
        $lookupValue->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'toggle_active',
            entityTable: 'lookup_values',
            entityId: $lookupValue->id,
            oldValues: $old,
            newValues: ['is_active' => $lookupValue->is_active],
            request: $request,
        );

        return back()->with('success', "Status lookup {$lookupValue->code} diperbarui.");
    }

    public function storeBank(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:banks,code'],
            'name' => ['required', 'string', 'max:150'],
            'bi_fast_code' => ['nullable', 'string', 'max:20'],
            'swift_code' => ['nullable', 'string', 'max:20'],
        ]);

        $bank = Bank::query()->create([
            'code' => trim($validated['code']),
            'name' => trim($validated['name']),
            'bi_fast_code' => $validated['bi_fast_code'] ? strtoupper(trim($validated['bi_fast_code'])) : null,
            'swift_code' => $validated['swift_code'] ? strtoupper(trim($validated['swift_code'])) : null,
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'banks',
            entityId: $bank->id,
            newValues: $bank->toArray(),
            request: $request,
        );

        return back()->with('success', "Bank {$bank->name} berhasil ditambahkan.");
    }

    public function toggleBank(Request $request, Bank $bank): RedirectResponse
    {
        $old = ['is_active' => $bank->is_active];
        $bank->is_active = ! $bank->is_active;
        $bank->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'toggle_active',
            entityTable: 'banks',
            entityId: $bank->id,
            oldValues: $old,
            newValues: ['is_active' => $bank->is_active],
            request: $request,
        );

        return back()->with('success', "Status bank {$bank->name} diperbarui.");
    }

    public function storeProvince(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10', 'unique:provinces,code'],
            'name' => ['required', 'string', 'max:120', 'unique:provinces,name'],
        ]);

        $province = Province::query()->create([
            'code' => trim($validated['code']),
            'name' => trim($validated['name']),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'provinces',
            entityId: $province->id,
            newValues: $province->toArray(),
            request: $request,
        );

        return back()->with('success', "Provinsi {$province->name} berhasil ditambahkan.");
    }

    public function storeCity(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'code' => ['required', 'string', 'max:10', 'unique:cities,code'],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('cities', 'name')->where('province_id', $request->input('province_id')),
            ],
        ]);

        $city = City::query()->create([
            'province_id' => (int) $validated['province_id'],
            'code' => trim($validated['code']),
            'name' => trim($validated['name']),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'cities',
            entityId: $city->id,
            newValues: $city->toArray(),
            request: $request,
        );

        return back()->with('success', "Kota/Kabupaten {$city->name} berhasil ditambahkan.");
    }

    public function storeDocumentType(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:document_types,code'],
            'label_id' => ['required', 'string', 'max:120'],
            'label_en' => ['required', 'string', 'max:120'],
            'is_mandatory' => ['boolean'],
            'has_expiry' => ['boolean'],
            'retention_months' => ['nullable', 'integer', 'min:1', 'max:600'],
        ]);

        $docType = DocumentType::query()->create([
            'code' => strtoupper(trim($validated['code'])),
            'label_id' => trim($validated['label_id']),
            'label_en' => trim($validated['label_en']),
            'is_mandatory' => (bool) ($validated['is_mandatory'] ?? false),
            'has_expiry' => (bool) ($validated['has_expiry'] ?? false),
            'retention_months' => $validated['retention_months'] ?? null,
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'document_types',
            entityId: $docType->id,
            newValues: $docType->toArray(),
            request: $request,
        );

        return back()->with('success', "Jenis dokumen {$docType->label_id} berhasil ditambahkan.");
    }

    public function toggleDocumentType(Request $request, DocumentType $documentType): RedirectResponse
    {
        $old = ['is_active' => $documentType->is_active];
        $documentType->is_active = ! $documentType->is_active;
        $documentType->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'toggle_active',
            entityTable: 'document_types',
            entityId: $documentType->id,
            oldValues: $old,
            newValues: ['is_active' => $documentType->is_active],
            request: $request,
        );

        return back()->with('success', "Status jenis dokumen {$documentType->label_id} diperbarui.");
    }

    public function storeAssetCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:asset_categories,code'],
            'label_id' => ['required', 'string', 'max:120'],
            'label_en' => ['required', 'string', 'max:120'],
            'requires_serial_number' => ['boolean'],
        ]);

        $cat = AssetCategory::query()->create([
            'code' => strtoupper(trim($validated['code'])),
            'label_id' => trim($validated['label_id']),
            'label_en' => trim($validated['label_en']),
            'requires_serial_number' => (bool) ($validated['requires_serial_number'] ?? true),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'asset_categories',
            entityId: $cat->id,
            newValues: $cat->toArray(),
            request: $request,
        );

        return back()->with('success', "Kategori aset {$cat->label_id} berhasil ditambahkan.");
    }

    public function toggleAssetCategory(Request $request, AssetCategory $assetCategory): RedirectResponse
    {
        $old = ['is_active' => $assetCategory->is_active];
        $assetCategory->is_active = ! $assetCategory->is_active;
        $assetCategory->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'toggle_active',
            entityTable: 'asset_categories',
            entityId: $assetCategory->id,
            oldValues: $old,
            newValues: ['is_active' => $assetCategory->is_active],
            request: $request,
        );

        return back()->with('success', "Status kategori aset {$assetCategory->label_id} diperbarui.");
    }
}
