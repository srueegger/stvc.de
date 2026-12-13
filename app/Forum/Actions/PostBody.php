<?php

namespace App\Forum\Actions;

use App\Forum\ForumHtml;
use Illuminate\Validation\ValidationException;

/**
 * Body check shared by the write actions: the editor HTML after ForumHtml must contain text
 * or an image and stay within MAX_LENGTH characters. Errors use the key "body".
 */
class PostBody
{
    public const MAX_LENGTH = 50_000;

    public const EMPTY_MESSAGE = 'Bitte schreib einen Beitrag.';

    public const TOO_LONG_MESSAGE = "Dein Beitrag ist zu lang (höchstens 50'000 Zeichen).";

    /** @throws ValidationException */
    public static function clean(?string $html): string
    {
        $clean = ForumHtml::clean((string) $html);
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5);

        if (preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', $text) === '' && ! str_contains($clean, '<img')) {
            throw ValidationException::withMessages(['body' => self::EMPTY_MESSAGE]);
        }

        if (mb_strlen($clean) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => self::TOO_LONG_MESSAGE]);
        }

        return $clean;
    }
}
