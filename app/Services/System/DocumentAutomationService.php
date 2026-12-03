<?php

namespace App\Services\System;

use App\Models\DocumentNumberSequence;
use App\Models\DocumentTemplate;
use App\Models\EmploymentPeriod;
use App\Models\GeneratedDocument;
use App\Models\Notification;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Modul 12 Document Automation Service:
 * - Atomic year-scoped document sequence counter (SELECT ... FOR UPDATE)
 * - Pattern formatter ({SEQ:4}, {ROMAN_MONTH}, {MONTH}, {YEAR}, {COMPANY_CODE})
 * - Printable HTML letterhead stored on private disk (`local`) with SHA-256 checksum
 * - In-app employee notification + audit log
 */
class DocumentAutomationService
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    /**
     * Generate an official HR document for an employment period.
     *
     * @param  array<string, string>  $extraVars
     */
    public function generate(
        DocumentTemplate $template,
        EmploymentPeriod $period,
        User $actor,
        array $extraVars = []
    ): GeneratedDocument {
        if (! $template->is_active) {
            throw new DomainException("Template surat '{$template->name}' sedang non-aktif.");
        }

        if ($template->company_id !== $period->company_id) {
            throw new DomainException('Karyawan tidak berada di perusahaan yang sama dengan template surat ini.');
        }

        $template->loadMissing(['company', 'documentType']);
        $period->loadMissing([
            'employee',
            'company',
            'activeAssignment.position',
            'activeAssignment.department',
            'activeAssignment.branch',
        ]);

        return DB::transaction(function () use ($template, $period, $actor, $extraVars): GeneratedDocument {
            $now = now();
            $year = (int) $now->year;

            // Lock sequence row atomically
            $sequence = DocumentNumberSequence::query()
                ->where('company_id', $template->company_id)
                ->where('document_template_id', $template->id)
                ->where('seq_year', $year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = DocumentNumberSequence::query()->create([
                    'company_id' => $template->company_id,
                    'document_template_id' => $template->id,
                    'seq_year' => $year,
                    'last_number' => 0,
                ]);
                $sequence = DocumentNumberSequence::query()->where('id', $sequence->id)->lockForUpdate()->firstOrFail();
            }

            $nextNum = $sequence->last_number + 1;
            $sequence->update(['last_number' => $nextNum]);

            $docNumber = $this->formatDocumentNumber(
                $template->number_pattern,
                $nextNum,
                $now,
                $template->company->code
            );

            $assignment = $period->activeAssignment;
            $vars = array_merge([
                'document_number' => $docNumber,
                'company_name' => $period->company->name,
                'company_legal_name' => $period->company->legal_name ?? $period->company->name,
                'employee_name' => $period->employee->full_name,
                'employee_number' => $period->employee_number,
                'position_name' => $assignment?->position?->name ?? '—',
                'department_name' => $assignment?->department?->name ?? '—',
                'branch_name' => $assignment?->branch?->name ?? '—',
                'hire_date' => $period->hire_date?->format('d F Y') ?? '—',
                'termination_date' => $period->termination_date?->format('d F Y') ?? 'Sekarang',
                'issued_date' => $now->format('d F Y'),
            ], $extraVars);

            $renderedBody = $this->interpolate($template->body_template, $vars);
            $htmlDocument = $this->renderPrintableHtml(
                $template->name,
                $docNumber,
                $period->company->legal_name ?? $period->company->name,
                $period->company->address ?? '',
                $renderedBody
            );

            // Store on private disk (`local` -> storage/app/private)
            $publicId = (string) Str::uuid();
            $safeNum = preg_replace('/[^A-Za-z0-9\-_]/', '_', $docNumber);
            $storageKey = sprintf('hris/generated_documents/%s/%s/%s.html', $now->format('Y'), $now->format('m'), $publicId);
            Storage::disk('local')->put($storageKey, $htmlDocument);

            $retentionMonths = $template->documentType?->retention_months ?? 120;
            $storedFile = StoredFile::query()->create([
                'public_id' => $publicId,
                'company_id' => $template->company_id,
                'uploaded_by' => $actor->id,
                'category' => 'generated_document',
                'original_name' => "{$template->code}_{$safeNum}.html",
                'storage_key' => $storageKey,
                'mime_type' => 'text/html; charset=UTF-8',
                'size_bytes' => strlen($htmlDocument),
                'checksum_sha256' => hash('sha256', $htmlDocument),
                'retention_until' => $now->copy()->addMonths($retentionMonths)->toDateString(),
            ]);

            $generated = GeneratedDocument::query()->create([
                'company_id' => $template->company_id,
                'document_template_id' => $template->id,
                'employment_period_id' => $period->id,
                'document_number' => $docNumber,
                'file_id' => $storedFile->id,
                'issued_by' => $actor->id,
                'issued_at' => $now,
            ]);

            // Notify employee in-app if they have a linked user account
            $empUserId = User::query()->where('employee_id', $period->employee_id)->value('id');
            if ($empUserId) {
                Notification::query()->create([
                    'user_id' => $empUserId,
                    'channel' => 'in_app',
                    'category' => 'document_issued',
                    'title' => "Dokumen Resmi Diterbitkan: {$template->name}",
                    'body' => "Nomor Surat {$docNumber} telah diterbitkan oleh HR dan siap diunduh.",
                    'action_url' => "/system/documents/{$generated->id}/download",
                ]);
            }

            $this->securityLogger->logAudit(
                $actor->id,
                'generate',
                'generated_documents',
                $generated->id,
                null,
                $generated->toArray(),
                $template->company_id
            );

            return $generated->fresh(['template', 'employmentPeriod.employee', 'file', 'issuer']);
        });
    }

    public function formatDocumentNumber(string $pattern, int $sequence, Carbon $date, string $companyCode): string
    {
        $romans = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

        $formatted = preg_replace_callback('/\{SEQ(?::(\d+))?\}/', function (array $m) use ($sequence): string {
            $pad = isset($m[1]) ? min(12, max(1, (int) $m[1])) : 4;

            return str_pad((string) $sequence, $pad, '0', STR_PAD_LEFT);
        }, $pattern);

        return strtr($formatted ?? $pattern, [
            '{YEAR}' => $date->format('Y'),
            '{MONTH}' => $date->format('m'),
            '{ROMAN_MONTH}' => $romans[(int) $date->month] ?? $date->format('m'),
            '{COMPANY_CODE}' => $companyCode,
        ]);
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function interpolate(string $template, array $vars): string
    {
        $replacements = [];
        foreach ($vars as $key => $val) {
            $replacements['{{' . $key . '}}'] = $val;
        }

        return strtr($template, $replacements);
    }

    private function renderPrintableHtml(
        string $title,
        string $docNumber,
        string $companyLegalName,
        string $companyAddress,
        string $bodyText
    ): string {
        $safeTitle = e($title);
        $safeNum = e($docNumber);
        $safeCompany = e($companyLegalName);
        $safeAddress = e($companyAddress);
        $safeBody = nl2br(e($bodyText));

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>{$safeTitle} — {$safeNum}</title>
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; color: #1e293b; max-width: 780px; margin: 40px auto; line-height: 1.7; padding: 0 24px; }
    .letterhead { border-bottom: 3px double #0f172a; padding-bottom: 14px; margin-bottom: 28px; }
    .letterhead h1 { margin: 0; font-size: 20px; color: #0f172a; letter-spacing: 0.5px; }
    .letterhead p { margin: 4px 0 0; font-size: 12px; color: #475569; }
    .meta { font-size: 12px; color: #64748b; margin-bottom: 18px; }
    .body { font-size: 14px; white-space: normal; }
    .footer { margin-top: 48px; border-top: 1px solid #cbd5e1; padding-top: 12px; font-size: 11px; color: #64748b; }
  </style>
</head>
<body>
  <div class="letterhead">
    <h1>{$safeCompany}</h1>
    <p>{$safeAddress}</p>
  </div>
  <div class="meta">Dokumen Resmi HRIS • Nomor: <strong>{$safeNum}</strong></div>
  <div class="body">{$safeBody}</div>
  <div class="footer">Dokumen ini dihasilkan secara otomatis melalui sistem HRIS Enterprise dan disimpan pada penyimpanan terenkripsi.</div>
</body>
</html>
HTML;
    }
}
