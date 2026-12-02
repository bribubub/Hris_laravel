<?php

namespace App\Services\Storage;

use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stores sensitive HR documents, contracts, SP PDFs, and photos on the
 * private `local` disk (storage/app/private) — never in public/.
 */
final class PrivateFileService
{
    private const DISK = 'local';

    public function store(
        UploadedFile $file,
        string $category,
        ?int $companyId = null,
        ?int $uploadedBy = null,
        ?int $retentionMonths = null,
    ): StoredFile {
        $publicId = (string) Str::uuid();
        $safeCategory = (string) preg_replace('/[^a-z0-9_\-]/', '_', strtolower($category));
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $directory = sprintf('hris/%s/%s/%s', $safeCategory, now()->format('Y'), now()->format('m'));
        $filename = "{$publicId}.{$extension}";

        $realPath = $file->getRealPath();
        $checksum = $realPath ? hash_file('sha256', $realPath) : null;
        $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        $sizeBytes = max(1, (int) $file->getSize());

        $storageKey = Storage::disk(self::DISK)->putFileAs($directory, $file, $filename);

        return StoredFile::query()->create([
            'public_id' => $publicId,
            'company_id' => $companyId,
            'uploaded_by' => $uploadedBy,
            'category' => Str::limit($safeCategory, 50, ''),
            'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
            'storage_key' => $storageKey,
            'mime_type' => Str::limit($mimeType, 100, ''),
            'size_bytes' => $sizeBytes,
            'checksum_sha256' => $checksum ?: null,
            'retention_until' => $retentionMonths ? now()->addMonths($retentionMonths)->toDateString() : null,
        ]);
    }

    public function download(StoredFile $storedFile, bool $inline = false): StreamedResponse
    {
        if (! Storage::disk(self::DISK)->exists($storedFile->storage_key)) {
            abort(404, 'Berkas tidak ditemukan di penyimpanan privat.');
        }

        $disposition = $inline ? 'inline' : 'attachment';

        return Storage::disk(self::DISK)->response(
            $storedFile->storage_key,
            $storedFile->original_name,
            [
                'Content-Type' => $storedFile->mime_type,
                'Content-Disposition' => "{$disposition}; filename=\"".addslashes($storedFile->original_name).'"',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]
        );
    }
}
