<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

/**
 * The words of a question worth looking for in the pages: from three
 * characters, without the words that nearly every question has, at most
 * eight, in the order they came. Chinese has no spaces, so a run of Han
 * characters gives the pairs of its neighbours instead.
 *
 * Only letters and digits survive, so nothing of a question reaches the
 * database as a pattern character.
 */
final class QuestionWords
{
    public const MAX_WORDS = 8;

    private const MIN_LENGTH = 3;

    /** More than this is not a question but a pasted text. */
    private const MAX_INPUT = 1000;

    /** @var array<string, true>|null */
    private static ?array $stop = null;

    /**
     * @return list<string>
     */
    public static function of(string $question): array
    {
        $question = mb_strtolower(mb_substr($question, 0, self::MAX_INPUT));
        preg_match_all('/\p{Han}+|(?:(?!\p{Han})[\p{L}\p{N}])+/u', $question, $found);

        $words = [];
        foreach ($found[0] as $token) {
            if (preg_match('/^\p{Han}/u', $token) === 1) {
                $chars = mb_str_split($token);
                for ($i = 0; $i < count($chars) - 1; $i++) {
                    $words[] = $chars[$i].$chars[$i + 1];
                }

                continue;
            }
            if (mb_strlen($token) >= self::MIN_LENGTH && ! isset(self::stopWords()[$token])) {
                $words[] = $token;
            }
        }

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * @return array<string, true>
     */
    private static function stopWords(): array
    {
        if (self::$stop === null) {
            /** @var array<string, list<string>> $byLanguage */
            $byLanguage = require dirname(__DIR__, 2).'/resources/stop-words.php';
            self::$stop = [];
            foreach ($byLanguage as $words) {
                foreach ($words as $word) {
                    self::$stop[$word] = true;
                }
            }
        }

        return self::$stop;
    }
}
