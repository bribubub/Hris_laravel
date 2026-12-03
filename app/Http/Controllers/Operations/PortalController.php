<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Branch;
use App\Models\Company;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modul 10 Portal: Announcements, Memos & Mandatory Company Policies (Read & Acknowledge tracking).
 */
class PortalController extends Controller
{
    public function __construct(
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->hasPermission('announcement.manage');
        $employeeId = $user->employee_id;

        $query = Announcement::query()
            ->with(['company:id,code,name', 'branch:id,code,name', 'file:id,public_id,original_name', 'creator:id,email'])
            ->withCount([
                'reads as total_reads',
                'reads as total_acknowledged' => fn ($q) => $q->whereNotNull('acknowledged_at'),
            ])
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if (! $canManage) {
            $query->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->where(function ($q): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
                });
        }

        $myReads = $employeeId
            ? DB::table('announcement_reads')
                ->where('employee_id', $employeeId)
                ->get()
                ->keyBy('announcement_id')
            : collect();

        $announcements = $query->limit(100)->get()->map(function (Announcement $a) use ($myReads): array {
            $readRow = $myReads->get($a->id);

            return [
                'id' => $a->id,
                'company_id' => $a->company_id,
                'company_code' => $a->company?->code,
                'company_name' => $a->company?->name,
                'branch_name' => $a->branch?->name,
                'announcement_type' => $a->announcement_type,
                'title' => $a->title,
                'content' => $a->content,
                'policy_version' => $a->policy_version,
                'requires_ack' => $a->requires_ack,
                'published_at' => $a->published_at?->format('Y-m-d H:i'),
                'expires_at' => $a->expires_at?->format('Y-m-d H:i'),
                'creator_email' => $a->creator?->email,
                'total_reads' => (int) $a->total_reads,
                'total_acknowledged' => (int) $a->total_acknowledged,
                'file' => $a->file ? [
                    'public_id' => $a->file->public_id,
                    'original_name' => $a->file->original_name,
                ] : null,
                'my_read_at' => $readRow?->read_at,
                'my_acknowledged_at' => $readRow?->acknowledged_at,
            ];
        });

        $companies = Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']);

        return Inertia::render('Portal/Index', [
            'announcements' => $announcements,
            'companies' => $companies,
            'branches' => $branches,
            'hasEmployeeProfile' => $employeeId !== null,
            'abilities' => [
                'canManage' => $canManage,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'announcement_type' => ['required', Rule::in(['news', 'policy', 'memo'])],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:10000'],
            'policy_version' => ['nullable', 'string', 'max:30'],
            'requires_ack' => ['boolean'],
            'publish_now' => ['boolean'],
            'expires_at' => ['nullable', 'date'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
        ]);

        $fileId = null;
        if ($request->hasFile('attachment')) {
            $stored = $this->privateFiles->store(
                $request->file('attachment'),
                'announcement_policy',
                (int) $validated['company_id'],
                $request->user()->id,
                120
            );
            $fileId = $stored->id;
        }

        $announcement = Announcement::query()->create([
            'company_id' => (int) $validated['company_id'],
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'announcement_type' => $validated['announcement_type'],
            'title' => trim($validated['title']),
            'content' => trim($validated['content']),
            'policy_version' => ! empty($validated['policy_version']) ? trim($validated['policy_version']) : null,
            'file_id' => $fileId,
            'requires_ack' => (bool) ($validated['requires_ack'] ?? false),
            'published_at' => ($validated['publish_now'] ?? true) ? now() : null,
            'expires_at' => ! empty($validated['expires_at']) ? $validated['expires_at'] : null,
            'created_by' => $request->user()->id,
        ]);

        $this->securityLogger->logAudit(
            $request->user()->id,
            'create',
            'announcements',
            $announcement->id,
            null,
            $announcement->toArray(),
            $announcement->company_id,
            $request
        );

        return back()->with('success', "Publikasi '{$announcement->title}' berhasil diterbitkan.");
    }

    public function acknowledge(Request $request, Announcement $announcement): RedirectResponse
    {
        $employeeId = $request->user()->employee_id;
        if (! $employeeId) {
            return back()->with('error', 'Akun Anda belum terhubung dengan profil karyawan sehingga tanda baca/persetujuan tidak dapat dicatat.');
        }

        $ack = $request->boolean('acknowledge', true);
        $now = now();

        $existing = DB::table('announcement_reads')
            ->where('announcement_id', $announcement->id)
            ->where('employee_id', $employeeId)
            ->first();

        if ($existing) {
            DB::table('announcement_reads')
                ->where('announcement_id', $announcement->id)
                ->where('employee_id', $employeeId)
                ->update([
                    'acknowledged_at' => $ack ? ($existing->acknowledged_at ?? $now) : $existing->acknowledged_at,
                ]);
        } else {
            DB::table('announcement_reads')->insert([
                'announcement_id' => $announcement->id,
                'employee_id' => $employeeId,
                'read_at' => $now,
                'acknowledged_at' => $ack ? $now : null,
            ]);
        }

        $this->securityLogger->logAudit(
            $request->user()->id,
            $ack ? 'acknowledge' : 'read',
            'announcement_reads',
            $announcement->id,
            null,
            ['employee_id' => $employeeId, 'acknowledged' => $ack],
            $announcement->company_id,
            $request
        );

        return back()->with('success', $ack
            ? "Persetujuan kebijakan '{$announcement->title}' berhasil dicatat."
            : "Pengumuman '{$announcement->title}' ditandai sudah dibaca.");
    }

    public function downloadAttachment(Request $request, Announcement $announcement): StreamedResponse
    {
        $announcement->loadMissing('file');
        if (! $announcement->file) {
            abort(404, 'Lampiran tidak tersedia.');
        }

        if (! $request->user()->hasPermission('announcement.manage') && ($announcement->published_at === null || $announcement->published_at->isFuture())) {
            abort(403, 'Publikasi belum diterbitkan.');
        }

        $this->securityLogger->logAccess(
            userId: $request->user()->id,
            resourceType: 'announcement_attachment',
            resourceId: $announcement->file->id,
            action: 'download_file',
            companyId: $announcement->company_id,
            request: $request,
        );

        return $this->privateFiles->download($announcement->file, $request->boolean('inline'));
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $old = $announcement->toArray();
        $announcement->delete();

        $this->securityLogger->logAudit(
            $request->user()->id,
            'delete',
            'announcements',
            $announcement->id,
            $old,
            null,
            $announcement->company_id,
            $request
        );

        return back()->with('success', "Pengumuman '{$announcement->title}' berhasil diarsipkan.");
    }
}
