<?php

namespace App\Console\Commands;

use App\Services\AiKnowledge\KnowledgeSnapshot;
use App\Services\AiKnowledge\SemanticSidecarValidator;
use Illuminate\Console\Command;

final class ValidateAiKnowledge extends Command
{
    protected $signature = 'ai-knowledge:validate';

    protected $description = 'Validate pinned Quran and Tajweed Pilot knowledge sources without writing data';

    public function handle(KnowledgeSnapshot $snapshot, SemanticSidecarValidator $semanticSidecar): int
    {
        $result = $snapshot->validate();
        $sidecarResult = $semanticSidecar->validate($snapshot);

        $this->line('Read-only knowledge snapshot validation');
        foreach ($result['sources'] as $name => $source) {
            $this->line(sprintf(
                'Source %-10s %s%s',
                $name,
                strtoupper($source['status'] ?? 'unknown'),
                isset($source['sha256']) ? ' sha256='.$source['sha256'] : (isset($source['code']) ? ' ('.$source['code'].')' : ''),
            ));
        }

        $this->line(sprintf(
            'Quran: %d surahs, %d numbered verses',
            $result['quran']['surah_count'],
            $result['quran']['verse_count'],
        ));
        $this->line(sprintf(
            'Pilot: %d verses, %d candidates',
            $result['pilot']['verse_count'],
            $result['pilot']['candidate_count'],
        ));
        $this->line('Reviewer decisions: '.json_encode($result['pilot']['decision_counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line('Review statuses: '.json_encode($result['pilot']['review_status_counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line(sprintf(
            'Catalog: %d topics, %d categories, %d hukums, %d rules; all rule statuses: %s; referenced rule statuses: %s',
            $result['catalog']['topic_count'],
            $result['catalog']['category_count'],
            $result['catalog']['hukum_count'],
            $result['catalog']['rule_count'],
            json_encode($result['catalog']['rule_status_counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($result['catalog']['referenced_rule_status_counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ));
        $this->line(sprintf(
            'Potentially eligible (suitable + stable + structurally valid): %d; exclusions: %s',
            $result['eligibility']['eligible_count'],
            json_encode($result['eligibility']['excluded_counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ));
        $this->line(sprintf(
            'Semantic sidecar: %s; records: %d; classes: %s%s',
            strtoupper($sidecarResult['status']),
            $sidecarResult['record_count'],
            json_encode($sidecarResult['class_counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            isset($sidecarResult['sha256']) ? '; sha256='.$sidecarResult['sha256'] : '',
        ));

        foreach ($result['warnings'] as $warning) {
            $this->warn('WARNING: '.$warning);
        }
        foreach ($result['errors'] as $error) {
            $details = array_diff_key($error, array_flip(['source', 'code', 'message']));
            $this->error(sprintf(
                'ERROR [%s/%s] %s%s',
                $error['source'],
                $error['code'],
                $error['message'],
                $details === [] ? '' : ' '.json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ));
        }
        foreach ($sidecarResult['errors'] as $error) {
            $this->error(sprintf(
                'ERROR [sidecar/%s] %s%s',
                $error['code'],
                $error['message'],
                isset($error['candidate_id']) ? ' Candidate: '.$error['candidate_id'].'.' : '',
            ));
        }

        if (! $result['valid'] || ! $sidecarResult['valid']) {
            return self::FAILURE;
        }

        $this->info('PASS: pinned sources, Pilot structure, and semantic sidecar are valid. No database access or writes were performed.');

        return self::SUCCESS;
    }
}
