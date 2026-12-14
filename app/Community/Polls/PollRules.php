<?php

namespace App\Community\Polls;

use Illuminate\Validation\ValidationException;

/**
 * Limits and validation of the poll form. Errors are ValidationExceptions with the keys
 * `poll_question`, `poll_options` (count), `poll_options.N` (one option) and `poll_majority`.
 */
final class PollRules
{
    /** Allowed number of options [min, max]. */
    public const OPTIONS_FORUM = [2, 10];

    public const OPTIONS_COMMUNITY = [2, 20];

    public const FORUM_DURATION_DAYS = 7;

    public const COMMUNITY_INTERVAL_DAYS = 7;

    public const TEXT_MAX = 255;

    /**
     * Cleans and checks question and options. Options are trimmed, non-empty and distinct without
     * regard to case; a majority marker (index of an option) needs exactly two options.
     *
     * @param  array<int|string, mixed>  $options
     * @param  array{0: int, 1: int}  $range
     * @return array{question: string, options: list<string>, majority: int|null}
     *
     * @throws ValidationException
     */
    public static function clean(string $question, array $options, mixed $majority, array $range): array
    {
        [$min, $max] = $range;
        $errors = [];

        $question = self::line($question);

        if ($question === '') {
            $errors['poll_question'] = 'Bitte gib die Frage der Umfrage ein.';
        } elseif (mb_strlen($question) > self::TEXT_MAX) {
            $errors['poll_question'] = 'Die Frage darf höchstens '.self::TEXT_MAX.' Zeichen lang sein.';
        }

        $options = array_values(array_map(fn (mixed $label): string => self::line(is_scalar($label) ? (string) $label : ''), $options));

        if (count($options) < $min || count($options) > $max) {
            $errors['poll_options'] = "Eine Umfrage braucht {$min} bis {$max} Antworten.";
        }

        $seen = [];

        foreach ($options as $index => $label) {
            $number = $index + 1;

            if ($label === '') {
                $errors["poll_options.{$index}"] = "Antwort {$number} ist leer: Fülle sie aus oder entferne sie.";
            } elseif (mb_strlen($label) > self::TEXT_MAX) {
                $errors["poll_options.{$index}"] = "Antwort {$number} darf höchstens ".self::TEXT_MAX.' Zeichen lang sein.';
            } elseif (isset($seen[mb_strtolower($label)])) {
                $errors["poll_options.{$index}"] = "Antwort {$number} kommt doppelt vor.";
            }

            $seen[mb_strtolower($label)] ??= true;
        }

        $marked = null;

        if ($majority !== null && $majority !== '') {
            if (count($options) !== 2 || ! in_array((string) $majority, ['0', '1'], true)) {
                $errors['poll_majority'] = 'Die absolute Mehrheit lässt sich nur bei genau zwei Antworten festlegen.';
            } else {
                $marked = (int) $majority;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['question' => $question, 'options' => $options, 'majority' => $marked];
    }

    /** One line of plain text: trimmed, whitespace runs and control characters collapsed. */
    private static function line(string $value): string
    {
        return trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', $value));
    }
}
