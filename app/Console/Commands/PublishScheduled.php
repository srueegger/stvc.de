<?php

namespace App\Console\Commands;

use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use App\Publishing\Publishable;
use App\Support\SiteCache;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Throwable;

#[Signature('stvc:publish-scheduled')]
#[Description('Veröffentlicht geplante Inhalte, deren Zeitpunkt erreicht ist')]
class PublishScheduled extends Command
{
    /**
     * Publishable models.
     *
     * @var list<class-string<Model&Publishable>>
     */
    private const MODELS = [Article::class, Episode::class, Character::class, ArchivePage::class];

    /**
     * Exit code is FAILURE if at least one item could not be released; the
     * remaining items are still processed and each failure is reported.
     */
    public function handle(PublicationWorkflow $workflow): int
    {
        // Seiten-Cache: eine Versionserhoehung fuer den ganzen Lauf statt einer pro Inhalt.
        return SiteCache::deferred(fn (): int => $this->releaseDue($workflow));
    }

    private function releaseDue(PublicationWorkflow $workflow): int
    {
        $count = 0;
        $failed = 0;

        foreach (self::MODELS as $model) {
            $due = $model::query()
                ->where('status', PublicationStatus::Scheduled->value)
                ->where('published_at', '<=', now())
                ->lazyById();

            foreach ($due as $item) {
                try {
                    $workflow->release($item);
                    $count++;
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                    $this->error("{$model} #{$item->getKey()}: {$e->getMessage()}");
                }
            }
        }

        $this->info("{$count} Inhalte veröffentlicht.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
