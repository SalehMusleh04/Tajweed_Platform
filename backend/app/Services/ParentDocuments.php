<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParentDocuments
{
    public function store(int $parent, UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => null,
        };
        $valid = $extension === 'pdf'
            ? file_get_contents($file->getRealPath(), length: 5) === '%PDF-'
                && preg_match('/%%EOF\s*\z/', file_get_contents($file->getRealPath(), offset: max(0, filesize($file->getRealPath()) - 1024))) === 1
            : $extension !== null && @getimagesize($file->getRealPath()) !== false;
        if (! $valid) {
            throw ValidationException::withMessages(['document' => 'ارفع ملف PDF أو صورة JPEG أو PNG صالحة.']);
        }
        $path = $file->storeAs("parent-documents/{$parent}", Str::uuid().'.'.$extension, 'local');
        abort_unless($path, 503, 'تعذّر تخزين المستند.');
        return $path;
    }

    public function download(int $parent, ?string $path): StreamedResponse
    {
        abort_unless($this->validPath($parent, $path) && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path, 'identity.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(int $parent, ?string $path): void
    {
        if ($this->validPath($parent, $path)) {
            Storage::disk('local')->delete($path);
        }
    }

    private function validPath(int $parent, ?string $path): bool
    {
        return $path !== null && preg_match("~\\Aparent-documents/{$parent}/[0-9a-f-]{36}\\.(?:pdf|jpg|png)\\z~D", $path) === 1;
    }
}
