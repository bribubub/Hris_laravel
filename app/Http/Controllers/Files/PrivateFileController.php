<?php

namespace App\Http\Controllers\Files;

use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateFileController extends Controller
{
    public function __construct(
        private readonly PrivateFileService $fileService,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function download(Request $request, StoredFile $file): StreamedResponse
    {
        $inline = $request->boolean('inline');

        $this->securityLogger->logAccess(
            userId: $request->user()->id,
            resourceType: 'file_'.$file->category,
            resourceId: $file->id,
            action: $inline ? 'view_file' : 'download_file',
            companyId: $file->company_id,
            request: $request,
        );

        return $this->fileService->download($file, $inline);
    }
}
