<?php

namespace App\Services;

use App\Models\TeacherProfile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherDocuments
{
    public const KINDS = ['identity', 'qualifications', 'certificates'];

    public function paths(?TeacherProfile $profile): array
    {
        $documents = $profile?->qualification_documents ?? [];

        return [
            'identity' => $profile?->identity_document_path ? [$profile->identity_document_path] : [],
            'qualifications' => array_is_list($documents) ? $documents : ($documents['qualifications'] ?? []),
            'certificates' => $documents['certificates'] ?? [],
        ];
    }

    public function drafts(?TeacherProfile $profile): array
    {
        return ($profile?->qualification_documents ?? [])['drafts'] ?? [];
    }

    public function list(?TeacherProfile $profile, bool $draft = false): array
    {
        $data = [];
        foreach ($draft ? $this->drafts($profile) : $this->paths($profile) as $kind => $paths) {
            foreach ($paths as $index => $path) {
                if ($this->accessible($profile, $path)) {
                    $data[] = [
                        'kind' => $kind, 'index' => $index, 'extension' => strtolower(pathinfo($path, PATHINFO_EXTENSION)),
                        ...($draft ? ['draft_id' => hash('sha256', $path)] : []),
                    ];
                }
            }
        }
        return $data;
    }

    public function download(?TeacherProfile $profile, string $kind, int $index, bool $draft = false): StreamedResponse
    {
        $path = ($draft ? $this->drafts($profile) : $this->paths($profile))[$kind][$index] ?? null;
        abort_unless($this->accessible($profile, $path), 404);

        return Storage::disk('local')->download($path, $kind.'-'.($index + 1).'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function discardSubmitted(TeacherProfile $profile): array
    {
        $paths = $this->paths($profile);
        $drafts = $this->drafts($profile);
        $profile->identity_document_path = null;
        $profile->qualification_documents = $drafts ? ['drafts' => $drafts] : null;

        return array_merge(...array_values($paths));
    }

    public function deleteManaged(int $teacherId, array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && preg_match('~\Ateacher-documents/'.$teacherId.'/[\w.-]+\.(?:pdf|jpe?g|png)\z~i', $path)) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    private function accessible(?TeacherProfile $profile, mixed $path): bool
    {
        return $profile && is_string($path)
            && preg_match('~\A(?:teacher-documents|demo/teachers)/'.(int) $profile->user_id.'/[\w.-]+\.(?:pdf|jpe?g|png)\z~i', $path)
            && Storage::disk('local')->exists($path);
    }
}
