<?php

namespace App\Services\AiAssistant;

use App\Services\AiKnowledge\KnowledgeSnapshot;

final class EvidenceAssembler
{
    public function __construct(
        private readonly KnowledgeSnapshot $snapshot,
        private readonly TajweedRuleCatalogService $ruleCatalog,
    ) {}

    public function assemble(array $reference, ?array $knowledge, array $platformFacts = [], array $catalogEntries = []): array
    {
        $data = $this->snapshot->retrievalData();
        $items = [];
        if (is_array($reference['verse'] ?? null)) {
            $verse = $reference['verse'];
            $items[] = [
                'evidence_id' => 'quran:'.$verse['surah_number'].':'.$verse['ayah_number'],
                'kind' => 'quran_verse',
                'surah_number' => $verse['surah_number'],
                'ayah_number' => $verse['ayah_number'],
                'text_uthmani' => $verse['text_uthmani'],
                'source_identity' => $data['identity'] ?? null,
            ];
        }
        foreach (($knowledge['results'] ?? []) as $result) {
            $occurrence = $result['occurrence'] ?? null;
            if (! is_array($occurrence) || ($occurrence['potentially_eligible'] ?? false) !== true) {
                continue;
            }
            $selected = $result['selected_outcome'] ?? null;
            $items[] = [
                'evidence_id' => 'pilot:'.$occurrence['candidate_id'],
                'kind' => 'reviewed_pilot_occurrence',
                'candidate_id' => $occurrence['candidate_id'],
                'surah_number' => $occurrence['surah_number'] ?? null,
                'ayah_number' => $occurrence['ayah_number'] ?? null,
                'rule_id' => $occurrence['rule']['id'] ?? null,
                'rule_name' => is_string($occurrence['rule']['id'] ?? null) ? $this->ruleCatalog->displayName($occurrence['rule']['id'], 'ar') : null,
                'rule_name_en' => is_string($occurrence['rule']['id'] ?? null) ? $this->ruleCatalog->displayName($occurrence['rule']['id'], 'en') : null,
                'rule_status' => $occurrence['rule']['status'] ?? null,
                'rule_label' => $occurrence['rule']['label'] ?? [],
                'reviewer_decision' => $occurrence['reviewer_decision'] ?? null,
                'review_status' => $occurrence['review_status'] ?? null,
                'target_text' => $occurrence['target_text'] ?? null,
                'span' => $occurrence['span'] ?? null,
                'word_text' => $occurrence['word_text'] ?? null,
                'word_span' => $occurrence['word_span'] ?? null,
                'context_status' => $result['resolution_status'] ?? 'unresolved',
                'selected_outcome' => is_array($selected) ? array_intersect_key($selected, array_flip(['result', 'harakat', 'context', 'catalog_rule_id', 'original_rule_applicability', 'approval_status'])) : null,
                'conditional_outcomes' => $result['conditional_outcomes'] ?? [],
            ];
        }
        foreach ($platformFacts as $fact) {
            $items[] = [
                'evidence_id' => $fact['id'],
                'kind' => 'platform_fact',
                'fact_id' => $fact['id'],
                'text' => $fact['content'] ?? null,
                'locale' => $fact['locale'] ?? null,
                'allowed_roles' => $fact['allowed_roles'] ?? [],
                'version' => $fact['version'] ?? null,
                'sources' => $fact['sources'] ?? [],
                'limitations' => $fact['limitations'] ?? null,
            ];
        }
        foreach ($catalogEntries as $entry) {
            $items[] = $entry;
        }

        return [
            'schema_version' => 'evidence-package-v1',
            'snapshot_identity' => $data['identity'] ?? null,
            'reading_profile' => ['riwayah' => 'Hafs an Asim', 'tariq' => 'Al-Shatibiyyah'],
            'coverage' => $knowledge['reference_scope'] ?? ($knowledge['coverage'] ?? null),
            'items' => $items,
            'limitations' => array_values(array_filter([
                ($knowledge['match_count'] ?? null) === 0 ? 'No eligible reviewed occurrence was found; this does not establish that a ruling is absent.' : null,
                in_array($knowledge['resolution_status'] ?? null, ['context_required', 'unresolved', 'excluded'], true) ? 'The reviewed context does not support a settled ruling.' : null,
                ($knowledge['reference_scope'] ?? null) === 'outside_pilot' ? 'Reviewed Tajweed occurrence coverage is limited to Surahs 108-114.' : null,
            ])),
        ];
    }
}
