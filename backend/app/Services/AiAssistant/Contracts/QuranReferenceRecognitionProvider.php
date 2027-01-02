<?php

namespace App\Services\AiAssistant\Contracts;

interface QuranReferenceRecognitionProvider
{
    /** @return array{candidates:array<int,array{surah_number:int,ayah_number:int,confidence?:float}>} */
    public function recognize(string $transcript): array;
}
