<?php

return [
    'support_user_ids' => array_values(array_filter(array_map(
        static fn (string $id) => filter_var(trim($id), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]),
        explode(',', (string) env('SAFETY_SUPPORT_USER_IDS', '')),
    ))),
];
