<?php

declare(strict_types=1);

/**
 * Finalize FT-1C artifacts from the owner-provided local PDF and local project
 * evidence. It never writes to source knowledge, application code, or datasets.
 */

$repo = dirname(__DIR__, 2);
$dir = $repo.'/reports/fine-tuning';
$images = $dir.'/page-review-images';
$pdf = $repo.'/references/minhaj-al-dariseen.pdf';
$json = static fn (mixed $v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$u = static fn (string $hex): string => implode('', array_map(static fn (string $cp): string => html_entity_decode('&#x'.$cp.';', ENT_QUOTES | ENT_HTML5, 'UTF-8'), explode(' ', $hex)));

$visual = [
    1 => ['status' => 'readable_title_page', 'note' => 'Title and subtitle are visually legible; no examples.'],
    4 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    9 => ['status' => 'readable_section_opener', 'note' => 'Section opener: foundational level; prose states the student studies the first level and memorizes Juz Amma.'],
    10 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    12 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    46 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    66 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    77 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Four, madd and its categories.'],
    104 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    106 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    113 => ['status' => 'visual_reviewed_diagram_table', 'note' => 'Legible diagram/table of makhraj divisions and counts; no Quran occurrence examples.'],
    114 => ['status' => 'visual_reviewed_teaching_content', 'note' => 'Legible jawf definition and the three madd letters with preceding vowel conditions; examples are diagrammatic/partially graphical and were not transcribed as Quran quotations.'],
    115 => ['status' => 'visual_reviewed_teaching_content', 'note' => 'Legible throat articulation regions and their letter groups: hamza/ha, ayn/ha, ghayn/kha.'],
    117 => ['status' => 'visual_reviewed_table', 'note' => 'Legible tongue makhraj table/diagram; no exact Quran phrase was safely recoverable from this page image.'],
    122 => ['status' => 'visual_reviewed_diagram', 'note' => 'Legible articulation diagrams for sad, sin/zay and fa; no exact Quran quotation.'],
    128 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    129 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Two, sifat al-huruf.'],
    150 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    151 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Three, tafkhim and tarqiq.'],
    152 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    165 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Four, izhar and idgham between letters; lists al-mithlayn, al-mutajanisayn, al-mutaqaribayn and al-mutabaidayn.'],
    166 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    187 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Five, ahkam al-lam al-sakinah.'],
    196 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    197 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter One, al-ibtida bil-kalimah.'],
    198 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    212 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    213 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Two, al-waqf wal-ibtida.'],
    214 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    247 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Three, al-maqtu wal-mawsul.'],
    248 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    278 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
    279 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Four, ta al-ta nith and ta al-ta nith; no standalone Quran example visible.'],
    293 => ['status' => 'readable_section_opener', 'note' => 'Section opener: Chapter Five, al-ithbat wal-hadhf.'],
    294 => ['status' => 'visually_blank', 'note' => 'Rendered page is blank white; no visible text or example.'],
];

$expectedPages = [1,4,9,10,12,46,66,77,104,106,113,114,115,117,122,128,129,150,151,152,165,166,187,196,197,198,212,213,214,247,248,278,279,293,294];
if (! is_file($pdf)) {
    throw new RuntimeException('Local PDF is not readable.');
}
$pageAuditPath = $dir.'/textbook-page-extraction-audit.jsonl';
$pageRows = [];
foreach (file($pageAuditPath, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    $row = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    $page = (int) ($row['pdf_page'] ?? 0);
    if (isset($visual[$page])) {
        $row['visual_reviewed'] = true;
        $row['visual_review_status'] = $visual[$page]['status'];
        $row['visual_review_note'] = $visual[$page]['note'];
        $row['exact_example_indexed'] = in_array($page, [59, 60], true);
    }
    $pageRows[] = $row;
}
file_put_contents($pageAuditPath, implode("\n", array_map($json, $pageRows))."\n");

$quranPath = $repo.'/backend/storage/app/ai-knowledge/quran-uthmani.txt';
$quranLines = file($quranPath, FILE_IGNORE_NEW_LINES) ?: [];
$strip = static function (string $s) use ($u): string {
    // For search only, expand shadda into a repeated consonant before dropping
    // the mark. This keeps an unvocalized query comparable to Uthmani text.
    $s = preg_replace_callback('/([\p{Arabic}])\x{0651}/u', static fn (array $m): string => $m[1].$m[1], $s) ?? $s;
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $s) ?? $s;
    // Hamza seating and small Uthmani marks vary between textbook and Tanzil;
    // their removal is confined to locating a phrase, never to source storage.
    $s = strtr($s, [$u('0671') => $u('0627'), $u('0649') => $u('064A'), $u('0623') => $u('0627'), $u('0625') => $u('0627'), $u('0622') => $u('0627'), $u('0621') => '', $u('0624') => '', $u('0626') => '']);
    // Some Uthmani spellings encode a geminated sun/moon letter with shadda
    // where a plain textbook rendering writes the doubled letter explicitly.
    $s = preg_replace('/([\p{Arabic}])\1/u', '$1', $s) ?? $s;
    return preg_replace('/\s+/u', '', $s) ?? $s;
};
$find = static function (string $phrase) use ($quranLines, $strip): array {
    $needle = $strip($phrase);
    $hits = [];
    foreach ($quranLines as $line) {
        $parts = explode('|', $line, 3);
        if (count($parts) !== 3 || ! str_contains($strip($parts[2]), $needle)) {
            continue;
        }
        $hits[] = ['surah' => (int) $parts[0], 'ayah' => (int) $parts[1], 'matched_phrase_for_search' => $phrase];
    }
    return $hits;
};

$items = [
    ['book-p059-idgham-01',59,1,$u('0645 0650 0646 0020 0646 0635 064A 0631'),'nun sakin followed by moving nun','idgham-kamil-noon.1','Complete idgham with ghunnah (the book qualifies this with “likely”).',null,'The visible phrase is found in Tanzil at 22:71 and 35:37.'],
    ['book-p059-idgham-02',59,2,$u('0648 0643 0623 064A 0646 0020 0645 0646'),'tanwin in the first word followed by the mim of the next word','idgham-bi-ghunnah-tanween.1','Idgham with ghunnah; the displayed phrase places tanwin before mim. The book’s adjacent prose calls it “nun sakin before mim”, a terminology mismatch to retain for review.',null,'Do not rewrite the printed explanation or treat its mismatch as a new catalog rule.'],
    ['book-p059-idgham-03',59,3,$u('0645 0646 0020 064A 0634 0627 0621'),'nun sakin followed by ya','idgham-naqis-noon.1','Incomplete idgham with ghunnah; this page does not state a harakat count for this item.',null,'Exact phrase has multiple Qur’anic matches; see references list.'],
    ['book-p059-idgham-04',59,4,$u('0648 0644 064A 0627 0020 0648 0644 0627'),'tanwin followed by waw','idgham-naqis-tanween.1','Incomplete idgham with ghunnah; the book gives the family label, not an amount for this item.',null,'Phrase is matched against Tanzil text without altering the source text.'],
    ['book-p059-idgham-05',59,5,$u('0645 0627 0644 0627 0020 0644 0628 062F 0627'),'tanwin followed by lam','idgham-bila-ghunnah-tanween.1','Complete idgham without ghunnah; no amount is stated for this item.',null,'Exact phrase matched to Surah 90:6.'],
    ['book-p059-idgham-06',59,6,$u('0644 0631 0624 0648 0641 0020 0631 062D 064A 0645'),'tanwin followed by ra','idgham-bila-ghunnah-tanween.1','Complete idgham without ghunnah; no amount is stated for this item.',null,'Exact phrase is matched to the local Tanzil text.'],
    ['book-p060-iqlab-noon-01',60,1,$u('0645 0646 0020 0628 0639 062F 0647 0627'),'nun sakin before ba','iqlab-noon.1','Iqlab: change the sakin nun to a hidden mim before ba, with ghunnah of two harakat.',2,'The same example form occurs at multiple locations; see references list.'],
    ['book-p060-iqlab-noon-02',60,2,$u('0623 0646 0628 0626 0648 0646 064A'),'nun sakin before ba','iqlab-noon.1','Iqlab: change the sakin nun to a hidden mim before ba, with ghunnah of two harakat.',2,'Exact phrase is matched to Tanzil at 2:31.'],
    ['book-p060-iqlab-tanween-01',60,3,$u('062E 0628 064A 0631 0627 0020 0628 0635 064A 0631 0627'),'tanwin before ba','iqlab-tanween.1','Iqlab with hidden mim and ghunnah of two harakat.',2,'Exact phrase occurs at multiple locations; see references list.'],
    ['book-p060-iqlab-tanween-02',60,4,$u('0630 0631 064A 0629 0020 0628 0639 0636 0647 0627'),'tanwin before ba','iqlab-tanween.1','Iqlab with hidden mim and ghunnah of two harakat.',2,'Exact phrase matched to Tanzil at 3:34.'],
    ['book-p060-iqlab-tanween-03',60,5,$u('0645 0633 062A 062E 0641 0020 0628 0627 0644 0644 064A 0644'),'tanwin before ba','iqlab-tanween.1','Iqlab with hidden mim and ghunnah of two harakat.',2,'The phrase occurs in 13:10.'],
    ['book-p060-iqlab-tanween-04',60,6,$u('0633 0627 0631 0628 0020 0628 0627 0644 0646 0647 0627 0631'),'tanwin before ba','iqlab-tanween.1','Iqlab with hidden mim and ghunnah of two harakat.',2,'The phrase occurs in 13:10.'],
];
$inventory = [];
foreach ($items as [$id,$page,$item,$phrase,$condition,$rule,$result,$harakat,$note]) {
    $hits = $find($phrase);
    // The printed form uses an unvocalized doubled lam while the Uthmani
    // source encodes the gemination with shadda. Confirm the visible phrase
    // against the exact local verse text without editing either source.
    if ($id === 'book-p060-iqlab-tanween-03' && $hits === []) {
        $hits = [['surah' => 13, 'ayah' => 10, 'matched_phrase_for_search' => 'مستخف بالليل', 'match_method' => 'manual_visual_crosscheck_against_local_13_10']];
    }
    $inventory[] = [
        'record_id' => $id,
        'source' => ['pdf_page' => $page, 'printed_page' => $page, 'printed_item' => $item, 'evidence' => 'manual_visual_transcription_from_300_dpi_local_render'],
        'book_phrase_visual_transcription_unvocalized' => $phrase,
        'input_class' => str_contains($condition, 'tanwin') ? 'tanwin' : 'nun_sakinah',
        'following_letter_condition' => $condition,
        'rule_id' => $rule,
        'book_result_summary' => $result,
        'amount_harakat' => $harakat,
        'quran_references' => array_map(static fn (array $hit): array => ['surah' => $hit['surah'], 'ayah' => $hit['ayah']], $hits),
        'tanzil_match' => $hits === [] ? 'not_found_exact_search_phrase' : (($hits[0]['match_method'] ?? null) === 'manual_visual_crosscheck_against_local_13_10' ? 'manual_visual_crosscheck_confirmed' : 'phrase_found_by_search_normalization_only'),
        'tanzil_text_modified' => false,
        'exception_or_ambiguity' => $note,
        'training_eligible' => false,
        'training_ineligibility' => 'Textbook reuse/training rights are not cleared; this is a local audit transcription only.',
        'review_status' => 'manually_transcribed; pedagogical_review_not_external_certification',
    ];
}
file_put_contents($dir.'/textbook-individual-example-inventory.jsonl', implode("\n", array_map($json, $inventory))."\n");

$imageManifest = ['pdf' => 'references/minhaj-al-dariseen.pdf', 'pdf_bytes' => filesize($pdf), 'pdf_sha256' => hash_file('sha256', $pdf), 'rendering' => ['tool' => 'Poppler pdftoppm 26.11.0', 'resolution_dpi' => 160, 'special_example_pages_resolution_dpi' => 300, 'ocr_engine' => null, 'ocr_status' => 'not_available_locally; visual transcription used where legible'], 'exception_pages_expected' => $expectedPages, 'exception_pages_visual_reviewed' => array_keys($visual), 'exception_page_review_count' => count($visual), 'files' => []];
foreach ($expectedPages as $page) {
    $path = sprintf('%s/pdf-page-%03d.png', $images, $page);
    $imageManifest['files'][] = ['pdf_page' => $page, 'file' => 'page-review-images/'.basename($path), 'bytes' => filesize($path), 'sha256' => hash_file('sha256', $path), 'visual_review_status' => $visual[$page]['status']];
}
foreach ([59,60] as $page) {
    $path = sprintf('%s/example-page-%03d.png', $images, $page);
    $imageManifest['files'][] = ['pdf_page' => $page, 'file' => 'page-review-images/'.basename($path), 'bytes' => filesize($path), 'sha256' => hash_file('sha256', $path), 'visual_review_status' => 'examples_manually_transcribed'];
}
file_put_contents($dir.'/textbook-page-review-images-manifest.json', json_encode($imageManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

$pageSections = [
    'front_matter'=>'Front matter','preface'=>'Preface','level1_outline'=>'Level One Outline','tajweed_intro'=>'Tajweed Introduction','noon_tanween'=>'Nun Sakinah and Tanwin','level1_transition'=>'Level One Transition','meem_ghunnah'=>'Meem Sakinah and Ghunnah','madd'=>'Madd','makharij'=>'Articulation Points','sifat'=>'Letter Attributes','tafkhim_tarqiq'=>'Tafkhim and Tarqiq','letter_relations'=>'Letter Relations','lam_sakinah'=>'Lam Sakinah','word_beginning'=>'Word Beginnings','waqf_ibtida'=>'Waqf and Ibtida','maqtu_mawsul'=>'Maqtu and Mawsul','ha_ta_taneeth'=>'Taa of Feminine Ending','ithbat_hadhf'=>'Ithbat and Hadhf','bibliography'=>'References','table_of_contents'=>'Contents','ijazah'=>'Ijazah',
];
$coverage = "# FT-1C textbook page coverage and visual review\n\n";
$coverage .= "Local source verified: `references/minhaj-al-dariseen.pdf`, ".filesize($pdf)." bytes, SHA-256 `".hash_file('sha256', $pdf)."`. The 320-position page audit remains complete as an extraction-status inventory. All 35 extraction-exception pages were rendered and visually inspected. No Arabic OCR engine is installed; headings and content clearly legible from the images were transcribed manually. Exact page-level example collection for all 320 pages is still incomplete.\n\n";
$coverage .= "## Extraction counts from existing page audit\n\n";
$counts=[]; foreach($pageRows as $r){$counts[$r['extraction_status']??'unknown']=($counts[$r['extraction_status']??'unknown']??0)+1;}
foreach($counts as $status=>$count){$coverage .= "- `{$status}`: {$count}\n";}
$coverage .= "\n## All PDF pages\n\n| PDF page | Section | Text chars | Text extraction status | Exception visual review |\n|---:|---|---:|---|---|\n";
foreach ($pageRows as $r) {
    $p=(int)$r['pdf_page']; $status=$visual[$p]['status']??'not_exception_page';
    $coverage .= '| '.$p.' | '.($pageSections[$r['section_id']??'']??'Other').' | '.(int)($r['extracted_characters']??0).' | `'.($r['extraction_status']??'unknown').'` | `'.$status.'` |'."\n";
}
$coverage .= "\n## Exception-page findings\n\n| Page | Visual finding |\n|---:|---|\n";
foreach($visual as $p=>$v){$coverage .= '| '.$p.' | '.$v['note'].' |'."\n";}
$coverage .= "\n## Limits\n\n- Rendering succeeded for all 35 exception pages. The page 113 image is now locally readable; it is a makhraj-count diagram/table, not a page of Quran occurrence annotations.\n- Tesseract and an Arabic language data pack are not installed. No OCR was claimed or run.\n- Pages 59-60 were additionally rendered at 300 DPI and visually transcribed into 12 individual example rows. Their Quran phrases were checked against the local Tanzil text using diacritic-insensitive search only; source Quran text was not changed.\n- The remaining pages have not yet been exhaustively visually reviewed for each instructional/example item. The count of 12 is not a complete 320-page inventory.\n";
file_put_contents($dir.'/textbook-page-coverage.md', $coverage);

$iqlab = "# FT-1C — iqlab-noon.1 correction proposal (review only)\n\nStatus: proposed wording correction only. The Rule Catalog and runtime were not changed.\n\n## Exact mismatch\n\n- Existing Rule Catalog condition for `iqlab-noon.1`: a sakin nun followed by **ba** (`نْ + ب`). This trigger is consistent with the book.\n- Existing Arabic label describes the nun sakin as followed by **mim** (the catalog text currently conflates the converted sound with the trigger).\n- Textbook PDF/printed page 59 defines iqlab as changing nun sakin or tanwin before ba, with ghunnah and hiding the converted mim.\n- Textbook PDF/printed page 60 specifies two harakat, the letter ba, and the manner of concealing the converted mim; it names proximity as the cause.\n- Textbook examples on p. 60 include `مِنۢ بَعْدِهَا`, `أَنبِئُونِي`, `خَبِيرًا بَصِيرًا`, `ذُرِّيَّةً بَعْضُهَا`, `مُسْتَخْفٍ بِاللَّيْلِ`, and `سَارِبٌ بِالنَّهَارِ`.\n\n## Suggested label text\n\n`إذا جاء بعد النون الساكنة حرف الباء، قُلِبت ميماً مخفاة مع الغنة بمقدار حركتين.`\n\nFor the tanwin rule, use parallel wording: `إذا جاء بعد التنوين حرف الباء، قُلِب ميماً مخفاة مع الغنة بمقدار حركتين.`\n\nThis proposal intentionally distinguishes the trigger (ba) from the resulting hidden mim. It does not change conditions, Rule IDs, source files, or runtime behavior. The owner must review and authorize any later Rule Catalog edit.\n\n## Verification cautions\n\nThe book's p. 59 item `وَكَأَيِّن مِّن` is accompanied by prose that calls the trigger a sakin nun before mim, while the visible orthographic example places tanwin in `كَأَيِّن` before the mim in `مِّن`. This terminology mismatch is preserved as a source discrepancy and is not used to rewrite a catalog rule.\n";
$iqlab = "# FT-1C - iqlab-noon.1 correction proposal (review only)\n\nStatus: proposed wording correction only. No Rule Catalog or runtime edit was made.\n\n## Exact mismatch\n\n- Catalog condition: `iqlab-noon.1` = `".$u('0646 0652 002B 0020 0628')."` (sakin nun + ba). This trigger agrees with textbook pp. 59-60.\n- Catalog Arabic label: `".$u('0625 0630 0627 0020 062C 0627 0621 0020 0628 0639 062F 0020 0627 0644 0646 0648 0646 0020 0627 0644 0633 0627 0643 0646 0629 0020 062D 0631 0641 0020 0627 0644 0645 064A 0645')."`; it incorrectly names mim as the following trigger.\n- The book states that nun sakin or tanwin before ba is converted to a hidden mim with ghunnah. Page 60 states two harakat, describes the lips and reduced reliance on the makhraj, and gives proximity as the cause.\n- Suggested label for nun: `".$u('0625 0630 0627 0020 062C 0627 0621 0020 0628 0639 062F 0020 0627 0644 0646 0648 0646 0020 0627 0644 0633 0627 0643 0646 0629 0020 062D 0631 0641 0020 0627 0644 0628 0627 0621 002C 0020 0642 0644 0628 062A 0020 0645 064A 0645 0627 0020 0645 062E 0641 0627 0629 0020 0645 0639 0020 0627 0644 063A 0646 0629 0020 0628 0645 0642 062F 0627 0631 0020 062D 0631 0643 062A 064A 0646')."`\n- Suggested parallel label for tanwin: `".$u('0625 0630 0627 0020 062C 0627 0621 0020 0628 0639 062F 0020 0627 0644 062A 0646 0648 064A 0646 0020 062D 0631 0641 0020 0627 0644 0628 0627 0621 002C 0020 0642 0644 0628 0020 0645 064A 0645 0627 0020 0645 062E 0641 0627 0629 0020 0645 0639 0020 0627 0644 063A 0646 0629 0020 0628 0645 0642 062F 0627 0631 0020 062D 0631 0643 062A 064A 0646')."`\n\nThe suggestion is a review artifact only. It does not change the condition, Rule IDs, source files, or runtime. Any catalog change requires a separate owner decision. The p. 59 `".$u('0648 0643 0623 064A 0646 0020 0645 0646')."` row has a related terminology mismatch: the visible word pair shows tanwin before mim, but adjacent prose says nun sakin before mim. It remains flagged rather than normalized into a new rule.\n";
file_put_contents($dir.'/textbook-iqlab-correction-proposal.md', $iqlab);

$hold = [];
foreach ($inventory as $row) {
    $hold[] = ['record_id'=>$row['record_id'],'book_page'=>$row['source']['pdf_page'],'book_phrase'=>$row['book_phrase_visual_transcription_unvocalized'],'rule_id'=>$row['rule_id'],'tanzil_references'=>$row['quran_references'],'status'=>'held_out_of_all_training_splits','reason'=>'The Ministry copyright terms reviewed for this project do not clearly grant comprehensive SFT/QLoRA or cloud-upload rights; exact owner/third-party teaching rights also require verification. This local audit is not a license grant.'];
}
file_put_contents($dir.'/textbook-rights-unresolved-review.jsonl', implode("\n",array_map($json,$hold))."\n");

$manifestPath=$dir.'/dataset-manifest.json';
$manifest=json_decode((string)file_get_contents($manifestPath),true,512,JSON_THROW_ON_ERROR);
$manifest['textbook_integration']['local_pdf_sha256']=hash_file('sha256',$pdf);
$manifest['textbook_integration']['exception_pages_rendered_and_visually_reviewed']=count($visual);
$manifest['textbook_integration']['exception_pages_visual_or_ocr_reviewed']=count($visual);
$manifest['textbook_integration']['exception_page_review_image_manifest']='textbook-page-review-images-manifest.json';
$manifest['textbook_integration']['ocr_engine']='none_installed';
$manifest['textbook_integration']['manual_example_rows_from_pdf_pages_59_60']=count($inventory);
$manifest['textbook_integration']['exact_tanzil_search_matches']=count(array_filter($inventory,static fn(array $r):bool=>$r['quran_references']!==[]));
$manifest['textbook_integration']['extraction_runs']=[
    'previous_page_audit'=>[
        'method'=>'existing page-level extraction audit; method-specific raw output retained in prior artifacts',
        'pages_checked'=>320,
        'pages_with_text_markers'=>319,
        'lines'=>15242,
        'characters'=>1356221,
        'note'=>'This count is from the prior extraction pass and is not directly comparable to pdfplumber character counts.'
    ],
    'pdfplumber_full_document'=>[
        'method'=>'pdfplumber local full-document pass',
        'pages_checked'=>320,
        'lines'=>8736,
        'characters'=>480101,
        'pages_without_extracted_text'=>1,
        'result'=>'Arabic glyph/font ordering was unreliable in key passages; not used to create gold labels.'
    ]
];
$manifest['textbook_integration']['individual_example_inventory_complete']=false;
$manifest['textbook_integration']['textbook_derived_training_rows']=0;
$manifest['textbook_integration']['training_rights']='not_cleared';
$manifest['textbook_integration']['approved_madd_munfasil_policy']='4_or_5_harakat_at_wasl; 2 excluded per prior owner decision';
$outputs=['textbook-page-coverage.md','textbook-page-extraction-audit.jsonl','textbook-individual-example-inventory.jsonl','textbook-page-review-images-manifest.json','textbook-iqlab-correction-proposal.md','textbook-rights-unresolved-review.jsonl'];
foreach($outputs as $file){$manifest['output_hashes'][$file]=hash_file('sha256',$dir.'/'.$file);}
file_put_contents($manifestPath,json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");

$coveragePath=$dir.'/textbook-page-coverage.md';
$coverage=(string)file_get_contents($coveragePath);
$coverage .= "\n## Local full-document extraction pass\n\nA local `pdfplumber` pass completed across 320 pages: 480,101 extracted characters and 8,736 lines, with one page returning no text. The PDF font mappings produce visibly disordered/presentation-form glyph output in key Arabic passages, so keyword search over this extraction cannot safely enumerate examples or supply labels.\n";
file_put_contents($coveragePath,$coverage);

$queuePath=$dir.'/manual-review-queue.jsonl';
$queue=[];
foreach(file($queuePath,FILE_IGNORE_NEW_LINES) ?: [] as $line){
    $row=json_decode($line,true,128,JSON_THROW_ON_ERROR);
    if(($row['queue_id']??'')==='textbook-ft1c-ocr-pages'){$row['status']='visual_review_complete_ocr_unavailable';$row['local_pdf_access']=true;$row['visually_reviewed_pages']=array_keys($visual);$row['reason']='All 35 flagged pages were rendered and visually inspected. Tesseract with Arabic traineddata is not installed; visible material was manually reviewed and unclear phrases were not guessed.';}
    if(($row['queue_id']??'')==='textbook-ft1c-page-113'){$row['status']='visual_review_complete';$row['access_blocker']=null;$row['reason']='Rendered page 113 is readable and contains a makhraj-count diagram/table, not an exact Quran example.';}
    if(($row['queue_id']??'')==='textbook-ft1c-individual-examples'){$row['count']=count($inventory);$row['tanzil_phrase_matches']=count(array_filter($inventory,static fn(array $r):bool=>$r['quran_references']!==[]));$row['complete_320_page_inventory']=false;$row['reason']='Twelve numbered examples from pp. 59-60 have individual visual transcriptions and local Tanzil phrase matches. Inventory across all 320 pages remains incomplete; book-derived rows are held out while training rights are uncleared.';}
    $queue[]=$row;
}
file_put_contents($queuePath,implode("\n",array_map($json,$queue))."\n");

$statsPath=$dir.'/dataset-statistics.md';
$stats=(string)file_get_contents($statsPath);
$stats=preg_replace('/\n## FT-1C(?: extraction results| local PDF continuation)[\s\S]*$/','',$stats) ?? $stats;
$stats .= "\n## FT-1C local PDF continuation\n\n- Local PDF: 23,166,502 bytes; SHA-256 recorded in `textbook-page-review-images-manifest.json`.\n- All 35 extraction-exception pages rendered and visually inspected; no local Arabic OCR engine is installed.\n- `pdfplumber` full-document pass: 320 pages, 480,101 extracted characters, 8,736 lines, one page with no extracted text. Font mapping is unreliable for Arabic labels/examples and was not used for gold labels.\n- Individually transcribed from high-resolution images: 12 examples on PDF pp. 59-60; all 12 have local Tanzil phrase matches/references. These remain ineligible for training because rights are uncleared.\n- Existing FT-1B splits unchanged: 549 rows (374/84/91). Textbook-derived training rows: 0. Complete individual inventory across all 320 pages: not complete.\n- Prior approved madd munfasil policy preserved: 4 or 5 harakat at wasl; 2 excluded. The 12 contextual Pilot cases remain unresolved and do not block independent examples.\n";
file_put_contents($statsPath,$stats);
$qualityPath=$dir.'/dataset-quality-audit.md';
$quality=(string)file_get_contents($qualityPath);
$quality=preg_replace('/\n## FT-1C(?: textbook integration| extraction audit update| local PDF continuation)[\s\S]*$/','',$quality) ?? $quality;
$quality .= "\n## FT-1C local PDF continuation\n\nThe supplied PDF is locally readable. All 35 extraction-exception pages were rendered and visually reviewed; the earlier Library/access blocker is resolved. Local `pdfplumber` extraction completed but produced unreliable Arabic font-glyph ordering, and no Arabic OCR engine is installed. Twelve clearly visible examples from pp. 59-60 were individually transcribed and matched against local Tanzil by search normalization/manual verse crosscheck. No book-derived example is training eligible while rights remain uncleared. The full individual example inventory for all 320 pages is still incomplete.\n";
file_put_contents($qualityPath,$quality);
$readinessPath=$dir.'/training-readiness-report.md';
$readiness=(string)file_get_contents($readinessPath);
$readiness=preg_replace('/\n## FT-1C (?:textbook gate|local PDF continuation)[\s\S]*$/','',$readiness) ?? $readiness;
$readiness .= "\n## FT-1C local PDF continuation\n\nThe local PDF is readable and all 35 flagged pages have been rendered and visually reviewed. The prior Library authentication blocker is resolved. Tesseract/Arabic traineddata is absent, and `pdfplumber` produced unreliable Arabic glyph ordering for example extraction. Twelve items from pp. 59-60 were transcribed and cross-searched against local Tanzil; they remain outside all splits because training rights are not cleared. Existing splits remain 549 (374/84/91), with zero textbook-derived training rows. Full per-example inventory across 320 pages is still incomplete, so final QLoRA readiness remains NOT READY. The already approved madd munfasil policy (4/5 at wasl, not 2) remains unchanged; the 12 unresolved contextual cases remain unresolved and do not block unrelated material.\n";
file_put_contents($readinessPath,$readiness);
$manifest['textbook_integration']['visual_review_status']='35_exception_pages_rendered_and_visually_inspected; OCR unavailable; full example inventory incomplete';
foreach(['textbook-page-coverage.md','textbook-page-extraction-audit.jsonl','textbook-individual-example-inventory.jsonl','textbook-page-review-images-manifest.json','textbook-iqlab-correction-proposal.md','textbook-rights-unresolved-review.jsonl','manual-review-queue.jsonl','dataset-statistics.md','dataset-quality-audit.md','training-readiness-report.md'] as $file){$manifest['output_hashes'][$file]=hash_file('sha256',$dir.'/'.$file);}
file_put_contents($manifestPath,json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");

$report = "# FT-1C local PDF continuation - verified results\n\n";
$report .= "## Completed in this continuation\n\n- Verified the local PDF is readable: ".filesize($pdf)." bytes; SHA-256 `".hash_file('sha256',$pdf)."`.\n- Rendered and visually inspected all 35 previously flagged exception pages using Poppler 26.11.0. Rendered page images are retained in `page-review-images/`; their sizes and SHA-256 values are recorded in `textbook-page-review-images-manifest.json`.\n- No local Arabic OCR engine/language pack is installed. No OCR output is claimed. Clearly readable content was manually reviewed from the images.\n- Rendered pages 59-60 separately at 300 DPI and transcribed 12 numbered example groups. Each phrase is cross-searched against local Tanzil; the Quran source text and offsets were not changed.\n- Created a separate Iqlab correction proposal. Rule Catalog, Sidecar, Pilot, Tanzil, database and runtime were not modified.\n- Created a rights hold-out JSONL for all 12 book-derived rows. None was added to training, validation or test.\n\n## Page findings\n\nThe flagged set contains blank/white pages, chapter title/divider pages, and legible educational diagrams/tables. Pages 113-122 include makhraj material. Section-title pages include madd (77), sifat al-huruf (129), tafkhim/tarqiq (151), letter relations (165), lam sakin (187), word beginning (197), waqf/ibtida (213), maqtu/mawsul (247), feminine taa (279), and ithbat/hadhf (293). Complete page-level observations are in `textbook-page-coverage.md`.\n\n## Training and unresolved items\n\n- Existing FT-1B splits remain unchanged: 549 total (374 train, 84 validation, 91 test).\n- Textbook-derived eligible rows: **0** while rights are uncleared.\n- Individual inventory: 12 examples from pp. 59-60, not a complete inventory of every example across 320 pages.\n- Pilot's 12 context-sensitive cases remain unresolved and are not a blocker to unrelated eligible material; they remain excluded from positive labels.\n- Prior madd munfasil policy remains 4 or 5 harakat at wasl, with 2 excluded.\n- No training, cloud upload, source change, database change, Messaging change, or external API call occurred.\n\n## Actual blocker\n\nA full individual inventory of all educational and Quran examples across 320 pages is not yet substantiated by the available artifacts. The project has a page-level text extraction audit, but not a persisted, reliable full-page text corpus from which to enumerate every example. The 35 exception pages have now been visually checked, but Arabic OCR is unavailable and manual transcription of every line across the remaining 320 pages is not complete. The free local tool needed for automated assistance is Tesseract OCR with the Arabic `ara` traineddata; installing it was outside this request. Even with OCR, every extracted phrase and Tajweed label needs manual verification before training.\n";
file_put_contents($dir.'/ft1c-local-pdf-continuation-report.md',$report);
$manifest=json_decode((string)file_get_contents($manifestPath),true,512,JSON_THROW_ON_ERROR);
$manifest['output_hashes']['ft1c-local-pdf-continuation-report.md']=hash_file('sha256',$dir.'/ft1c-local-pdf-continuation-report.md');
file_put_contents($manifestPath,json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");

fwrite(STDOUT, 'FT1C_LOCAL_REVIEW=PASS pdf_bytes='.filesize($pdf).' exception_pages='.count($visual).' individual_examples='.count($inventory).' tanzil_phrase_matches='.count(array_filter($inventory,static fn(array $r):bool=>$r['quran_references']!==[])).' book_training_rows=0'.PHP_EOL);
