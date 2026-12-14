<?php

namespace App\Livewire\Community;

use App\Community\Ratings\Ratings;
use App\Community\Ratings\RatingScale;
use App\Models\MemberRating;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Bewertung" section of an open profile: rounded average with its name, the opinions (10 per page,
 * newest first, ?meinungen=) and the form of the viewer. A confirmed member rates another, an existing
 * rating is prefilled and changed (E7). Admins delete opinions after a confirmation.
 */
class RateMember extends Component
{
    use WithPagination;

    public const PAGE_NAME = 'meinungen';

    #[Locked]
    public User $member;

    public string $score = '';

    public string $opinion = '';

    #[Locked]
    public ?int $deleting = null;

    #[Locked]
    public bool $hasRated = false;

    public bool $saved = false;

    public function mount(User $member): void
    {
        $this->member = $member;

        $viewer = $this->viewer();
        $existing = $viewer === null ? null : MemberRating::query()->where('rated_id', $member->id)->where('rater_id', $viewer->id)->first();

        if ($existing !== null) {
            $this->hasRated = true;
            $this->score = (string) $existing->score;
            $this->opinion = $existing->opinion;
        }
    }

    public function paginationView(): string
    {
        return 'pagination.site-livewire';
    }

    public function updated(): void
    {
        $this->saved = false;
    }

    public function save(): void
    {
        $viewer = $this->viewer();
        abort_if($viewer === null, 403);

        $this->saved = false;
        app(Ratings::class)->rate($viewer, $this->member, $this->score, $this->opinion);

        $this->resetErrorBag();
        $this->opinion = trim($this->opinion);
        $this->saved = true;
        $this->hasRated = true;
    }

    public function confirmDelete(int $rating): void
    {
        abort_unless($this->viewer()?->isForumAdmin(), 403);

        $this->deleting = MemberRating::query()->where('rated_id', $this->member->id)->whereKey($rating)->value('id');
    }

    public function abortDelete(): void
    {
        $this->deleting = null;
    }

    public function delete(): void
    {
        $viewer = $this->viewer();
        abort_unless($viewer?->isForumAdmin(), 403);

        $rating = $this->deleting === null ? null : MemberRating::query()->where('rated_id', $this->member->id)->find($this->deleting);
        $this->deleting = null;

        if ($rating !== null) {
            app(Ratings::class)->delete($viewer, $rating);

            if ($rating->rater_id === $viewer->id) {
                $this->hasRated = false;
            }
        }
    }

    public function render(): View
    {
        $viewer = $this->viewer();
        $member = $this->member;
        $ratings = $this->ratings();
        // The count comes from the paginator; only the average needs its own query.
        $average = $ratings->total() === 0 ? null : (float) $member->ratingsReceived()->avg('score');

        // The last opinion of the last page was deleted: back to the page before.
        if ($ratings->isEmpty() && $ratings->currentPage() > 1) {
            $this->setPage($ratings->lastPage(), self::PAGE_NAME);
            $ratings = $this->ratings();
        }

        return view('livewire.community.rate-member', [
            'count' => $ratings->total(),
            'rounded' => $average === null ? null : (int) max(RatingScale::MIN, min(RatingScale::MAX, round($average))),
            'ratings' => $ratings,
            'scale' => RatingScale::labels(),
            'viewer' => $viewer,
            'canRate' => $viewer !== null && $viewer->isVerifiedMember() && $viewer->id !== $member->id && app(Ratings::class)->canBeRated($member),
            'hasRated' => $this->hasRated,
            'isAdmin' => $viewer?->isForumAdmin() ?? false,
        ]);
    }

    /** @return LengthAwarePaginator<int, MemberRating> */
    private function ratings(): LengthAwarePaginator
    {
        return MemberRating::query()
            ->where('rated_id', $this->member->id)
            ->with(['rater.media'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate((int) config('stvc.points.page_sizes.opinions'), pageName: self::PAGE_NAME);
    }

    private function viewer(): ?User
    {
        /** @var User|null $viewer */
        $viewer = Auth::user();

        return $viewer;
    }
}
