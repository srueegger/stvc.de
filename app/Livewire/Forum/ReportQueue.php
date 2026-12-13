<?php

namespace App\Livewire\Forum;

use App\Forum\Moderation\ModerationLog;
use App\Forum\OpenReports;
use App\Forum\ReportStatus;
use App\Models\ForumReport;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /forum/moderation/meldungen: open reports from the forums the viewer moderates, oldest
 * first. "Erledigt" and "Verwerfen" close a report; both are logged. Only for members who
 * moderate at least one forum (otherwise 403).
 */
class ReportQueue extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    public ?string $status = null;

    public function mount(): void
    {
        abort_unless(OpenReports::available($this->user()), 403);
    }

    public function paginationView(): string
    {
        return 'pagination.site-livewire';
    }

    public function resolve(int $report): void
    {
        $this->close($report, ReportStatus::Resolved, 'report-resolved', 'Die Meldung ist erledigt.');
    }

    public function dismiss(int $report): void
    {
        $this->close($report, ReportStatus::Dismissed, 'report-dismissed', 'Die Meldung ist verworfen.');
    }

    public function render(): View
    {
        $reports = $this->reports();

        // The last reports of the last page were closed: back to the page before.
        if ($reports->isEmpty() && $reports->currentPage() > 1) {
            $this->setPage($reports->lastPage());
            $reports = $this->reports();
        }

        return view('livewire.forum.report-queue', ['reports' => $reports])->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: 'Meldungen',
                description: 'Offene Meldungen aus den Foren, die du moderierst.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => 'Meldungen', 'url' => null],
                ],
            ),
        ]);
    }

    /** @return LengthAwarePaginator<int, ForumReport> */
    private function reports(): LengthAwarePaginator
    {
        return OpenReports::query($this->user())
            ->with(['post.thread.forum', 'post.author.media', 'reporter'])
            ->oldest()
            ->oldest('id')
            ->paginate(self::PER_PAGE);
    }

    /** Only open reports of forums the viewer moderates; anything else answers 404. */
    private function close(int $id, ReportStatus $status, string $event, string $message): void
    {
        $moderator = $this->user();

        $report = DB::transaction(function () use ($moderator, $id, $status): ForumReport {
            $report = OpenReports::query($moderator)->lockForUpdate()->find($id);

            abort_if($report === null, 404);

            $report->forceFill([
                'status' => $status,
                'handled_by_id' => $moderator->id,
                'handled_at' => now(),
            ])->save();

            return $report;
        });

        ModerationLog::record($moderator, $event, $report, [
            'report_id' => $report->id,
            'post_id' => $report->post_id,
        ]);

        $this->status = $message;
    }

    private function user(): User
    {
        /** @var User $user route group "member" */
        $user = Auth::user();

        return $user;
    }
}
