<?php

declare(strict_types=1);

/** Finalize a non-training FT-1C audit using only local project evidence. */
$repo = dirname(__DIR__, 2);
$dir = $repo.'/reports/fine-tuning';
$manifestPath = $dir.'/dataset-manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
$sidecar = json_decode((string) file_get_contents($repo.'/backend/storage/app/ai-knowledge/tajweed-semantic-sidecar-v1.json'), true, 512, JSON_THROW_ON_ERROR);
$encode = static fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

$sectionTitles = [
    'front_matter' => 'الصفحات التمهيدية', 'preface' => 'المقدمة', 'level1_outline' => 'فهرس المستوى الأول',
    'tajweed_intro' => 'مدخل إلى علم التجويد', 'noon_tanween' => 'النون الساكنة والتنوين',
    'level1_transition' => 'فهرس المستوى الثاني', 'meem_ghunnah' => 'الميم والنون المشددتان والغنة',
    'madd' => 'المد: أحكامه وأنواعه', 'makharij' => 'الحروف وأقسامها ومخارجها وألقابها',
    'sifat' => 'صفات الحروف', 'tafkhim_tarqiq' => 'التفخيم والترقيق', 'letter_relations' => 'العلاقة بين الحروف',
    'lam_sakinah' => 'اللامات الساكنة', 'word_beginning' => 'البدء بالكلمة', 'waqf_ibtida' => 'الوقف والابتداء',
    'maqtu_mawsul' => 'المقطوع والموصول', 'ha_ta_taneeth' => 'هاء التأنيث وتاء التأنيث',
    'ithbat_hadhf' => 'الإثبات والحذف', 'bibliography' => 'أهم المراجع والمصادر',
    'table_of_contents' => 'فهرس الموضوعات', 'ijazah' => 'الإجازة',
];
$indexPath = $dir.'/textbook-source-index.json';
$index = json_decode((string) file_get_contents($indexPath), true, 256, JSON_THROW_ON_ERROR);
$index['title'] = 'منهاج الدارسين لترتيل الكتاب المبين';
$index['subtitle'] = 'الطبعة السادسة، 2024';
$index['edition'] = 'الطبعة السادسة 2024';
$index['publisher'] = 'وزارة الأوقاف والشؤون والمقدسات الإسلامية الأردنية';
$index['sections'] = array_map(static function (array $section) use ($sectionTitles): array {
    $section['title'] = $sectionTitles[$section['id']] ?? 'غير مفهرس';
    return $section;
}, $index['sections'] ?? []);
file_put_contents($indexPath, json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

$pageAudit = [];
foreach (file($dir.'/textbook-page-extraction-audit.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    $row = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
    $row['section_title'] = $sectionTitles[$row['section_id'] ?? ''] ?? 'غير مفهرس';
    $pageAudit[] = $row;
}
$pageMarkdown = "# تغطية صفحات الكتاب\n\n**نطاق الفحص:** جرى تمرير جميع 320 موضعاً في PDF عبر استخراج النص من Library؛ ظهرت علامات نصية لـ319 صفحة. هذا جرد استخراج وفهرسة أبواب، وليس مراجعة علمية لكل قاعدة أو مثال. أرقام الصفحات المطبوعة أدناه مؤقتة من صفحة PDF رقم 5 فصاعداً، ويجب مطابقتها بصرياً حيث يلزم.\n\n- صفحات نصها طبيعي: 285.\n- صفحات جزئية: 7.\n- صفحات قليلة النص المستخرج: 23.\n- صفحات مشوشة ترميزياً: 4.\n- الصفحة 113: صورة فقط دون نص مستخرج.\n- لم يحول أي نص مستخرج إلى وسم تدريبي.\n\n| صفحة PDF | الصفحة المطبوعة (مؤقتة) | الباب/القسم | حالة الاستخراج | مراجعة بصرية |\n|---:|---:|---|---|---|\n";
foreach ($pageAudit as $row) {
    $page = (int) $row['pdf_page'];
    $print = $row['printed_page_provisional'] ?? null;
    $pageMarkdown .= '| '.$page.' | '.($print === null ? '—' : $print).' | '.($row['section_title'] ?? 'غير مفهرس').' | '.($row['extraction_status'] ?? 'غير معروف').' | لا |'."\n";
}
$pageMarkdown .= "\n## الصفحات الـ35 ذات الاستثناءات\n\n- قليلة النص: `4, 10, 12, 46, 66, 104, 106, 128, 129, 150, 151, 152, 166, 187, 196, 197, 198, 212, 214, 248, 278, 293, 294`.\n- جزئية: `1, 9, 77, 165, 213, 247, 279`.\n- مشوشة: `114, 115, 117, 122`.\n- صورة دون نص مستخرج: `113`.\n\n## استخراج النص الكامل ومؤشرات الأمثلة\n\nأعاد الاستخراج الكامل 15,242 سطراً و1,356,221 محرفاً عبر 16 نافذة قراءة، مع 319 علامة صفحة. ظهر 6,844 مقطعاً من محارف العرض القرآني غير المتحقق منها في 234 صفحة؛ لم تُعامل هذه المقاطع كنص قرآني موثوق لأن تحويل الخط/الترميز لم يُثبت. مؤشرات البحث النصي: 46 موضعاً لعبارات سؤال، و7 لكلمة مثال، و2 لكلمة تطبيق، و23 لكلمة مرتبطة بمرجع قرآني. هذه أعداد hits وليست جرداً كاملاً للأمثلة.\n\n## سبب تعذر المعالجة البصرية وOCR المحلي\n\nأعاد وضع الصفحات صورة للصفحة 113، لكن بيئة التنفيذ لم تسلّم ملف الصورة كبيانات قابلة للقراءة. فشل نقل PDF من Library محلياً بمصادقة النقل، وعرض متصفح PDF الرسمي سطحاً فارغاً. الأمر `tesseract` غير مثبت/غير متاح؛ الموجود `pdftoppm` فقط ولا يوجد ملف PDF محلي لتشغيله عليه. لذلك لم تُجرَ مراجعة بصرية أو OCR ناجح للصفحات الـ35، ولم تُصحح النصوص المشوشة بالتخمين.\n\n## الجرد الفردي المتاح\n\n`textbook-individual-example-inventory.jsonl` يسجل 12 مجموعة تطبيق مرقمة ظهرت في النص القابل للقراءة في الصفحتين 59-60: ستة بنود إدغام وستة أمثلة إقلاب (مثالان للنون الساكنة وأربعة للتنوين). تعذر استعادة الكلمات/الآيات من رموز الخط ولم تتم مطابقتها مع Tanzil؛ لذلك سجلها مرشحاً فردياً غير مؤهل لا تدريبياً. بقية الأبواب لها تغطية صفحات ومؤشرات استخراج فقط، وليست جرداً فردياً مكتملاً.\n";
file_put_contents($dir.'/textbook-page-coverage.md', $pageMarkdown);

$contextIds = [
    '108:3:raa-tafkheem.1:21', '109:6:izhar-shafawi-meem.1:4:1', '109:6:izhar-shafawi-meem.1:4:3',
    '110:1:raa-tafkheem.1:57:2', '113:1:tafkheem-rank-5-relative-jazari.1:68:4', '113:2:raa-tarqeeq.1:6:1',
    '113:2:tafkheem-rank-2-jazari.1:18:3', '113:3:raa-tarqeeq.1:8:1', '113:4:raa-tarqeeq.1:8:1',
    '113:5:raa-tarqeeq.1:8:1', '114:4:raa-tarqeeq.1:6', '114:5:raa-tarqeeq.1:28',
];
$contextRows = [];
foreach ($contextIds as $id) {
    $record = $sidecar['records'][$id] ?? [];
    $outcome = ($record['approved_contextual_outcomes'] ?? [])[0] ?? [];
    $contextRows[] = [
        'candidate_id' => $id,
        'surah' => $record['text_anchors']['surah_number'] ?? null,
        'ayah' => $record['text_anchors']['ayah_number'] ?? null,
        'target_text' => $record['text_anchors']['target_text'] ?? null,
        'target_span' => $record['text_anchors']['target_span'] ?? null,
        'catalog_rule_id' => $outcome['catalog_rule_id'] ?? null,
        'approval_status' => $outcome['approval_status'] ?? null,
        'source_statement' => $outcome['source_statement'] ?? null,
        'normalization_status' => $outcome['normalization_status'] ?? null,
        'harakat' => $outcome['harakat'] ?? null,
        'resolver_status' => 'unresolved',
        'missing_evidence' => [
            'No structured resolver condition corresponding to the verbatim outcome.',
            'No explicit per-candidate outcome/result mapping beyond the generic verbatim placeholder.',
            'No normalized waṣl/waqf/context fields; the source statement points to a ten-case table but gives no table row identifier.',
            'No explicit amount is supplied (harakat is null).',
            'No exact textbook example/page mapping to this Pilot target has been established.',
        ],
        'training_eligible' => false,
    ];
}
file_put_contents($dir.'/textbook-context-case-audit.jsonl', implode("\n", array_map($encode, $contextRows))."\n");

$conflictPath = $dir.'/knowledge-conflict-audit.md';
$conflicts = (string) file_get_contents($conflictPath);
$conflicts = preg_replace('/\| iqlab-noon\.1 \|[^\n]*\n/', '| iqlab-noon.1 | PDF/printed pp. 59-60: bāʾ (ب) is the trigger; the nūn/tanwīn is converted to a hidden mīm at bāʾ, with ghunnah of two ḥarakāt. | Catalog `case` is `نْ + ب`; the Arabic label says `إذا جاء بعد النون الساكنة حرف الميم`. | Trigger condition is consistent, but the label calls the converted output mīm the following trigger. This is a wording conflict, not a reason to change the rule trigger. | Owner review is needed before any catalog label edit. |' . "\n", $conflicts, 1) ?? $conflicts;
$conflicts = preg_replace('/\| Madd munfa[^\n]*\n/', '| Madd munfaṣil | PDF/printed p. 87: 4 ḥarakāt is foregrounded for al-Shāṭibiyyah; the note distinguishes 5 through al-Dānī/Taysīr and 2 through some Ṭayyibah routes. | Previously approved project policy remains 4 or 5 at waṣl and excludes 2. | Preserve the approved 4/5 policy; document the route distinction and do not re-open the approved decision. | No new owner decision needed. |' . "\n", $conflicts, 1) ?? $conflicts;
$conflicts = preg_replace('/\n## iqlab-noon\.1 exact condition check\n[\s\S]*$/', '', $conflicts) ?? $conflicts;
$conflicts .= "\n## iqlab-noon.1 exact condition check\n\nThe catalog bytes decode to the condition `نْ + ب` and label `إذا جاء بعد النون الساكنة حرف الميم`. The book's pp. 59-60 explicitly separate the bāʾ trigger from the converted hidden mīm and state two ḥarakāt of ghunnah. The implementation condition should remain the bāʾ trigger; the label should be reviewed separately before a source change. This phase made no such source edit.\n\n## Twelve contextual Sidecar records\n\nSee `textbook-context-case-audit.jsonl` for all 12 IDs, anchors, verbatim statements and missing structured evidence. Every resolver status remains `unresolved`; no amount, condition or outcome was inferred.\n";
file_put_contents($conflictPath, $conflicts);

$queuePath = $dir.'/manual-review-queue.jsonl';
$queue = [];
foreach (file($queuePath, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    $row = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    if (($row['queue_id'] ?? null) === 'textbook-ft1c-owner-decisions') {
        $row['decision_items'] = ['Review wording of iqlab-noon.1: bāʾ is the trigger, hidden mīm is the converted output', 'Keep the previously approved madd-munfaṣil 4/5 policy; route-qualify the 5-count in explanations without reopening the decision', 'Keep the 12 Sidecar contextual cases unresolved until structured per-candidate outcomes are supplied'];
        $row['reason'] = 'The book and catalog condition agree on bāʾ as trigger; the catalog label describes the converted mīm. No source or policy changed.';
    }
    if (($row['queue_id'] ?? null) === 'textbook-ft1c-examples') {
        $row['individual_inventory_file'] = 'textbook-individual-example-inventory.jsonl';
        $row['individually_indexed_extraction_candidates'] = 12;
        $row['complete_book_example_inventory'] = false;
        $row['reason'] = 'Twelve numbered candidates were separately indexed from pp. 59-60, but font glyphs prevented exact word recovery/Tanzil matching. The rest remain page-level ranges or search hits. The 35 exception pages require visual/OCR access.';
    }
    if (($row['queue_id'] ?? null) === 'textbook-ft1c-ocr-pages') {
        $row['access_blocker'] = 'The PDF could not be materialized from Library: Invoke-WebRequest returned Authentication failed. The page-113 image pointer did not provide readable pixels; tesseract is unavailable and no local PDF exists.';
        $row['reason'] = 'All 35 exception positions were catalogued from the available text pass, but visual/OCR review could not run. Do not repair the extracted text by guessing.';
    }
    if (($row['queue_id'] ?? null) === 'textbook-ft1c-page-113') {
        $row['access_blocker'] = 'Library returned an image pointer, not readable image pixels; local PDF transfer failed authentication.';
    }
    $queue[] = $row;
}
$queue = array_values(array_filter($queue, static fn (array $row): bool => ! in_array($row['queue_id'] ?? null, ['textbook-ft1c-individual-examples', 'textbook-ft1c-context-case-audit'], true)));
$queue[] = ['queue_id' => 'textbook-ft1c-individual-examples', 'category' => 'textbook_example_review', 'status' => 'open', 'inventory_file' => 'textbook-individual-example-inventory.jsonl', 'count' => 12, 'source_pages' => [59, 60], 'reason' => 'Individual extraction candidates only; exact Quran glyph mapping, references and Tanzil cross-check are unresolved; all remain ineligible for training.'];
$queue[] = ['queue_id' => 'textbook-ft1c-context-case-audit', 'category' => 'contextual_owner_evidence', 'status' => 'open', 'inventory_file' => 'textbook-context-case-audit.jsonl', 'count' => 12, 'reason' => 'All exact IDs are preserved and unresolved; normalized condition/outcome details are missing from the verbatim-only Sidecar statements.'];
file_put_contents($queuePath, implode("\n", array_map($encode, $queue))."\n");

$statsPath = $dir.'/dataset-statistics.md';
$stats = (string) file_get_contents($statsPath);
$stats = preg_replace('/\n## FT-1C extraction results\n[\s\S]*$/', '', $stats) ?? $stats;
$stats .= "\n## FT-1C extraction results\n\n- Whole-book text pass: 15,242 lines, 1,356,221 extracted characters, 319 page markers over 320 PDF pages.\n- 285 pages had normal text extraction; 35 pages are exceptions (23 sparse, 7 partial, 4 corrupt, 1 image-only).\n- 6,844 unverified presentation-form glyph runs were found on 234 pages; these were not treated as Quran text or labels.\n- Twelve numbered example groups from pp. 59-60 have individual provisional records. Exact glyph-to-word and Tanzil matching is still missing. No textbook-derived SFT rows were added.\n- Training dataset remains 549 rows (374/84/91), unchanged from FT-1B.\n";
file_put_contents($statsPath, $stats);
$qualityPath = $dir.'/dataset-quality-audit.md';
$quality = (string) file_get_contents($qualityPath);
$quality = preg_replace('/\n## FT-1C extraction audit update\n[\s\S]*$/', '', $quality) ?? $quality;
$quality .= "\n## FT-1C extraction audit update\n\nFull-text extraction continued despite unresolved reuse rights. A 320-position page audit and 12 provisional individual example records were added. Visual review/OCR of the 35 exception pages could not run because the source PDF could not be materialized locally, the page image was not delivered as readable pixels, and Tesseract was unavailable. The inventory is explicitly partial; none of the candidates is training eligible or a verified Tanzil match.\n";
file_put_contents($qualityPath, $quality);
$readinessPath = $dir.'/training-readiness-report.md';
$readiness = (string) file_get_contents($readinessPath);
$readiness = preg_replace('~\n## FT-1C extraction/access status\n[\s\S]*$~', '', $readiness) ?? $readiness;
$readiness .= "\n## FT-1C extraction/access status\n\nThe 320-page text pass completed and 12 numbered application/example groups were separately indexed from pp. 59-60. This is not a complete individual example inventory. The 35 exception pages (23 sparse, 7 partial, 4 OCR-corrupt and p. 113 image-only) remain visually unreviewed: signed Library materialization failed with `Authentication failed`, the page image was not returned as readable pixels, and Tesseract is unavailable. Exact Quran glyphs in the 12 candidate groups were not recovered or matched to Tanzil. Keep all 12 outside training. The existing 549-row dataset is unchanged and final training readiness remains NOT READY.\n";
file_put_contents($readinessPath, $readiness);

$manifest['textbook_integration']['individual_example_inventory'] = 'textbook-individual-example-inventory.jsonl';
$manifest['textbook_integration']['individual_example_candidates'] = 12;
$manifest['textbook_integration']['individual_example_inventory_complete'] = false;
$manifest['textbook_integration']['context_case_audit'] = 'textbook-context-case-audit.jsonl';
$manifest['textbook_integration']['contextual_cases_audited'] = count($contextRows);
$manifest['textbook_integration']['exception_pages_visual_or_ocr_reviewed'] = 0;
$manifest['textbook_integration']['training_rights'] = 'not_cleared';
$manifest['textbook_integration']['textbook_derived_training_rows'] = 0;
$manifest['textbook_integration']['runtime_rules_changed'] = false;
$manifest['textbook_integration']['knowledge_sources_changed'] = false;
$outputs = ['textbook-source-index.json', 'textbook-page-coverage.md', 'textbook-page-extraction-audit.jsonl', 'textbook-rule-mapping.jsonl', 'textbook-example-index.jsonl', 'textbook-individual-example-inventory.jsonl', 'textbook-context-case-audit.jsonl', 'knowledge-conflict-audit.md', 'training-license-audit.md', 'train.jsonl', 'validation.jsonl', 'test.jsonl', 'source-traceability.jsonl', 'manual-review-queue.jsonl', 'outside-pilot-review-queue.jsonl', 'dataset-quality-audit.md', 'dataset-statistics.md', 'training-readiness-report.md'];
foreach ($outputs as $file) {
    $manifest['output_hashes'][$file] = hash_file('sha256', $dir.'/'.$file);
}
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
fwrite(STDOUT, 'FT1C_FINALIZED pages=320 exception_pages=35 individual_candidates=12 contextual_audits='.count($contextRows).' training_rows=0'.PHP_EOL);
