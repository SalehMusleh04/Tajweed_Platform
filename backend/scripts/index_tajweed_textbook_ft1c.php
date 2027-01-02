<?php

declare(strict_types=1);

/**
 * Build a page-level, non-verbatim index of the owner-provided 2024 Tajweed
 * textbook. This script does not import its prose into SFT files and never
 * changes knowledge sources or runtime rules.
 */
$repo = dirname(__DIR__, 2);
$out = $repo.'/reports/fine-tuning';
$catalogPath = $repo.'/backend/storage/app/ai-knowledge/quran-ws/tajweed-rules-v0.4.3.json';
$manifestPath = $out.'/dataset-manifest.json';
$queuePath = $out.'/manual-review-queue.jsonl';
if (! is_dir($out) || ! is_file($catalogPath) || ! is_file($manifestPath) || ! is_file($queuePath)) {
    throw new RuntimeException('Build the FT-1B dataset first; required local inputs are missing.');
}
$json = static fn (string $path): array => json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
$encode = static fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$catalog = $json($catalogPath);
$manifest = $json($manifestPath);
$rules = [];
foreach ($catalog['rules'] ?? [] as $rule) {
    if (is_array($rule) && is_string($rule['id'] ?? null)) {
        $rules[$rule['id']] = $rule;
    }
}
$unresolved = array_fill_keys($manifest['unresolved_rule_ids'] ?? [], true);

// These ranges and their section labels come from the book's printed table of
// contents (PDF pages 313-318), not from an inferred Tajweed rule.
$sections = [
    ['id' => 'front_matter', 'level' => null, 'title' => 'الغلاف وبيانات النشر', 'start' => 1, 'end' => 4],
    ['id' => 'preface', 'level' => null, 'title' => 'المقدمة', 'start' => 5, 'end' => 8],
    ['id' => 'level1_outline', 'level' => 1, 'title' => 'تمهيد المستوى الأول', 'start' => 9, 'end' => 10],
    ['id' => 'tajweed_intro', 'level' => 1, 'title' => 'مدخل إلى علم التجويد واللحن والاستعاذة والبسملة', 'start' => 11, 'end' => 46],
    ['id' => 'noon_tanween', 'level' => 1, 'title' => 'أحكام النون الساكنة والتنوين', 'start' => 47, 'end' => 65],
    ['id' => 'level1_transition', 'level' => 1, 'title' => 'فاصل وانتقال المستوى الأول', 'start' => 66, 'end' => 66],
    ['id' => 'meem_ghunnah', 'level' => 1, 'title' => 'أحكام الميم الساكنة والنون والميم المشددتين والغنة', 'start' => 67, 'end' => 76],
    ['id' => 'madd', 'level' => 1, 'title' => 'المد وأحكامه وأنواعه ومراتبه', 'start' => 77, 'end' => 104],
    ['id' => 'makharij', 'level' => 2, 'title' => 'الحروف وأقسامها ومخارجها وألقابها', 'start' => 105, 'end' => 130],
    ['id' => 'sifat', 'level' => 2, 'title' => 'صفات الحروف', 'start' => 131, 'end' => 150],
    ['id' => 'tafkhim_tarqiq', 'level' => 2, 'title' => 'التفخيم والترقيق', 'start' => 151, 'end' => 164],
    ['id' => 'letter_relations', 'level' => 2, 'title' => 'الإظهار والإدغام بين الحروف', 'start' => 165, 'end' => 186],
    ['id' => 'lam_sakinah', 'level' => 2, 'title' => 'أحكام اللامات الساكنة', 'start' => 187, 'end' => 198],
    ['id' => 'word_beginning', 'level' => 3, 'title' => 'البدء بالكلمة وهمزتا القطع والوصل', 'start' => 199, 'end' => 214],
    ['id' => 'waqf_ibtida', 'level' => 3, 'title' => 'الوقف والابتداء والسكت والروم والإشمام', 'start' => 215, 'end' => 248],
    ['id' => 'maqtu_mawsul', 'level' => 3, 'title' => 'المقطوع والموصول', 'start' => 249, 'end' => 280],
    ['id' => 'ha_ta_taneeth', 'level' => 3, 'title' => 'هاء التأنيث وتاء التأنيث', 'start' => 281, 'end' => 294],
    ['id' => 'ithbat_hadhf', 'level' => 3, 'title' => 'الإثبات والحذف', 'start' => 295, 'end' => 310],
    ['id' => 'bibliography', 'level' => null, 'title' => 'أهم المراجع والمصادر', 'start' => 311, 'end' => 312],
    ['id' => 'table_of_contents', 'level' => null, 'title' => 'فهرس الموضوعات للمستويات الثلاثة', 'start' => 313, 'end' => 318],
    ['id' => 'ijazah', 'level' => null, 'title' => 'إجازة في الكتاب', 'start' => 319, 'end' => 320],
];

