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
     * Member text as literal text in the Markdown mail: Markdown punctuation is escaped with a
     * backslash (no links, emphasis or lists from a post). HTML is escaped by Blade ({{ }}).
     */
    private static function markdownText(string $text): string
    {
        return (string) preg_replace('/[\\\\`*_{}\[\]()#+\-.!|~]/', '\\\\$0', $text);
    }
}
