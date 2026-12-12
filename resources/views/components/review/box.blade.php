@props([
    'subject',
])
@php
    use App\View\ReviewFacts;

    /** @var \App\Models\ReviewSubject $subject */
    $details = ReviewFacts::details($subject);
    $scores = ReviewFacts::scores($subject);
@endphp
<section {{ $attributes->class('flex min-w-0 flex-col gap-4 rounded border border-line bg-raised p-5') }} aria-labelledby="review-box-title" data-test="review-box">
    <header class="flex min-w-0 flex-col gap-1">
        <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $subject->type->label() }}</p>
        <h2 id="review-box-title" class="m-0 text-2xl leading-snug [overflow-wrap:anywhere]">{{ $subject->title }}</h2>
    </header>

    @if ($details !== [])
        <dl class="m-0 grid grid-cols-1 gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_minmax(0,1fr)]" data-test="review-details">
            @foreach ($details as $row)
                <dt class="mt-2 text-muted sm:mt-0">{{ $row['label'] }}</dt>
                <dd class="m-0 [overflow-wrap:anywhere]">
                    @if ($row['url'] !== null)
                        <a href="{{ $row['url'] }}" rel="noopener nofollow" class="underline">{{ $row['value'] }}</a>
                    @else
                        {{ $row['value'] }}
                    @endif
                </dd>
            @endforeach
        </dl>
    @endif

    @if ($scores !== [])
        <div class="flex flex-col gap-2">
            <h3 class="m-0 text-lg">Teilwertungen</h3>
            <dl class="m-0 grid grid-cols-1 gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_minmax(0,1fr)]" data-test="review-scores">
                @foreach ($scores as $row)
                    <dt class="mt-2 text-muted sm:mt-0">{{ $row['label'] }}</dt>
                    <dd class="m-0 [overflow-wrap:anywhere]">{{ $row['max'] !== null ? $row['value'].' von '.$row['max'] : $row['value'] }}</dd>
                @endforeach
            </dl>
        </div>
    @endif

    @if ($subject->overall_score !== null)
        <div class="flex flex-col gap-1">
            <h3 class="m-0 text-lg">Gesamtwertung</h3>
            <x-rating :value="$subject->overall_score" :max="10" />
        </div>
    @endif
</section>
