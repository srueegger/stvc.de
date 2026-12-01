<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stvc:publish-scheduled')]
#[Description('Veröffentlicht geplante Inhalte, deren Zeitpunkt erreicht ist')]
class PublishScheduled extends Command
{
    /**
     * Publishable models (ArchivePage is added in Task 6).
     *
     * @var list<class-string>
     */
    private const MODELS = [Article::class, Episode::class, Character::class];

    public function handle(PublicationWorkflow $workflow): int
    {
        $count = 0;

        foreach (self::MODELS as $model) {
            $model::query()
                ->where('status', PublicationStatus::Scheduled->value)
                ->where('published_at', '<=', now())
                ->each(function ($item) use ($workflow, &$count) {
                    $workflow->release($item);
                    $count++;
                });
        }

        $this->info("{$count} Inhalte veröffentlicht.");

        return self::SUCCESS;
    }
}
