<?php

namespace App\Publishing;

enum PublicationStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::InReview => 'Zur Prüfung',
            self::Scheduled => 'Geplant',
            self::Published => 'Veröffentlicht',
            self::Archived => 'Archiviert',
        };
    }
}
