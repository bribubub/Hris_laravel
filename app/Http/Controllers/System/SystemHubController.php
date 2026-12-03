<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DocumentTemplate;
use App\Models\DocumentType;
use App\Models\EmploymentPeriod;
use App\Models\GeneratedDocument;
use App\Models\ImportJob;
use App\Models\LoginLog;
use App\Models\Notification;
use App\Models\Setting;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use App\Services\System\BulkImportService;
use App\Services\System\DocumentAutomationService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modul 12 System Center:
 * - Document Automation (document_templates, document_number_sequences, generated_documents)
 * - Bulk CSV Import (import_jobs, import_job_errors)
 * - In-App Notifications (notifications)
 * - System & Company Settings (settings)
 * - Security & Audit Log Viewer (audit_logs, access_logs, login_logs)
 */
class SystemHubController extends Controller
{
    public function __construct(
        private readonly DocumentAutomationService $documentService,
        private readonly BulkImportService $importService,
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canDocs = $user->hasPermission('document.manage');
        $canImports = $user->hasPermission('import.manage');
        $canSettings = $user->hasPermission('settings.manage');
        $canAudit = $user->hasPermission('audit.view');

        $defaultTab = match (true) {
            $canDocs => 'documents',
            $canImports => 'imports',
            $canAudit => 'audit',
            $canSettings => 'settings',
            default => 'notifications',
        };

        $tab = $request->query('tab', $defaultTab);
        if (! in_array($tab, ['documents', 'imports', 'notifications', 'settings', 'audit'], true)) {
            $tab = $defaultTab;
        }

        $companies = Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);
        $documentTypes = DocumentType::query()->where('is_active', true)->orderBy('label_id')->get(['id', 'code', 'label_id']);

