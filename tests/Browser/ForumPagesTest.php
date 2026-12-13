<?php

use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;

/**
 * A forum with a thread whose posts contain a quote, a spoiler, a smiley, a mod sign,
 * a long link and an image far wider than the phone.
 *
 * @return array{forum: Forum, thread: ForumThread}
 */
function forumPagesTestFixture(): array
{
    $forum = Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Brücke']), 'category')
        ->create(['name' => 'Allgemeines', 'slug' => 'allgemeines', 'description' => 'Alles rund um die Sternenflotte.']);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Die beste Folge aller Zeiten', 'is_pinned' => true]);
    ForumThread::factory()->for($forum)->createQuietly(['title' => 'Geschlossenes Thema', 'is_closed' => true]);

    $member = User::factory()->create(['name' => 'Testkapitaen', 'legacy_rank' => 'Commander']);
    $long = 'https://example.org/'.str_repeat('sehr-langer-pfad-ohne-umbruch', 8);

    ForumPost::factory()->for($thread, 'thread')->createQuietly([
        'author_id' => $member->id,
        'subject' => 'Meine Wahl',
        'body' => '<p>Ganz klar „Blink of an Eye“ <img src="/images/forum/smileys/froehlich.gif" alt=":froehlich"></p>'
            .'<details><summary>Spoiler</summary><p>Die Zeit vergeht schneller.</p></details><hr>'
            .'<p>Mehr dazu: <a href="'.$long.'" rel="nofollow ugc noopener">'.$long.'</a></p>',
        'created_at' => now()->subHour(),
    ]);
    // Inserted without the cast: ForumHtml keeps only https images, the test server serves http.
    ForumPost::query()->insert([
        'thread_id' => $thread->id,
        'author_name' => 'Gast Reisender',
        'body' => '<blockquote><p>Ganz klar „Blink of an Eye“</p></blockquote><p>Zustimmung!</p>'
            .'<p><img src="/images/forum/modschilder/edit.jpeg" alt="Bearbeitet"></p>'
            .'<p><img src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%222000%22 height=%22200%22%3E%3Crect width=%222000%22 height=%22200%22 fill=%22%23888%22/%3E%3C/svg%3E" alt="Breites Bild"></p>',
        'edited_at' => now(),
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(30),
    ]);

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return ['forum' => $forum, 'thread' => $thread->refresh()];
}

it('shows the forum overview accessibly in both themes', function () {
    forumPagesTestFixture();

    assertAccessible('/forum');
});

it('shows a forum page accessibly in both themes', function () {
    forumPagesTestFixture();

    assertAccessible('/forum/allgemeines');
});

it('shows a thread with quote, image and smiley accessibly in both themes', function () {
    $thread = forumPagesTestFixture()['thread'];

    assertAccessible($thread->url());
});

it('shows unread markers to a signed-in member accessibly', function () {
    forumPagesTestFixture();
    $this->actingAs(User::factory()->create(['name' => 'Testleser', 'created_at' => now()->subYear()]));

    visit('/forum/allgemeines')->assertSee('neu');
    assertAccessible('/forum');
    assertAccessible('/forum/allgemeines');
});

it('navigates from the overview to a thread', function () {
    forumPagesTestFixture();

    visit('/forum')
        ->click('Allgemeines')
        ->assertPathIs('/forum/allgemeines')
        ->click('Die beste Folge aller Zeiten')
        ->assertSee('Meine Wahl')
        ->assertSee('Testkapitaen')
        ->assertNoJavaScriptErrors();
});

it('works on 375 px without horizontal overflow, also with a long link and a wide image', function (string $path) {
    $thread = forumPagesTestFixture()['thread'];
    $path = $path === 'thread' ? $thread->url() : $path;

    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['/forum', '/forum/allgemeines', 'thread']);

it('shows the forum search with hits accessibly in both themes and on 375 px', function () {
    $thread = forumPagesTestFixture()['thread'];
    ForumPost::factory()->for($thread, 'thread')->count(22)->create(['body' => '<p>Blink of an Eye, noch einmal und mit einem sehr langen Wort Donaudampfschifffahrtsgesellschaftskapitänsmütze.</p>']);

    visit('/forum')
        ->fill('#forum-index-search', 'Blink')
        ->click('form[action="/forum/suche"] button[type="submit"]')
        ->assertPathIs('/forum/suche')
        ->assertSee('Die beste Folge aller Zeiten')
        ->assertNoJavaScriptErrors();

    assertAccessible('/forum/suche?q=Blink');
    assertAccessible('/forum/suche?q=Blink&page=2');

    visit('/forum/suche?q=Blink')->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();

    visit('/forum/suche?q=Blink')->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
});

it('shows the empty forum search accessibly', function () {
    forumPagesTestFixture();

    assertAccessible('/forum/suche');
    assertAccessible('/forum/suche?q=Nichtvorhanden');
});
