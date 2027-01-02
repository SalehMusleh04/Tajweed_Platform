<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$dir = $root.'/reports/fine-tuning';
$source = json_decode((string) file_get_contents($root.'/backend/storage/app/ai-knowledge/quran-ws/tajweed-rules-v0.4.3.json'), true, 512, JSON_THROW_ON_ERROR);
$unresolved = array_fill_keys(json_decode((string) file_get_contents($dir.'/dataset-manifest.json'), true, 512, JSON_THROW_ON_ERROR)['unresolved_rule_ids'] ?? [], true);
$rules = array_values(array_filter($source['rules'] ?? [], static fn (array $r): bool => ($r['status'] ?? '') === 'stable' && ! isset($unresolved[$r['id'] ?? '']) && is_string($r['label']['ar'] ?? null) && is_string($r['case'] ?? null)));
usort($rules, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
$selected = array_slice($rules, 0, 60);
$drafts = [];
foreach ($selected as $rule) {
    $label = $rule['label']['ar'];
    $condition = $rule['case'];
    $id = $rule['id'];
    $base = [
        'status' => 'draft_for_owner_review',
        'review_required' => true,
        'contains_quran_text' => false,
        'source_basis' => 'local stable Rule Catalog entry; original project wording proposal; exact source license/version scope still under review',
        'source_rights_state' => 'not_cleared_for_training',
        'rule_id' => $id,
        'rule_label_source' => $label,
        'condition_source' => $condition,
        'amount' => null,
        'exception' => null,
        'waqf_wasl' => null,
        'owner_decision' => null,
    ];
    $drafts[] = $base + [
        'example_id' => 'ft2-draft-'.$id.'-condition',
        'question' => 'Explain the exact trigger represented by this Tajweed rule, without adding an occurrence or a duration.',
        'proposed_answer' => 'Draft explanation: the rule concerns the written/recited pattern '.$condition.'. Its applicability must be checked against the complete word and connection context; this card does not establish a Quran occurrence, a duration, or an exception.',
        'review_focus' => ['Arabic rule label','scope of pattern','condition wording','whether added context is correct'],
    ];
    $drafts[] = $base + [
        'example_id' => 'ft2-draft-'.$id.'-boundary',
        'question' => 'What must be checked before applying this rule to a learner’s example?',
        'proposed_answer' => 'Draft explanation: identify whether the learner’s letters and marks satisfy '.$condition.', then check the rule scope ('.$rule['scope'].') and the actual wasl/waqf context. Do not infer an amount or a Quranic ruling from this catalog condition alone.',
        'review_focus' => ['rule scope','wasl/waqf wording','whether abstention boundary is appropriate'],
    ];
}

$json = static fn (mixed $v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$jsonlPath = $dir.'/ft2-owner-review-drafts.jsonl';
file_put_contents($jsonlPath, implode("\n", array_map($json, $drafts))."\n");
$table = ["example_id\tfamily/rule\tquestion\tproposed_answer\tstatus\treview_focus"];
foreach ($drafts as $r) {
    $table[] = implode("\t", [$r['example_id'], $r['rule_label_source'].' ('.$r['rule_id'].')', $r['question'], $r['proposed_answer'], $r['status'], implode('; ', $r['review_focus'])]);
}
file_put_contents($dir.'/ft2-owner-review-table.tsv', implode("\n", $table)."\n");
$manifestPath = $dir.'/dataset-manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
$manifest['owner_review_drafts'] = ['path' => 'ft2-owner-review-drafts.jsonl', 'count' => count($drafts), 'status' => 'draft_for_owner_review', 'included_in_train_validation_test' => false, 'source_rights_cleared' => false, 'families' => count($selected)];
foreach (['ft2-owner-review-drafts.jsonl', 'ft2-owner-review-table.tsv'] as $file) {
    $manifest['output_hashes'][$file] = hash_file('sha256', $dir.'/'.$file);
}
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
fwrite(STDOUT, 'FT2_OWNER_REVIEW_DRAFTS='.count($drafts).' RULES='.count($selected).' TRAIN_SPLITS=UNCHANGED'.PHP_EOL);
