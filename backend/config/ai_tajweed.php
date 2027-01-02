<?php
return [
    'api_enabled' => env('AI_TAJWEED_API_ENABLED', false),
    // Populate only after the approved ten-group mapping is supplied and reviewed.
    'approved_groups' => [],
    'annotation_source' => 'quran-ws/quran-tajweed',
    'annotation_version' => null,
    'edition' => null,
];
