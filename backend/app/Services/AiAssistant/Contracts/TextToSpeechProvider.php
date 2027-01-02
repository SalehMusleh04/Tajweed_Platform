<?php

namespace App\Services\AiAssistant\Contracts;

interface TextToSpeechProvider
{
    /** @return array{temporary_audio_path:string,content_type:string} */
    public function synthesize(string $validatedText, string $locale): array;
}
