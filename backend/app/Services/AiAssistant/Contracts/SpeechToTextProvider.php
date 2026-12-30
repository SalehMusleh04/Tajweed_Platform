<?php

namespace App\Services\AiAssistant\Contracts;

interface SpeechToTextProvider
{
    /** @return array{transcript:string,locale:string} */
    public function transcribe(string $temporaryAudioPath, string $locale): array;
}