$sparsePages = [4, 10, 12, 46, 66, 104, 106, 128, 129, 150, 151, 152, 166, 187, 196, 197, 198, 212, 214, 248, 278, 293, 294];
$partialPages = [1, 9, 77, 165, 213, 247, 279];
$ocrCorruptPages = [114, 115, 117, 122];
$imageOnlyPages = [113];
$pageRows = [];
for ($page = 1; $page <= 320; $page++) {
    $section = null;
    foreach ($sections as $candidate) {
        if ($page >= $candidate['start'] && $page <= $candidate['end']) {
            $section = $candidate;
            break;
        }
    }
    $status = match (true) {
        in_array($page, $imageOnlyPages, true) => 'image_only_text_not_extracted',
        in_array($page, $ocrCorruptPages, true) => 'ocr_corrupt_manual_visual_review',
        in_array($page, $sparsePages, true) => 'sparse_text_manual_check',
        in_array($page, $partialPages, true) => 'partial_text_check_against_page',
        default => 'text_extracted_not_scholarly_reviewed',
    };
    $pageRows[] = [
        'pdf_page' => $page,
        'printed_page' => $page >= 5 ? $page : null,
        'section_id' => $section['id'] ?? 'unmapped',
        'section_title' => $section['title'] ?? 'غير مفهرس من الفهرس',
        'level' => $section['level'] ?? null,
        'extraction_status' => $status,
        'training_eligible' => false,
        'review_note' => $status === 'text_extracted_not_scholarly_reviewed' ? null : 'Requires page-level human inspection before extracting any educational label.',
    ];
}

$pageMarkdown = "# Textbook Page Coverage\n\n**Scope:** all 320 PDF page positions were checked through Library text extraction, and the printed contents pages were read to map the major sections. This is an extraction/section index, not a scholarly review of every rule. Section ranges follow the printed table of contents (PDF pages 313-318). Printed page is provisionally aligned to PDF page from page 5 onward; verify against the page image where exact printed numbering matters.\n\n- Text marker extracted: 319/320 page positions.\n- Normal text extraction: 285 pages.\n- PDF page 113: image pointer only; text was not extracted.\n- Sparse extraction: ".count($sparsePages)." pages.\n- Partial extraction: ".count($partialPages)." pages.\n- OCR-corrupt extraction: ".count($ocrCorruptPages)." pages.\n- No extracted text was converted into a training label.\n\n| PDF page | Printed page (provisional) | Section | Extraction status | Training eligible |\n|---:|---:|---|---|---|\n";
foreach ($pageRows as $row) {
    $printed = $row['printed_page'] === null ? '—' : (string) $row['printed_page'];
    $pageMarkdown .= '| '.$row['pdf_page'].' | '.$printed.' | '.$row['section_title'].' | '.$row['extraction_status'].' | No |'."\n";
}
$pageMarkdown .= "\n## Page extraction exceptions\n\n- Sparse: `".implode(', ', $sparsePages)."`. Sparse does not mean blank; the page needs visual/text verification.\n- Partial: `".implode(', ', $partialPages)."`.\n- OCR-corrupt: `".implode(', ', $ocrCorruptPages)."`.\n- Image-only: `113`. The page was returned as an image asset by page-mode extraction and its contents were not visually transcribed.\n";
$pageMarkdown .= "\n## Full-text extraction and candidate markers\n\nThe Library full-text pass returned 15,242 lines and 1,356,221 extracted characters across 16 read windows. The extraction contained 319 page markers. It also produced 6,844 unverified Arabic presentation-form glyph runs on 234 pages; these are not counted as examples because the font mapping does not reliably recover the underlying Quranic characters. Text scanning found 46 explicit question markers, 7 example-word hits, 2 application-word hits, and 23 Quran-reference-word hits. These are search hits only, not a complete example count. No exact Qur'an/example text was promoted from these counters. See `textbook-page-extraction-audit.jsonl` for the 320 per-page counts and flags.\n\nVisual review could not be completed in this execution: Library materialization returned a signed URL but the local transfer failed authentication, and the official PDF browser viewer rendered a blank surface. The affected pages remain queued; no OCR correction is claimed.\n";
file_put_contents($out.'/textbook-page-coverage.md', $pageMarkdown);