        $employmentPeriods = $canDocs
            ? EmploymentPeriod::query()
                ->with(['employee:id,full_name', 'company:id,code'])
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (EmploymentPeriod $p) => [
                    'id' => $p->id,
                    'company_id' => $p->company_id,
                    'employee_number' => $p->employee_number,
                    'employee_name' => $p->employee?->full_name ?? '-',
                    'company_code' => $p->company?->code ?? '-',
                ])
            : collect();

        $documentTemplates = $canDocs
            ? DocumentTemplate::query()
                ->with(['company:id,code', 'documentType:id,code,label_id', 'sequences'])
                ->orderByDesc('id')
                ->get()
                ->map(fn (DocumentTemplate $t) => [
                    'id' => $t->id,
                    'company_id' => $t->company_id,
                    'company_code' => $t->company?->code,
                    'document_type_label' => $t->documentType?->label_id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'number_pattern' => $t->number_pattern,
                    'body_template' => $t->body_template,
                    'is_active' => $t->is_active,
                    'current_year_seq' => (int) ($t->sequences->firstWhere('seq_year', (int) now()->year)?->last_number ?? 0),
                ])
            : collect();

        $generatedDocsQuery = GeneratedDocument::query()
            ->with(['template:id,code,name', 'employmentPeriod.employee:id,full_name', 'issuer:id,email', 'file:id,public_id,original_name'])
            ->orderByDesc('id');

        if (! $canDocs) {
            if ($user->employee_id) {
                $generatedDocsQuery->whereHas('employmentPeriod', fn ($q) => $q->where('employee_id', $user->employee_id));
            } else {
                $generatedDocsQuery->whereRaw('1 = 0');
            }
        }

        $generatedDocuments = $generatedDocsQuery->limit(80)->get()->map(fn (GeneratedDocument $gd) => [
            'id' => $gd->id,
            'document_number' => $gd->document_number,
            'template_name' => $gd->template?->name,
            'employee_name' => $gd->employmentPeriod?->employee?->full_name,
            'employee_number' => $gd->employmentPeriod?->employee_number,
            'issuer_email' => $gd->issuer?->email,
            'issued_at' => $gd->issued_at?->format('Y-m-d H:i'),
            'file_name' => $gd->file?->original_name,
        ]);

        $importJobs = $canImports
            ? ImportJob::query()
                ->with(['company:id,code', 'creator:id,email', 'file:id,original_name', 'errors'])
                ->orderByDesc('id')
                ->limit(40)
                ->get()
                ->map(fn (ImportJob $j) => [
                    'id' => $j->id,
                    'public_id' => $j->public_id,
                    'company_code' => $j->company?->code,
                    'import_type' => $j->import_type,
                    'file_name' => $j->file?->original_name,
                    'status' => $j->status,
                    'total_rows' => $j->total_rows,
                    'processed_rows' => $j->processed_rows,
                    'failed_rows' => $j->failed_rows,
                    'creator_email' => $j->creator?->email,
                    'created_at' => $j->created_at?->format('Y-m-d H:i'),
                    'errors' => $j->errors->take(25)->map(fn ($e) => [
                        'id' => $e->id,
                        'source_row_number' => $e->source_row_number,
                        'column_name' => $e->column_name,
                        'error_message' => $e->error_message,
                    ])->values(),
                ])
            : collect();

        $notifications = Notification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(fn (Notification $n) => [
                'id' => $n->id,
                'channel' => $n->channel,
                'category' => $n->category,
                'title' => $n->title,
                'body' => $n->body,
                'action_url' => $n->action_url,
                'read_at' => $n->read_at?->format('Y-m-d H:i'),
                'created_at' => $n->created_at?->format('Y-m-d H:i'),
            ]);

        $usersList = $canSettings
            ? User::query()->where('status', User::STATUS_ACTIVE)->orderBy('email')->limit(150)->get(['id', 'email'])
            : collect();

        $settings = $canSettings
            ? Setting::query()
                ->with(['company:id,code,name', 'updatedBy:id,email'])
                ->orderByRaw('company_id IS NOT NULL')
                ->orderBy('setting_key')
                ->get()
                ->map(fn (Setting $s) => [
                    'id' => $s->id,
                    'company_id' => $s->company_id,
                    'company_code' => $s->company?->code ?? 'GLOBAL',
                    'setting_key' => $s->setting_key,
                    'setting_value' => $s->setting_value,
                    'value_type' => $s->value_type,
                    'description' => $s->description,
                    'updated_by_email' => $s->updatedBy?->email,
                    'updated_at' => $s->updated_at?->format('Y-m-d H:i'),
                ])
            : collect();

        $auditEntityFilter = trim((string) $request->query('entity_table', ''));
        $auditLogs = $canAudit
            ? AuditLog::query()
                ->when($auditEntityFilter !== '', fn ($q) => $q->where('entity_table', 'like', "%{$auditEntityFilter}%"))
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->map(fn (AuditLog $al) => [
                    'id' => $al->id,
                    'actor_user_id' => $al->actor_user_id,
                    'action' => $al->action,
                    'entity_table' => $al->entity_table,
                    'entity_id' => $al->entity_id,
                    'ip_address' => $al->ip_address,
                    'created_at' => $al->created_at?->format('Y-m-d H:i:s'),
                ])
            : collect();

        $accessLogs = $canAudit
            ? AccessLog::query()
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->map(fn (AccessLog $ac) => [
                    'id' => $ac->id,
                    'user_id' => $ac->user_id,
                    'resource_type' => $ac->resource_type,
                    'resource_id' => $ac->resource_id,
                    'action' => $ac->action,
                    'ip_address' => $ac->ip_address,
                    'created_at' => $ac->created_at?->format('Y-m-d H:i:s'),
                ])
            : collect();

        $loginLogs = $canAudit
            ? LoginLog::query()
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->map(fn (LoginLog $ll) => [
                    'id' => $ll->id,
                    'email_attempted' => $ll->email_attempted,
                    'event_type' => $ll->event_type,
                    'ip_address' => $ll->ip_address,
                    'failure_reason' => $ll->failure_reason,
                    'created_at' => $ll->created_at?->format('Y-m-d H:i:s'),
                ])
            : collect();

        return Inertia::render('System/Index', [
            'activeTab' => $tab,
            'companies' => $companies,
            'documentTypes' => $documentTypes,
            'employmentPeriods' => $employmentPeriods,
            'documentTemplates' => $documentTemplates,
            'generatedDocuments' => $generatedDocuments,
            'importJobs' => $importJobs,
            'notifications' => $notifications,
            'usersList' => $usersList,
            'settings' => $settings,
            'auditLogs' => $auditLogs,
            'accessLogs' => $accessLogs,
            'loginLogs' => $loginLogs,
            'auditEntityFilter' => $auditEntityFilter,
            'abilities' => [
                'canDocs' => $canDocs,
                'canImports' => $canImports,
                'canSettings' => $canSettings,
                'canAudit' => $canAudit,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // A. DOCUMENT AUTOMATION
    // -------------------------------------------------------------------------

    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'document_type_id' => ['required', 'integer', 'exists:document_types,id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'number_pattern' => [
                'required',
                'string',
                'max:120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (preg_match_all('/\{SEQ:(\d+)\}/', (string) $value, $matches)) {
                        foreach ($matches[1] as $width) {
                            if ((int) $width < 1 || (int) $width > 12) {
                                $fail('Panjang padding {SEQ:N} pada pola nomor surat harus antara 1 hingga 12 digit.');
                            }
                        }
                    }
                },
            ],
            'body_template' => ['required', 'string', 'max:30000'],
        ]);

        $code = strtoupper(trim($validated['code']));
        if (DocumentTemplate::query()->where('company_id', $validated['company_id'])->where('code', $code)->exists()) {
            return back()->withErrors(['code' => "Kode template {$code} sudah terdaftar pada perusahaan ini."]);
        }

        $tpl = DocumentTemplate::query()->create([
            'company_id' => (int) $validated['company_id'],
            'document_type_id' => (int) $validated['document_type_id'],
            'code' => $code,
            'name' => trim($validated['name']),
            'number_pattern' => trim($validated['number_pattern']),
            'body_template' => $validated['body_template'],
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'document_templates', $tpl->id, null, $tpl->toArray(), $tpl->company_id, $request);

        return back()->with('success', "Template surat {$tpl->code} ({$tpl->name}) berhasil disimpan.");
    }

    public function generateDocument(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'document_template_id' => ['required', 'integer', 'exists:document_templates,id'],
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
        ]);

        $template = DocumentTemplate::query()->findOrFail($validated['document_template_id']);
        $period = EmploymentPeriod::query()->findOrFail($validated['employment_period_id']);

        try {
            $doc = $this->documentService->generate($template, $period, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Surat resmi berhasil diterbitkan dengan nomor {$doc->document_number}.");
    }

    public function downloadDocument(Request $request, GeneratedDocument $generatedDocument): StreamedResponse
    {
        $generatedDocument->loadMissing(['file', 'employmentPeriod']);
        $user = $request->user();
        $isOwner = $user->employee_id !== null && $user->employee_id === $generatedDocument->employmentPeriod->employee_id;

        if (! $isOwner && ! $user->hasPermission('document.manage') && ! $user->hasPermission('employee.view')) {
            abort(403, 'Anda tidak memiliki izin mengunduh dokumen ini.');
        }

        $this->securityLogger->logAccess(
            userId: $user->id,
            resourceType: 'generated_document',
            resourceId: $generatedDocument->id,
            action: 'download_file',
            companyId: $generatedDocument->company_id,
            request: $request,
        );

        return $this->privateFiles->download($generatedDocument->file, $request->boolean('inline'));
    }

    // -------------------------------------------------------------------------
    // B. BULK CSV IMPORT
    // -------------------------------------------------------------------------

    public function runImport(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'import_type' => ['required', Rule::in(['holidays', 'employees'])],
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $company = Company::query()->findOrFail($validated['company_id']);

        try {
            $job = $this->importService->runCsvImport(
                $company,
                $validated['import_type'],
                $request->file('csv_file'),
                $request->user()
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = "Import {$job->import_type} selesai ({$job->status}): {$job->processed_rows}/{$job->total_rows} baris berhasil, {$job->failed_rows} gagal.";

        return back()->with($job->failed_rows > 0 ? 'warning' : 'success', $msg);
    }

    // -------------------------------------------------------------------------
    // C. NOTIFICATIONS
    // -------------------------------------------------------------------------

    public function markNotificationRead(Request $request, Notification $notification): RedirectResponse
    {
        if ($notification->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllNotificationsRead(Request $request): RedirectResponse
    {
        Notification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', 'Seluruh notifikasi ditandai sudah dibaca.');
    }

    public function sendNotification(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'category' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
            'action_url' => ['nullable', 'string', 'max:500'],
        ]);

        Notification::query()->create([
            'user_id' => (int) $validated['user_id'],
            'channel' => 'in_app',
            'category' => trim($validated['category']),
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
            'action_url' => ! empty($validated['action_url']) ? trim($validated['action_url']) : null,
        ]);

        return back()->with('success', 'Notifikasi in-app berhasil dikirim.');
    }

    // -------------------------------------------------------------------------
    // D. SYSTEM SETTINGS
    // -------------------------------------------------------------------------

    public function upsertSetting(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'setting_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9._\-]+$/i'],
            'setting_value' => ['required', 'string', 'max:5000'],
            'value_type' => ['required', Rule::in(['string', 'integer', 'decimal', 'boolean', 'json'])],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $companyId = ! empty($validated['company_id']) ? (int) $validated['company_id'] : null;
        $key = strtolower(trim($validated['setting_key']));

        $existing = Setting::query()
            ->where('setting_key', $key)
            ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))
            ->first();

        $old = $existing?->toArray();

        if ($existing) {
            $existing->update([
                'setting_value' => $validated['setting_value'],
                'value_type' => $validated['value_type'],
                'description' => ! empty($validated['description']) ? trim($validated['description']) : $existing->description,
                'updated_by' => $request->user()->id,
            ]);
            $setting = $existing->fresh();
        } else {
            $setting = Setting::query()->create([
                'company_id' => $companyId,
                'setting_key' => $key,
                'setting_value' => $validated['setting_value'],
                'value_type' => $validated['value_type'],
                'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
                'updated_by' => $request->user()->id,
            ]);
        }

        $this->securityLogger->logAudit(
            $request->user()->id,
            $existing ? 'update' : 'create',
            'settings',
            $setting->id,
            $old,
            $setting->toArray(),
            $companyId,
            $request
        );

        return back()->with('success', "Pengaturan '{$key}' berhasil disimpan.");
    }
}
