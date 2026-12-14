<?php

namespace App\Points;

enum PointReason: string
{
    case ForumPost = 'forum_post';
    case ArticleComment = 'article_comment';
    case PollVote = 'poll_vote';
    case DailyVisit = 'daily_visit';
    case Reversal = 'reversal';
    case Adjustment = 'adjustment';
    case Bonus = 'bonus';

    public function label(): string
    {
        return match ($this) {
            self::ForumPost => 'Forenbeitrag',
            self::ArticleComment => 'Artikelkommentar',
            self::PollVote => 'Umfrage-Stimme',
            self::DailyVisit => 'Täglicher Besuch',
            self::Reversal => 'Rückbuchung',
            self::Adjustment => 'Korrektur',
            self::Bonus => 'Bonus',
        };
    }

    /** Only action points count toward the daily limit and are doubled in the happy hour. */
    public function countsTowardLimit(): bool
    {
        return match ($this) {
            self::ForumPost, self::ArticleComment, self::PollVote => true,
            default => false,
        };
    }
}
