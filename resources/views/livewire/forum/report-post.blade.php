{{-- „Melden“ an einem fremden Beitrag: aufklappbares Formular mit Grund (10–500 Zeichen). --}}
<div class="forum-report" data-test="post-report">
    @if ($sent)
        <p class="m-0 font-semibold text-text2" role="status" data-test="report-sent">{{ \App\Livewire\Forum\ReportPost::SENT_MESSAGE }}</p>
    @else
        <details class="forum-report-details" @error('reason') open @enderror>
            <summary class="button-ghost" data-test="report-toggle"><x-heroicon-o-flag aria-hidden="true" class="size-5" />Melden</summary>
            <form wire:submit="report" class="forum-report-form" novalidate>
                <div class="grid gap-1">
                    <label for="report-reason-{{ $post->id }}" class="font-semibold text-text2">Warum meldest du diesen Beitrag?</label>
                    <textarea id="report-reason-{{ $post->id }}" wire:model="reason" rows="3" maxlength="500" class="field py-2" required
                        aria-describedby="report-reason-{{ $post->id }}-hint @error('reason') report-reason-{{ $post->id }}-error @enderror" @error('reason') aria-invalid="true" @enderror></textarea>
                    <p id="report-reason-{{ $post->id }}-hint" class="m-0 text-sm text-muted">10 bis 500 Zeichen. Nur die Moderation sieht deine Meldung.</p>
                    @error('reason')
                        <p id="report-reason-{{ $post->id }}-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="report-submit">Meldung senden</button>
            </form>
        </details>
    @endif
</div>