$mappingSpecs = [
    ['concept_id' => 'noon_tanween', 'title' => 'النون الساكنة والتنوين', 'pages' => [49, 65], 'prefixes' => ['izhar-halqi-', 'idgham-bi-ghunnah-', 'idgham-bila-ghunnah-', 'idgham-kamil-', 'idgham-naqis-', 'iqlab-', 'ikhfa-haqiqi-', 'izhar-mutlaq'], 'conditions' => 'Book defines four outcomes, triggers, articulatory features and examples. Iqlab pp. 59-60 identifies ba as trigger and converted hidden meem as output with two-harakat ghunnah; catalog wording requires the owner clarification below. Exact rule-to-text mapping still needs review.'],
    ['concept_id' => 'meem_ghunnah', 'title' => 'الميم الساكنة والنون والميم المشددتان والغنة', 'pages' => [69, 76], 'prefixes' => ['idgham-shafawi-', 'ikhfa-shafawi-', 'izhar-shafawi-', 'noon-mushaddadah.', 'meem-mushaddadah.'], 'conditions' => 'Includes three meem outcomes and ghunnah descriptions; do not generalize amounts beyond the book conditions.'],
    ['concept_id' => 'madd', 'title' => 'المد وأنواعه ومقاديره', 'pages' => [80, 98], 'prefixes' => ['madd-', 'seven-alefs'], 'conditions' => 'Includes natural, connected, separate, silah, badal, iwad, leen and lazim families; waṣl/waqf and profile distinctions must be retained. Page 87 foregrounds 4 harakat for Shatibiyyah and notes 5 through al-Dani/Taysir and 2 through some Tayyibah routes; no existing project policy was changed.'],
    ['concept_id' => 'sifat_qalqalah', 'title' => 'صفات الحروف والقلقلة', 'pages' => [131, 150], 'prefixes' => ['qalqalah-'], 'conditions' => 'Book discusses articulation/performance and three qalqalah ranks; occurrence-level mapping is not implied.'],
    ['concept_id' => 'tafkhim_tarqiq', 'title' => 'التفخيم والترقيق والراء واللام والألف والغنة', 'pages' => [153, 164], 'prefixes' => ['tafkheem-', 'always-tarqeeq.', 'lam-jalalah-', 'raa-', 'alef-', 'ikhfa-ghunnah-'], 'conditions' => 'Contains ranks and contextual cases; all mapped conditions remain subject to current catalog state.'],
    ['concept_id' => 'letter_relations', 'title' => 'العلاقات بين الحروف: المتماثلان والمتجانسان والمتقاربان والمتباعدان', 'pages' => [167, 186], 'prefixes' => ['mutamathilain-', 'mutajanisain-'], 'conditions' => 'Book provides category distinctions, cases and exercises; no new engine condition is adopted.'],
    ['concept_id' => 'waqf_related', 'title' => 'الوقف والابتداء والسكت والروم والإشمام', 'pages' => [215, 248], 'prefixes' => [], 'related_prefixes' => ['madd-iwad.', 'madd-silah-sughra.', 'leen-waw.', 'leen-yaa.', 'madd-munfasil.'], 'conditions' => 'No direct general waqf Rule ID exists in the catalog; related IDs are references only, not a claim that the book section defines each catalog rule.'],
    ['concept_id' => 'word_beginning', 'title' => 'البدء بالكلمة وهمزتا القطع والوصل', 'pages' => [199, 214], 'prefixes' => [], 'conditions' => 'No direct catalog Rule ID for the full section.'],
    ['concept_id' => 'makharij', 'title' => 'مخارج الحروف وألقابها', 'pages' => [107, 129], 'prefixes' => [], 'conditions' => 'No direct catalog Rule ID for the full section.'],
    ['concept_id' => 'lam_sakinah', 'title' => 'اللامات الساكنة', 'pages' => [189, 198], 'prefixes' => [], 'conditions' => 'No direct catalog Rule ID for the full section.'],
    ['concept_id' => 'maqtu_mawsul', 'title' => 'المقطوع والموصول', 'pages' => [249, 280], 'prefixes' => [], 'conditions' => 'No direct catalog Rule ID for the full section.'],
    ['concept_id' => 'ha_ta_taneeth', 'title' => 'هاء التأنيث وتاء التأنيث', 'pages' => [281, 294], 'prefixes' => [], 'conditions' => 'No direct catalog Rule ID for the full section.'],
    ['concept_id' => 'ithbat_hadhf', 'title' => 'الإثبات والحذف', 'pages' => [295, 310], 'prefixes' => [], 'conditions' => 'No direct catalog Rule ID for the full section.'],
];
$mappingRows = [];
foreach ($mappingSpecs as $spec) {
    $direct = [];
    foreach ($rules as $id => $rule) {
        foreach ($spec['prefixes'] as $prefix) {
            if (str_starts_with($id, $prefix)) {
                $direct[$id] = ['catalog_status' => $rule['status'] ?? null, 'engine_condition_status' => isset($unresolved[$id]) ? 'unresolved' : (($rule['status'] ?? null) === 'stable' ? 'stable_executable_in_current_engine' : ($rule['status'] ?? 'unknown'))];
                break;
            }
        }
    }
    $related = [];
    foreach ($spec['related_prefixes'] ?? [] as $prefix) {
        foreach ($rules as $id => $rule) {
            if (str_starts_with($id, $prefix)) {
                $related[$id] = ['catalog_status' => $rule['status'] ?? null, 'engine_condition_status' => isset($unresolved[$id]) ? 'unresolved' : (($rule['status'] ?? null) === 'stable' ? 'stable_executable_in_current_engine' : ($rule['status'] ?? 'unknown'))];
            }
        }
    }
    $mappingRows[] = [
        'concept_id' => $spec['concept_id'],
        'book_concept' => $spec['title'],
        'pdf_pages' => ['start' => $spec['pages'][0], 'end' => $spec['pages'][1]],
        'printed_pages' => ['start' => $spec['pages'][0], 'end' => $spec['pages'][1]],
        'catalog_rule_ids' => $direct,
        'related_catalog_rule_ids' => $related,
        'match_status' => 'topic_crosswalk_from_contents_and_full_text; exact pedagogical conditions require human review',
        'contextual_conditions' => $spec['conditions'],
        'exceptions' => 'Not completely extracted into structured form; review each page and preserve all context before any label.',
        'review_status' => 'needs_human_review',
        'training_eligible' => false,
        'training_exclusion_reason' => 'Textbook reuse rights are not cleared; this mapping is an index only.',
    ];
}
file_put_contents($out.'/textbook-rule-mapping.jsonl', implode("\n", array_map($encode, $mappingRows))."\n");

