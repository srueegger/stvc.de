<?php

use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;

/**
 * A forum with a thread by another member; the signed-in member writes.
 *
 * @return array{forum: Forum, thread: ForumThread, member: User}
 */
function forumEditorTestFixture(): array
{
    $forum = Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Brücke']), 'category')
        ->create(['name' => 'Allgemeines', 'slug' => 'allgemeines']);
    $other = User::factory()->create(['name' => 'Testkapitaen']);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Die beste Folge', 'author_id' => $other->id]);
    ForumPost::factory()->for($thread, 'thread')->createQuietly([
        'author_id' => $other->id,
        'body' => '<p>Ganz klar „Blink of an Eye“</p><ul><li>Zeit</li><li>Planet</li></ul>',
        'created_at' => now()->subHour(),
    ]);
    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    $member = User::factory()->create(['name' => 'Testleser']);

    return ['forum' => $forum, 'thread' => $thread->refresh(), 'member' => $member];
}

const FORUM_EDITOR_TEST_INPUT = '.fi-fo-rich-editor .tiptap';

it('starts a thread with bold text and an image through the editor', function () {
    ['member' => $member] = forumEditorTestFixture();
    $this->actingAs($member);

    $page = visit('/forum/allgemeines')
        ->click('@new-thread')
        ->assertPathIs('/forum/allgemeines/neues-thema')
        ->type('#thread-title', 'Erstkontakt')
        ->click(FORUM_EDITOR_TEST_INPUT)
        ->typeSlowly(FORUM_EDITOR_TEST_INPUT, 'Das ist ', 5)
        ->click('[data-rich-editor-tool="bold"]')
        ->typeSlowly(FORUM_EDITOR_TEST_INPUT, 'wichtig', 5)
        ->click('[data-rich-editor-tool="bold"]')
        ->typeSlowly(FORUM_EDITOR_TEST_INPUT, ' 🖖 ', 5)
        ->click('[data-rich-editor-tool="imageUrl"]')
        ->waitForText('Bild einfügen')
        ->type('.fi-modal-window input[inputmode="url"]', 'https://example.org/sonde.png')
        ->type('.fi-modal-window input:not([inputmode])', 'Sonde')
        ->click('.fi-modal-window button[type="submit"]')
        ->assertDontSee('Bild einfügen')
        ->click('@new-thread-submit')
        ->waitForText('Erstkontakt')
        ->assertSee('wichtig')
        ->assertNoJavaScriptErrors();

    $thread = ForumThread::query()->where('title', 'Erstkontakt')->sole();
    $page->assertPathIs(parse_url($thread->url(), PHP_URL_PATH));

    expect($thread->posts()->sole()->body)
        ->toContain('<strong>wichtig</strong>')
        ->toContain('🖖')
        ->toContain('src="https://example.org/sonde.png"')
        ->toContain('alt="Sonde"');
});

it('replies with a quote and bold text', function () {
    ['thread' => $thread, 'member' => $member] = forumEditorTestFixture();
    $this->actingAs($member);

    visit($thread->url())
        ->click('@post-quote')
        ->waitForText('Testkapitaen schrieb:')
        ->keys(FORUM_EDITOR_TEST_INPUT, 'ControlOrMeta+End')
        ->typeSlowly(FORUM_EDITOR_TEST_INPUT, 'Sehe ich ', 5)
        ->click('[data-rich-editor-tool="bold"]')
        ->typeSlowly(FORUM_EDITOR_TEST_INPUT, 'genauso', 5)
        ->click('@reply-submit')
        // Only the own post on the reloaded page offers "Bearbeiten".
        ->waitForText('Bearbeiten')
        ->assertSee('genauso')
        ->assertNoJavaScriptErrors();

    $reply = ForumPost::query()->where('author_id', $member->id)->sole();

    expect($reply->body)
        ->toStartWith('<blockquote><p><strong>Testkapitaen schrieb:</strong></p><p>Ganz klar „Blink of an Eye“</p><ul>')
        ->toContain('<strong>genauso</strong>')
        ->and($thread->refresh()->posts_count)->toBe(2);
});

it('shows the writing pages accessibly in both themes', function (string $page) {
    ['thread' => $thread, 'member' => $member] = forumEditorTestFixture();
    $this->actingAs($member);
    $own = ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $member->id, 'body' => '<p>Meins</p>']);

    $path = match ($page) {
        'new' => '/forum/allgemeines/neues-thema',
        'reply' => $thread->url(),
        'edit' => route('forum.posts.edit', $own, false),
    };

    assertAccessible($path);
})->with(['new', 'reply', 'edit']);

it('keeps the image dialog accessible', function () {
    ['member' => $member] = forumEditorTestFixture();
    $this->actingAs($member);

    visit('/forum/allgemeines/neues-thema')->inDarkMode()
        ->click('[data-rich-editor-tool="imageUrl"]')
        ->waitForText('Bild einfügen')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('works on 375 px without horizontal overflow', function (string $page) {
    ['thread' => $thread, 'member' => $member] = forumEditorTestFixture();
    $this->actingAs($member);
    $path = $page === 'new' ? '/forum/allgemeines/neues-thema' : $thread->url();

    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['new', 'reply']);

it('edits a legacy post with quotes nested seven deep inside the innermost list', function () {
    ['thread' => $thread, 'member' => $member] = forumEditorTestFixture();
    $this->actingAs($member);

    $inner = '<ul><li><p>Punkt eins</p></li><li><p>Innerster Punkt</p></li></ul><details><summary>Spoiler</summary><p>Geheim</p></details>';
    for ($level = 7; $level >= 1; $level--) {
        $inner = '<blockquote><p>Ebene '.$level.'</p>'.$inner.'</blockquote>';
    }
    $legacy = ForumPost::factory()->for($thread, 'thread')->createQuietly([
        'author_id' => $member->id, 'body' => $inner, 'is_legacy' => true,
    ]);

    visit(route('forum.posts.edit', $legacy, false))
        ->click('Innerster Punkt')
        ->keys(FORUM_EDITOR_TEST_INPUT, 'End')
        ->typeSlowly(FORUM_EDITOR_TEST_INPUT, ' ergänzt', 5)
        ->click('@edit-post-submit')
        // Only the thread page shows the edit note.
        ->waitForText('Bearbeitet am')
        ->assertNoJavaScriptErrors();

    $legacy->refresh();
    expect($legacy->body)->toContain('Innerster Punkt ergänzt')
        ->and(substr_count($legacy->body, '<blockquote>'))->toBe(7)
        ->and($legacy->body)->toContain('<summary>Spoiler</summary>');
});
