{{-- Menü „Moderation“ am Thema (ohne $post, mit Auswahl zum Zusammenfügen) bzw. an einem Beitrag.
     Die Auswahl (selecting, selected) liegt im x-data der Themenseite. --}}
<div class="forum-moderation" data-test="{{ $post === null ? 'thread-moderation' : 'post-moderation' }}">
    @if ($post === null)
        <x-filament-actions::group
            :actions="[
                $this->closeThreadAction,
                $this->openThreadAction,
                $this->pinThreadAction,
                $this->unpinThreadAction,
                $this->renameThreadAction,
                $this->moveThreadAction,
                $this->mergeThreadsAction,
                $this->deleteThreadAction,
            ]"
            label="Moderation"
            icon="heroicon-m-shield-check"
            color="gray"
            button
        />
        <button type="button" class="button-ghost" x-on:click="selecting = ! selecting; if (! selecting) selected = []" x-bind:aria-pressed="selecting ? 'true' : 'false'" aria-pressed="false" data-test="merge-select">
            Beiträge auswählen
        </button>
        <button type="button" class="button-ghost" hidden x-bind:hidden="! selecting" x-bind:disabled="selected.length < 2" x-on:click="$wire.mountAction('mergePosts', { posts: selected })" data-test="merge-posts">
            <span>Ausgewählte zusammenfügen (<span x-text="selected.length">0</span>)</span>
        </button>
    @else
        <x-filament-actions::group
            :actions="[
                $this->editPostAction,
                $this->hidePostAction,
                $this->unhidePostAction,
                $this->deletePostAction,
                $this->warnAuthorAction,
            ]"
            label="Moderation"
            icon="heroicon-m-shield-check"
            color="gray"
            size="sm"
            button
        />
    @endif

    <x-filament-actions::modals />
</div>