$exampleSpecs = [
    ['concept_id' => 'intro', 'pages' => [13, 44], 'description' => 'Definitions, recitation ranks, introductory citations and review questions.'],
    ['concept_id' => 'noon_tanween', 'pages' => [51, 65], 'description' => 'Rule examples/tables and end-of-section questions.'],
    ['concept_id' => 'iqlab', 'pages' => [59, 60], 'description' => 'Iqlab definition, articulation, examples and practice.'],
    ['concept_id' => 'meem_ghunnah', 'pages' => [69, 76], 'description' => 'Meem rules, shaddah and ghunnah examples and questions.'],
    ['concept_id' => 'madd', 'pages' => [80, 98], 'description' => 'Madd definitions, conditions, measures, exceptions and examples.'],
    ['concept_id' => 'makharij', 'pages' => [107, 129], 'description' => 'Letter groups, makharij, exercises and examples.'],
    ['concept_id' => 'sifat_qalqalah', 'pages' => [131, 150], 'description' => 'Letter attributes and qalqalah categories/examples.'],
    ['concept_id' => 'tafkhim_tarqiq', 'pages' => [153, 164], 'description' => 'Ranks and context-sensitive examples.'],
    ['concept_id' => 'letter_relations', 'pages' => [167, 186], 'description' => 'Relations between adjacent letters with review exercises.'],
    ['concept_id' => 'lam_sakinah', 'pages' => [189, 198], 'description' => 'Lam classes and examples.'],
    ['concept_id' => 'word_beginning', 'pages' => [199, 214], 'description' => 'Hamzat al-qat and al-wasl cases, spelling examples and questions.'],
    ['concept_id' => 'waqf_ibtida', 'pages' => [215, 248], 'description' => 'Waqf classes, stopping, ibtida, rawm, ishmam and exercises.'],
    ['concept_id' => 'maqtu_mawsul', 'pages' => [249, 280], 'description' => 'Maqtu/mawsul training items.'],
    ['concept_id' => 'ha_ta_taneeth', 'pages' => [281, 294], 'description' => 'Waqf/wasl examples for ha/t marbuta.'],
    ['concept_id' => 'ithbat_hadhf', 'pages' => [295, 310], 'description' => 'Orthographic retention/deletion examples.'],
    ['concept_id' => 'references', 'pages' => [311, 312], 'description' => 'Bibliography/reference-list pages; reference-level review required.'],
];
$exampleRows = [];
foreach ($exampleSpecs as $spec) {
    $exampleRows[] = [
        'book_concept_id' => $spec['concept_id'],
        'pdf_pages' => ['start' => $spec['pages'][0], 'end' => $spec['pages'][1]],
        'printed_pages' => ['start' => $spec['pages'][0], 'end' => $spec['pages'][1]],
        'example_scope' => $spec['description'],
        'candidate_quran_references' => [],
        'exact_example_transcription' => 'not included in this index',
        'tanzil_crosscheck' => 'not completed; required before any Quran example can become a label',
        'review_status' => 'page_range_indexed_exact_examples_not_fully_extracted',
        'training_eligible' => false,
        'exclusion_reason' => 'Ministry reuse terms do not clearly authorize full textbook-derived training data; seek written permission before any final training use.',
    ];
}
file_put_contents($out.'/textbook-example-index.jsonl', implode("\n", array_map($encode, $exampleRows))."\n");

