<?php

use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;

/**
 * A forum with a thread of three posts (the last two by the same member) and a signed-in
 * moderator of the forum.
 *
 * @return array{forum: Forum, thread: ForumThread, posts: list<ForumPost>, moderator: User}
 */
function forumModerationBrowserTestFixture(): array
{
    $forum = Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Brücke']), 'category')
        ->create(['name' => 'Allgemeines', 'slug' => 'allgemeines']);
    Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Maschinenraum']), 'category')
        ->create(['name' => 'Technik', 'slug' => 'technik'])
        ->moderators()->attach($moderator = User::factory()->create(['name' => 'Testmoderation']), ['confirmed_at' => now()]);
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    $opener = User::factory()->create(['name' => 'Testkapitaen']);
    $member = User::factory()->create(['name' => 'Testautor']);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Die beste Folge', 'author_id' => $opener->id]);
    $posts = [];

    foreach ([[$opener, 'Ganz klar „Blink of an Eye“'], [$member, 'Erster Teil'], [$member, 'Zweiter Teil']] as $i => [$author, $text]) {
        $posts[] = ForumPost::factory()->for($thread, 'thread')->createQuietly([
            'author_id' => $author->id, 'body' => "<p>{$text}</p>", 'created_at' => now()->subHours(3 - $i),
        ]);
    }

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return ['forum' => $forum, 'thread' => $thread->refresh(), 'posts' => $posts, 'moderator' => $moderator];
}

const FORUM_MODERATION_TEST_MENU = '[data-test="thread-moderation"] .fi-dropdown-trigger button';

/**
 * JS expression that resolves once the element has finished fading in: axe measures
 * colours mid-transition otherwise and reports a too low contrast on slow machines (CI).
 */
function forumModerationTestFadedIn(string $selector): string
{
    $selector = json_encode($selector, JSON_THROW_ON_ERROR);

    return <<<JS
        new Promise((resolve) => {
            const check = () => {
                const element = document.querySelector({$selector});
                if (element && ! element.classList.contains('fi-opacity-0') && getComputedStyle(element).opacity === '1') {
                    resolve(true);
                } else {
                    requestAnimationFrame(check);
                }
            };
            check();
        })
        JS;
}

it('closes a thread with the keyboard through the moderation menu', function () {
    ['thread' => $thread, 'moderator' => $moderator] = forumModerationBrowserTestFixture();
    $this->actingAs($moderator);

    visit($thread->url())
        // Enter opens the menu on its first item; the arrow keys move between the items.
        ->keys(FORUM_MODERATION_TEST_MENU, 'Enter')
        ->assertVisible('[data-test="thread-moderation"] .fi-dropdown-panel')
        ->assertScript('document.activeElement.textContent.trim()', 'Thema schliessen')
        ->keys(':focus', 'ArrowDown')
        ->assertScript('document.activeElement.textContent.trim()', 'Thema anpinnen')
        ->keys(':focus', 'ArrowUp')
        ->assertScript('document.activeElement.textContent.trim()', 'Thema schliessen')
        ->keys(':focus', 'Enter')
        ->waitForText('Danach können nur noch Moderatoren antworten.')
        // The menu fades out behind the dialog.
        ->wait(0.5)
        ->assertNoAccessibilityIssues()
        ->keys('.fi-modal-window .fi-modal-footer-actions button.fi-color-primary', 'Enter')
        ->waitForText('Geschlossen')
        ->assertNoJavaScriptErrors();

    expect($thread->refresh()->is_closed)->toBeTrue();
});

it('merges two selected posts of the same member', function () {
    ['thread' => $thread, 'posts' => [, $second, $third], 'moderator' => $moderator] = forumModerationBrowserTestFixture();
    $this->actingAs($moderator);

    visit($thread->url())
        ->assertScript("[...document.querySelectorAll('[data-merge-post]')].every((box) => box.offsetParent === null)")
        ->click('@merge-select')
        ->check('[data-merge-post][value="'.$second->id.'"]')
        ->check('[data-merge-post][value="'.$third->id.'"]')
        ->click('@merge-posts')
        ->waitForText('Die Beiträge werden zum ältesten zusammengefügt')
        ->click('.fi-modal-window .fi-modal-footer-actions button.fi-color-primary')
        ->waitForText('Bearbeitet von der Moderation am')
        ->assertSee('Zweiter Teil')
        ->assertNoJavaScriptErrors();

    expect($second->refresh()->body)->toBe('<p>Erster Teil</p><hr /><p>Zweiter Teil</p>')
        ->and(ForumPost::query()->find($third->id))->toBeNull();
});

it('hides a post through its moderation menu', function () {
    ['thread' => $thread, 'posts' => [, $second], 'moderator' => $moderator] = forumModerationBrowserTestFixture();
    $this->actingAs($moderator);

    visit($thread->url())
        ->click('#beitrag-'.$second->id.' [data-test="post-moderation"] .fi-dropdown-trigger button')
        ->click('Ausblenden')
        ->waitForText('Nur Moderatoren sehen den Beitrag dann noch.')
        ->click('.fi-modal-window .fi-modal-footer-actions button.fi-color-primary')
        ->waitForText('Ausgeblendet')
        ->assertNoJavaScriptErrors();

    expect($second->refresh()->is_hidden)->toBeTrue();
});

it('shows the thread page with moderation accessibly in both themes', function () {
    ['thread' => $thread, 'moderator' => $moderator] = forumModerationBrowserTestFixture();
    $this->actingAs($moderator);

    assertAccessible($thread->url());
});

it('keeps the open menu and the move dialog accessible in both themes', function (string $mode) {
    ['thread' => $thread, 'moderator' => $moderator] = forumModerationBrowserTestFixture();
    $this->actingAs($moderator);

    $page = visit($thread->url());
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->click(FORUM_MODERATION_TEST_MENU)
        ->assertVisible('[data-test="thread-moderation"] .fi-dropdown-panel')
        ->assertScript(forumModerationTestFadedIn('[data-test="thread-moderation"] .fi-dropdown-panel'))
        ->assertNoAccessibilityIssues()
        ->click('Thema verschieben')
        ->waitForText('In das Forum')
        ->assertScript(forumModerationTestFadedIn('.fi-modal-window'))
        ->assertScript("[...document.querySelectorAll('.fi-modal-window select option')].map((o) => o.textContent.trim()).includes('Technik')")
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('works on 375 px without horizontal overflow', function () {
    ['thread' => $thread, 'moderator' => $moderator] = forumModerationBrowserTestFixture();
    $this->actingAs($moderator);

    visit($thread->url())->on()->mobile()
        ->click('@merge-select')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($thread->url())->on()->mobile()->inDarkMode()
        ->click(FORUM_MODERATION_TEST_MENU)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
});
