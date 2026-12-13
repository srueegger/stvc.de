<?php

use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;

/** A member with two subscribed threads, one of them with a long title and unread. */
function forumSubscriptionBrowserTestMember(): User
{
    $forum = Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Brücke']), 'category')
        ->create(['name' => 'Allgemeines', 'slug' => 'allgemeines']);
    $member = User::factory()->create(['name' => 'Testmoderation', 'created_at' => now()->subYear()]);
    $author = User::factory()->create(['name' => 'Testautor']);

    foreach (['Die beste Folge', 'Ein sehr langer Titel ohne Leerzeichen: '.str_repeat('Warpkern', 12)] as $i => $title) {
        $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => $title, 'author_id' => $author->id]);
        ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $author->id, 'created_at' => now()->subHours($i + 1)]);
        ForumCounters::thread($thread);
        ForumSubscription::factory()->create(['user_id' => $member->id, 'thread_id' => $thread->id, 'notify_by_email' => true]);
    }
    ForumCounters::forum($forum);

    return $member;
}

it('shows the subscriptions accessibly in both themes', function () {
    $this->actingAs(forumSubscriptionBrowserTestMember());

    assertAccessible('/forum/abos');
});

it('works on 375 px without horizontal overflow and marks all as read', function () {
    $this->actingAs(forumSubscriptionBrowserTestMember());

    visit('/forum/abos')->on()->mobile()->inDarkMode()
        ->assertSee('Die beste Folge')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();

    visit('/forum/abos')->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues()
        ->click('@forum-read-all')
        ->waitForText('Alle Themen sind als gelesen markiert.')
        ->assertNoJavaScriptErrors();
});