$sourceIndex = [
    'title' => 'منهاج الدارسين لترتيل الكتاب المبين',
    'subtitle' => 'أحكام التلاوة والتجويد للمستويات الثلاثة',
    'edition' => 'السادسة، مزيدة ومنقحة، 2024',
    'authors' => ['د. حاتم جميل السحيمات', 'توفيق إبراهيم ضمرة'],
    'publisher' => 'وزارة الأوقاف والشؤون والمقدسات الإسلامية الأردنية، مديرية التعليم الشرعي',
    'reading_profile' => ['riwayah' => 'Hafs an Asim', 'tariq' => 'Al-Shatibiyyah'],
    'page_count' => 320,
    'library_file_id' => 'libfile_8ceb856e05608191b602eb1c2af55970',
    'file_id' => 'file_00000000f29491f59c5539a2e24dc990',
    'file_size_bytes' => 23166502,
    'official_ministry_pdf_url' => 'https://www.awqaf.gov.jo/ebv4.0/root_storage/ar/eb_list_page/كتاب_منهاج_الدارسين_ط-6.pdf',
    'official_publisher_rights_url' => 'https://www.awqaf.gov.jo/AR/Pages/حقوق_النشر',
    'source_scope' => 'Primary pedagogical reference for this project; distinct from owner-reviewed Pilot occurrence decisions and from external scholarly certification.',
    'page_extraction' => ['positions_checked' => 320, 'text_markers_extracted' => 319, 'full_text_lines' => 15242, 'full_text_characters' => 1356221, 'normal_text_pages' => 285, 'image_only_pdf_pages' => [113], 'sparse_pages' => $sparsePages, 'partial_pages' => $partialPages, 'ocr_corrupt_pages' => $ocrCorruptPages, 'unverified_presentation_glyph_runs' => 6844, 'pages_with_unverified_presentation_glyphs' => 234, 'visual_review_status' => 'blocked_local_materialize_authentication_and_blank_browser_pdf_viewer', 'scholarly_page_review_complete' => false],
    'sections' => $sections,
    'training_use' => ['eligible_examples_added' => 0, 'rights_status' => 'not_cleared', 'reason' => 'The Ministry copyright policy allows personal/institutional non-commercial use and only small unchanged excerpts with source attribution; other uses require contacting the Ministry. It does not expressly authorize comprehensive SFT/QLoRA, cloud upload, or derivative weights.'],
    'method' => 'Full Library text extraction was processed in 1,000-line windows, and the book contents index was read. Sparse/corrupt/image-only pages are explicitly listed. Page and topic indexing is not a claim that every rule was independently reviewed.',
];
file_put_contents($out.'/textbook-source-index.json', json_encode($sourceIndex, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

$contextIds = [
    '108:3:raa-tafkheem.1:21', '109:6:izhar-shafawi-meem.1:4:1', '109:6:izhar-shafawi-meem.1:4:3',
    '110:1:raa-tafkheem.1:57:2', '113:1:tafkheem-rank-5-relative-jazari.1:68:4', '113:2:raa-tarqeeq.1:6:1',
    '113:2:tafkheem-rank-2-jazari.1:18:3', '113:3:raa-tarqeeq.1:8:1', '113:4:raa-tarqeeq.1:8:1',
    '113:5:raa-tarqeeq.1:8:1', '114:4:raa-tarqeeq.1:6', '114:5:raa-tarqeeq.1:28',
];
$queue = [];
foreach (file($queuePath, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    if (trim($line) === '') {
        continue;
    }
    $row = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    if (($row['queue_id'] ?? null) === 'context-unresolved-12') {
        $row['status'] = 'open';
        $row['count'] = 12;
        $row['candidate_ids'] = $contextIds;
        $row['reason'] = 'IDs were recovered from Sidecar approved_contextual_outcomes and confirmed by the DeterministicContextResolver test: all are verbatim-only contextual outcomes and resolve as unresolved even with supplied context. Keep them unlabeled; no interpretation was added.';
    }
    if (str_starts_with((string) ($row['queue_id'] ?? ''), 'textbook-ft1c-') || ($row['queue_id'] ?? null) === 'license-quran-ws-v0.4.3') {
        continue;
    }
    $queue[] = $row;
}
$queue = array_merge($queue, [
    ['queue_id' => 'textbook-ft1c-rights', 'category' => 'training_rights', 'status' => 'open', 'source' => 'منهاج الدارسين لترتيل الكتاب المبين, 6th edition 2024', 'reason' => 'Ministry policy does not clearly authorize comprehensive SFT/QLoRA, cloud upload, or derivative weights; obtain written permission before training use.'],
    ['queue_id' => 'license-quran-ws-v0.4.3', 'category' => 'training_rights', 'status' => 'open', 'source' => 'quran-ws/quran-tajweed v0.4.3', 'reason' => 'Current upstream repository lists CC BY 4.0, but preserve this gate until the exact pinned release license payload and third-party provenance are verified.'],
    ['queue_id' => 'textbook-ft1c-owner-decisions', 'category' => 'owner_decision', 'status' => 'open', 'decision_items' => ['iqlab-noon.1 label means trigger letter or converted output letter', 'madd-munfasil existing 4/5 policy: route qualification for the 5-harakat reading', '12 verbatim-only Sidecar cases remain unresolved unless separate structured owner decisions are approved'], 'reason' => 'No rule, source, Pilot state, or previously approved reading policy was changed while indexing the book.'],
    ['queue_id' => 'textbook-ft1c-page-113', 'category' => 'source_extraction', 'status' => 'open', 'source_pdf_page' => 113, 'visual_review_status' => 'blocked_local_materialize_authentication_and_blank_browser_pdf_viewer', 'reason' => 'Library text extraction has no text marker for this page; page mode returned an image pointer. The PDF could not be materialized locally (authentication failure), and the official browser viewer rendered blank. Inspect with a locally available PDF/OCR tool before indexing this page.'],
    ['queue_id' => 'textbook-ft1c-ocr-pages', 'category' => 'source_extraction', 'status' => 'open', 'sparse_pages' => $sparsePages, 'partial_pages' => $partialPages, 'ocr_corrupt_pages' => $ocrCorruptPages, 'visual_review_status' => 'blocked_local_materialize_authentication_and_blank_browser_pdf_viewer', 'full_text_lines_examined' => 15242, 'full_text_characters_examined' => 1356221, 'reason' => 'Full text was extracted, but sparse/partial/OCR-corrupt outputs were not visually verified. Do not infer exact conditions/examples from the 6,844 unverified font-glyph runs.'],
    ['queue_id' => 'textbook-ft1c-examples', 'category' => 'textbook_example_review', 'status' => 'open', 'pages' => array_map(static fn (array $row): array => ['concept_id' => $row['book_concept_id'], 'pdf_pages' => $row['pdf_pages']], $exampleRows), 'candidate_marker_stats' => ['question_marker_hits' => 46, 'example_word_hits' => 7, 'application_word_hits' => 2, 'quran_reference_word_hits' => 23, 'unverified_font_glyph_runs' => 6844], 'reason' => 'These are search hits only, not a complete individual example inventory. Exact example text and Quran references were not fully transcribed or matched against Tanzil; none are training labels.'],
    ['queue_id' => 'textbook-ft1c-rule-crosswalk', 'category' => 'knowledge_crosswalk', 'status' => 'open', 'mapping_rows' => count($mappingRows), 'reason' => 'Topic-to-catalog IDs are candidate crosswalks. Review exact definitions, conditions, exceptions and contextual semantics before proposing any owner decision or engine change.'],
]);
file_put_contents($queuePath, implode("\n", array_map($encode, $queue))."\n");

$conflicts = "# Knowledge Conflict Audit — FT-1C\n\nThe textbook is the primary pedagogical reference, but its text does not automatically replace owner decisions, Pilot review states, the Rule Catalog, or engine behavior. No source or runtime rule was changed.\n\n| Item | Book evidence | Existing project evidence | Assessment | Owner decision needed |\n|---|---|---|---|---|\n| iqlab-noon.1 | Printed pp. 59-60: the trigger is bā’; the nūn/tanwīn is realized as a hidden mīm with ghunnah, specified as two harakat. | Rule Catalog `case` says nūn sākinah + bā’; the Arabic label says the following letter is mīm. | The book separates trigger from converted output; the catalog label is ambiguous if read as the trigger. | Confirm the Arabic label means the converted output mīm rather than the trigger; any correction remains a separate change. |\n| Madd munfaṣil | Printed p. 87: the Shāṭibiyyah amount is listed as 4; the footnote distinguishes 5 via al-Dānī/Taysīr and 2 via some Ṭayyibah paths. | Previously approved project policy allows 4 or 5 and excludes 2. | Not a direct conflict if the existing 5-count is tied to the documented al-Dānī/Taysīr route; the book foregrounds 4 for the Shāṭibiyyah path. | Confirm whether the already-approved 5-count is intended in the project reading profile and should be explicitly route-qualified. |\n| Madd ṣilah ṣughrā | Printed p. 83: 2 at waṣl, stop with sukūn; exceptions and conditional prerequisites are documented. | `madd-silah-sughra.1/.2` remain among the 30 unresolved engine conditions. | The book contains relevant conditions/exceptions; no engine rule should be activated automatically. | Decide whether to authorize a later rule-condition proposal after page-by-page review. |\n| Rā’/tafkhīm/taqīq | Printed pp. 153-164 discuss ranks and contextual cases. | Catalog contains unresolved contextual raa/tfkhim entries; the 12 Sidecar records below are verbatim-only and ContextResolver keeps them unresolved. | Book coverage can guide human review but cannot settle the project's exact candidate outcomes by itself. | Preserve unresolved outcomes unless the owner approves a precise rule decision. |\n| Qalqalah | Printed p. 139 distinguishes small, medium and large ranks and discusses performance variation. | Existing catalog includes qalqalah rules; some are among unresolved/zero-hit cases. | Pedagogical description exists, but it does not validate any computed occurrence or candidate span. | Review the exact engine condition and occurrence scope; no new label. |\n| Twelve Sidecar contextual candidates | The textbook's teaching categories do not replace each candidate's approved local context. | Resolver test confirms these exact IDs remain `unresolved` because approved outcome statements are verbatim-only: `".implode('`, `', $contextIds)."`. | IDs are now recovered; no outcomes have been inferred. | Confirm they remain unresolved pending human interpretation or provide an approved structured outcome later. |\n| Excluded Kufuwan | No book statement is used to override the prior exclusion. | `112:4:madd-tabee-kalimi.2:22:3` is the single unsuitable Pilot candidate. | Exclusion remains unchanged. | None unless owner explicitly revises the Pilot decision in a separate review. |\n| Seven suitable-but-not-mapped Pilot candidates | Book chapters provide family-level instruction but not a substitute for a validated local occurrence mapping. | The seven remain excluded from positive dataset rows because their Rule Catalog conditions are unresolved. | `reviewer_decision=suitable` and `review_status=pending_review` are preserved; mapping failure remains the exclusion reason. | Review crosswalk/condition only; do not alter Pilot status in FT-1C. |\n";
$conflicts .= "\n## The 30 unresolved stable Rule Catalog conditions\n\nThe 30 conditions remain stable catalog entries but unresolved in the current project mapping; this report does not mark them executable, override any owner decision, or turn the book into an automatic label source.\n\n| Rule ID | Catalog status | Book pages | Review result |\n|---|---|---|\n";
foreach (array_keys($unresolved) as $ruleId) {
    $rule = $rules[$ruleId] ?? [];
    $safeId = str_replace('|', '\\|', $ruleId);
    $status = str_replace('|', '\\|', (string) ($rule['status'] ?? 'missing_from_catalog'));
    $sourcePages = str_starts_with($ruleId, 'qalqalah-') ? '139-140' : ((str_starts_with($ruleId, 'madd-') || str_starts_with($ruleId, 'seven-alefs')) ? '80-98' : '153-164');
    $finding = 'chapter discusses this family; condition remains unresolved and was not adopted';
    if (str_starts_with($ruleId, 'madd-munfasil')) {
        $finding = 'p. 87 distinguishes route amounts; existing owner policy remains unchanged';
    } elseif (str_starts_with($ruleId, 'madd-silah-sughra')) {
        $finding = 'p. 83 gives prerequisites/waṣl behavior; rule condition still needs structured review';
    }
    $finding = str_replace('|', '\\|', $finding);
    $conflicts .= '| `'.$safeId.'` | '.$status.' | PDF pp. '.$sourcePages.' | '.$finding.' |'."\n";
}
$conflicts .= "\n## Contextual IDs recovered from Sidecar\n\nAll 12 IDs below have verbatim-only approved contextual statements and remain unresolved in the Context Resolver test. They are listed for review only; the text of an outcome was not inferred.\n\n";
$conflicts .= implode("\n", array_map(static fn (string $id): string => '- `'.$id.'`', $contextIds))."\n";
file_put_contents($out.'/knowledge-conflict-audit.md', $conflicts);

$license = "# Training License Audit — FT-1C\n\n**Result: NOT CLEARED for comprehensive textbook-derived training, Colab upload, or derivative-weight distribution.** Local indexing/analysis is permitted to continue, but affected book material remains separated from `train.jsonl`, `validation.jsonl`, and `test.jsonl`.\n\n| Source | Verified terms/evidence | Training / upload conclusion |\n|---|---|---|\n| منهاج الدارسين, 6th ed. 2024 | The official Ministry of Awqaf copyright page says Ministry website contents, including files, are protected; it allows personal or institutional non-commercial access/printing and allows only small unchanged excerpts with clear Ministry attribution. For other uses it directs users to request authorization from the Ministry. | Full book-derived SFT/QLoRA examples and cloud upload are not clearly authorized. Obtain written permission; do not upload or use book-derived rows for final training meanwhile. |\n| Tanzil Quran text | Tanzil terms identify CC BY 3.0, require verbatim text, attribution/link/notice, and prohibit changing the text. | Keep Quran text verbatim and preserve provenance; derivative-weight/training scope still needs a rights determination. |\n| quran-ws v0.4.3 | The current upstream repository identifies CC BY 4.0 for corpus, annotations and editions and lists a v0.4.3 release. The exact pinned-tag license payload and third-party provenance were not independently verified from the local snapshot. | Current upstream terms are promising, but the pinned release still needs exact-version and provenance verification before final training/distribution approval. |\n| Pilot and Sidecar | Owner-reviewed decisions and local context; no standalone training/redistribution license file was found in the repository. | Keep local; no external upload or public distribution until rights are confirmed. |\n\nThe 549 existing FT-1B rows are retained unchanged. **Zero textbook-derived examples** were added to any split. The page/rule/example indexes are non-verbatim audit artifacts and each row is explicitly marked ineligible for training.\n\nSources: [Ministry copyright policy](https://www.awqaf.gov.jo/AR/Pages/حقوق_النشر); [official 2024 textbook record/PDF](https://www.awqaf.gov.jo/ebv4.0/root_storage/ar/eb_list_page/كتاب_منهاج_الدارسين_ط-6.pdf); [Tanzil text license](https://tanzil.net/docs/Text_License); [quran-ws license](https://github.com/quran-ws/quran-tajweed/blob/main/LICENSE).\n";
file_put_contents($out.'/training-license-audit.md', $license);

$qualityPath = $out.'/dataset-quality-audit.md';
$quality = (string) file_get_contents($qualityPath);
if (! str_contains($quality, '## FT-1C textbook integration')) {
    $quality .= "\n## FT-1C textbook integration\n\nThe 2024 Ministry textbook is indexed as the primary pedagogical source. All 320 PDF page positions were checked; 319 text markers were extracted and PDF p. 113 was image-only. Sparse, partial, and OCR-corrupt pages are listed in `textbook-page-coverage.md`. Topic and example page ranges are indexed, but individual examples have not all been transcribed or cross-checked against Tanzil. Because comprehensive training reuse is not cleared by the published Ministry terms, the training splits remain at 549 rows and include zero textbook-derived examples.\n";
    file_put_contents($qualityPath, $quality);
}
$statsPath = $out.'/dataset-statistics.md';
$stats = (string) file_get_contents($statsPath);
if (! str_contains($stats, 'Textbook-derived examples')) {
    $stats .= "\n- Textbook PDF page positions checked: 320; extracted text markers: 319; image-only page: 113.\n- Textbook-derived examples in train/validation/test: 0 (rights gate; indexes are separate and ineligible).\n";
    file_put_contents($statsPath, $stats);
}
$readinessPath = $out.'/training-readiness-report.md';
$readiness = (string) file_get_contents($readinessPath);
if (! str_contains($readiness, '## FT-1C textbook gate')) {
    $readiness .= "\n## FT-1C textbook gate\n\nThe Ministry's published copyright policy does not clearly authorize comprehensive SFT/QLoRA, Colab upload, or derivative weights. Written permission is required before textbook-derived data is eligible. All 320 PDF page positions were checked: 285 had normal text extraction, 7 partial extraction, 23 sparse extraction, 4 OCR-corrupt extraction, and PDF p. 113 was image-only. The exception pages need visual review before exact examples or labels are indexed. The 549 existing rows remain unchanged; zero textbook-derived rows were added, and the dataset is still NOT READY.\n";
    file_put_contents($readinessPath, $readiness);
}

$manifest['textbook_integration'] = [
    'source_index' => 'textbook-source-index.json',
    'page_coverage' => 'textbook-page-coverage.md',
    'page_extraction_audit' => 'textbook-page-extraction-audit.jsonl',
    'rule_mapping' => 'textbook-rule-mapping.jsonl',
    'example_index' => 'textbook-example-index.jsonl',
    'conflict_audit' => 'knowledge-conflict-audit.md',
    'license_audit' => 'training-license-audit.md',
    'pages_checked' => 320,
    'text_markers_extracted' => 319,
    'full_text_lines' => 15242,
    'full_text_characters' => 1356221,
    'normal_text_pages' => 285,
    'partial_text_pages' => $partialPages,
    'sparse_text_pages' => $sparsePages,
    'ocr_corrupt_pages' => $ocrCorruptPages,
    'image_only_pages' => [113],
    'unverified_presentation_glyph_runs' => 6844,
    'pages_with_unverified_presentation_glyphs' => 234,
    'explicit_question_marker_hits' => 46,
    'explicit_example_word_hits' => 7,
    'explicit_application_word_hits' => 2,
    'explicit_quran_reference_word_hits' => 23,
    'visual_review_status' => 'blocked_local_materialize_authentication_and_blank_browser_pdf_viewer',
    'textbook_derived_training_rows' => 0,
    'training_rights' => 'not_cleared',
    'runtime_rules_changed' => false,
    'knowledge_sources_changed' => false,
];
$manifest['version'] = 'ft1c-comprehensive-textbook-integration-index-1.0';
$outputs = ['textbook-source-index.json', 'textbook-page-coverage.md', 'textbook-page-extraction-audit.jsonl', 'textbook-rule-mapping.jsonl', 'textbook-example-index.jsonl', 'knowledge-conflict-audit.md', 'training-license-audit.md', 'train.jsonl', 'validation.jsonl', 'test.jsonl', 'source-traceability.jsonl', 'manual-review-queue.jsonl', 'outside-pilot-review-queue.jsonl', 'dataset-quality-audit.md', 'dataset-statistics.md', 'training-readiness-report.md'];
foreach ($outputs as $file) {
    $manifest['output_hashes'][$file] = hash_file('sha256', $out.'/'.$file);
}
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

fwrite(STDOUT, 'TEXTBOOK_INDEX=BUILT pdf_pages=320 text_markers=319 rule_mappings='.count($mappingRows).' example_sections='.count($exampleRows).' textbook_training_rows=0 rights=NOT_CLEARED'.PHP_EOL);
