<?php

namespace App\Enums;

enum AssistantIntent: string
{
    case GeneralTajweed = 'general_tajweed';
    case VerseOrWordQuestion = 'verse_or_word_question';
    case RuleExplanation = 'rule_explanation';
    case QuranLookup = 'quran_lookup';
    case WaslWaqf = 'wasl_waqf';
    case FollowUp = 'follow_up';
    case PlatformUsage = 'platform_usage';
    case Ambiguous = 'ambiguous';
    case Unsupported = 'unsupported';
    case OutOfScope = 'out_of_scope';
}
