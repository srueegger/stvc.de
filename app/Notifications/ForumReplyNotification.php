<?php

namespace App\Notifications;

use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\User;
use App\View\Excerpt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;

/**
 * New reply in a subscribed thread (NotifySubscribers). Queued like all member mails; if the
 * post or the subscription is gone by then, the mail is dropped.
 */
class ForumReplyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const EXCERPT_LENGTH = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public ForumPost $post, public ForumSubscription $subscription) {}

    /**
     * Signed link that turns off the mails of the subscription, without login. It does not
     * expire: it sits in mails that may be read much later; the signature binds it to the
     * subscription.
     */
    public static function unsubscribeUrl(ForumSubscription $subscription): string
    {
        return URL::signedRoute('forum.unsubscribe', ['subscription' => $subscription->id]);
    }

    /** Plain text of the post (tags removed, entities decoded), at most 300 characters. */
    public function excerpt(): string
    {
        return Excerpt::from($this->post->body, self::EXCERPT_LENGTH) ?? '';
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $thread = $this->post->thread;

        return (new MailMessage)
            ->subject("Neue Antwort in: {$thread->title}")
            ->markdown('mail.forum-reply', [
                'name' => self::markdownText($notifiable->name),
                'title' => self::markdownText($thread->title),
                'author' => self::markdownText($this->post->authorLabel()),
                'excerpt' => self::markdownText($this->excerpt()),
                'url' => url($this->post->url()),
                'unsubscribeUrl' => self::unsubscribeUrl($this->subscription),
                'site' => (string) config('stvc.site.name'),
            ]);
    }

    /**
     * Whether the mail still applies when the queue sends it: post visible, thread listed, forum
     * still visible to the member, member verified and still wanting the mail (subscription and
     * account setting).
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        $post = ForumPost::query()->with('thread.forum')->find($this->post->id);
        $thread = $post?->thread;

        if ($post === null || $post->is_hidden || $thread === null || $thread->merged_into_id !== null) {
            return false;
        }

        if (! $notifiable->isVerifiedMember() || ! $notifiable->forum_notifications || ! $thread->forum->isVisibleTo($notifiable)) {
            return false;
        }

        return ForumSubscription::query()
            ->whereKey($this->subscription->id)
            ->where('user_id', $notifiable->id)
            ->where('thread_id', $thread->id)
            ->where('notify_by_email', true)
            ->exists();
    }

    /**
     * Member text as literal text in both parts of the Markdown mail. Every character that is
     * Markdown or HTML syntax becomes a numeric entity: CommonMark shows entities literally in the
     * HTML part (no links, emphasis or lists from a post), and the text part decodes them.
     */
    private static function markdownText(string $text): HtmlString
    {
        return new HtmlString((string) preg_replace_callback(
            '/[\\\\`*_{}\[\]()#+\-.!|~<>&"\']/',
            fn (array $m): string => '&#'.ord($m[0]).';',
            $text,
        ));
    }
}
