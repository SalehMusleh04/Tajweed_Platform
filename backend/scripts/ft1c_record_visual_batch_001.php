<?php

declare(strict_types=1);

$repo = dirname(__DIR__, 2);
$dir = $repo.'/reports/fine-tuning';
$progressPath = $dir.'/textbook-visual-review-progress.jsonl';
$json = static fn (mixed $v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$u = static fn (string $hex): string => implode('', array_map(static fn (string $cp): string => html_entity_decode('&#x'.$cp.';', ENT_QUOTES | ENT_HTML5, 'UTF-8'), explode(' ', $hex)));

$batch = [
    [13, 'تعريف القرآن الكريم، الفرق بين الاستعمال اللغوي والاصطلاحي، وبنية المصحف من أجزاء وأحزاب.', 'تعريف ومقدمة؛ لا قاعدة تجويد تطبيقية.', ['17:17-18','57:23','9:6']],
    [14, 'فضل تلاوة القرآن؛ شواهد قرآنية وحديثية، دون شروط أداء تجويدي قابلة للوسم.', 'فضائل وآداب؛ لا قاعدة تجويد تطبيقية.', ['2:121','35:29-30','35:32']],
    [15, 'متابعة شواهد فضل التلاوة والحث على القراءة؛ اقتباسات حديثية، لا أمثلة أحكام تجويد.', 'فضائل تلاوة؛ لا قاعدة تجويد تطبيقية.', []],
    [16, 'متابعة فضائل القرآن والتلاوة وشواهدها؛ لا شروط حكم تجويدي.', 'فضائل تلاوة؛ لا قاعدة تجويد تطبيقية.', []],
    [17, 'آداب التلاوة: الإخلاص، الطهارة، استقبال القبلة، حضور القلب، السواك، وقراءة القرآن بترتيل.', 'آداب تلاوة؛ الترتيل مذكور توجيهاً عاماً بلا تفصيل أداء أو مقدار.', ['5:27','79:29','96:1']],
    [18, 'متابعة آداب التلاوة: تحسين الصوت، الإنصات، عدم التشاغل واللغو، والاجتماع للتدارس.', 'آداب تلاوة؛ لا قاعدة تجويد تطبيقية.', ['7:204','59:21']],
    [19, 'متابعة آداب التلاوة والتدارس وتعظيم القرآن.', 'آداب تلاوة؛ لا قاعدة تجويد تطبيقية.', ['7:204']],
    [20, 'آداب طالب حلقة القرآن: الجد في الحفظ، حسن الخلق، تعليم القرآن، وختم المجلس بالدعاء.', 'آداب تعليم وتعلم؛ لا قاعدة تجويد تطبيقية.', []],
];

$existing = [];
foreach (is_file($progressPath) ? (file($progressPath, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
    $r = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    $existing[(int) ($r['pdf_page'] ?? 0)] = $r;
}
foreach (file($dir.'/textbook-page-extraction-audit.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    $r = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    if (($r['visual_reviewed'] ?? false) && isset($r['pdf_page'])) {
        $page = (int) $r['pdf_page'];
        $existing[$page] ??= [
            'pdf_page' => $page,
            'printed_page' => $page,
            'review_status' => 'visual_review_complete',
            'review_batch' => 'ft1c-exception-pages-prior-batch',
            'content_summary' => $r['visual_review_note'] ?? 'Previously visually reviewed; see page coverage report.',
            'training_eligible' => false,
            'training_ineligibility' => 'Visual page triage does not by itself establish a training label or rights clearance.',
        ];
    }
}
foreach ($batch as [$page, $summary, $classification, $refs]) {
    $existing[$page] = [
        'pdf_page' => $page,
        'printed_page' => $page,
        'review_status' => 'visual_review_complete',
        'review_batch' => 'ft1c-visual-batch-001',
        'image' => sprintf('page-review-images/ft1c-batch-001/page-%03d-%03d.png', $page, $page),
        'content_summary' => $summary,
        'tajweed_classification' => $classification,
        'visible_quran_references' => $refs,
        'references_match_status' => 'references_only; not occurrence-level Tajweed labels',
        'training_eligible' => false,
        'training_ineligibility' => 'Book-derived material remains rights-held; this batch contains no validated Tajweed occurrence labels.',
        'reviewed_at_utc' => gmdate('c'),
    ];
}
ksort($existing);
file_put_contents($progressPath, implode("\n", array_map($json, array_values($existing)))."\n");

$coveragePath = $dir.'/textbook-page-coverage.md';
$coverage = (string) file_get_contents($coveragePath);
$marker = "\n## Visual review batches\n";
if (! str_contains($coverage, $marker)) {
    $coverage .= $marker."\n### Batch 001 — PDF pages 13–20\n\n";
    $coverage .= "All eight pages were rendered from the local PDF at 130 DPI and visually reviewed. They cover Quran definition/structure and recitation/learning etiquette. These pages contain Quran citations, but the cited verses are not annotated as Tajweed occurrences in this material. No rule labels, amounts, or occurrence decisions were inferred from the citations. Per-page notes and references are in `textbook-visual-review-progress.jsonl`.\n";
} else {
    $coverage = preg_replace('/\n### Batch 001 — PDF pages 13–20[\s\S]*?(?=\n### Batch |\z)/', "\n### Batch 001 — PDF pages 13–20\n\nAll eight pages were rendered from the local PDF at 130 DPI and visually reviewed. They cover Quran definition/structure and recitation/learning etiquette. These pages contain Quran citations, but the cited verses are not annotated as Tajweed occurrences in this material. No rule labels, amounts, or occurrence decisions were inferred from the citations. Per-page notes and references are in `textbook-visual-review-progress.jsonl`.\n", $coverage) ?? $coverage;
}
file_put_contents($coveragePath, $coverage);

$reportPath = $dir.'/ft1c-local-pdf-continuation-report.md';
$report = (string) file_get_contents($reportPath);
$report = preg_replace('/\n## Visual review continuation[\s\S]*$/', '', $report) ?? $report;
$report .= "\n## Visual review continuation\n\n- Completed a new visual review batch: PDF pages 13–20 (8 pages), rendered directly from the local PDF at 130 DPI. Page notes and visible references are saved in `textbook-visual-review-progress.jsonl`; no previously recorded pages were revisited by design.\n- These pages are introductory/recitation-etiquette material. Quran citations on them were recorded as references only; they were not treated as Tajweed occurrence labels. No amounts, exceptions, or catalog mappings were inferred where the pages did not state them.\n- Current individual example inventory remains 12 visually transcribed phrase groups from pages 59–60. A full individual example inventory across all 320 pages is not complete.\n- The existing 549-row FT-1B dataset passes structural/provenance/leakage validation, but no source has yet been confirmed as cleared for the proposed training use. Therefore, the number of rows currently cleared for an actual training experiment is **0**; 549 are retained preliminary candidates, not a rights-cleared training set.\n";
file_put_contents($reportPath, $report);

$manifestPath = $dir.'/dataset-manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
$manifest['textbook_integration']['visual_review_batches']['ft1c-visual-batch-001'] = ['pages'=>range(13,20),'page_count'=>8,'dpi'=>130,'classification'=>'introductory Quran definition and recitation/learning etiquette; no Tajweed occurrence labels'];
$manifest['textbook_integration']['visual_reviewed_page_count_unique'] = count($existing);
$manifest['textbook_integration']['visual_review_progress'] = 'textbook-visual-review-progress.jsonl';
$manifest['textbook_integration']['training_rows_cleared_for_experiment'] = 0;
$manifest['textbook_integration']['existing_549_rows_status'] = 'structurally_validated_preliminary_candidates; rights not cleared for training use';
foreach (['textbook-page-coverage.md','textbook-visual-review-progress.jsonl','ft1c-local-pdf-continuation-report.md'] as $file) {
    $manifest['output_hashes'][$file] = hash_file('sha256', $dir.'/'.$file);
}
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

fwrite(STDOUT, 'FT1C_VISUAL_BATCH=PASS pages=8 unique_reviewed_pages='.count($existing).' cleared_training_rows=0'.PHP_EOL);
