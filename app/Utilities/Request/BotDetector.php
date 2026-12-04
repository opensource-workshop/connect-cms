<?php

namespace App\Utilities\Request;

use InvalidArgumentException;

/**
 * User-Agent の部分一致による既知 bot 判定。
 */
class BotDetector
{
    public const STANDARD_KEYWORDS = [
        'bot',
        'spider',
        'crawler',
        'Linguee',
        'proximic',
        'GrapeshotCrawler',
        'Mappy',
        'MegaIndex',
        'ltx71',
        'integralads',
        'Yandex',
        'Y!',               // Yahoo!JAPAN
        'Slurp',            // yahoo
        'ichiro',           // goo
        'goo_vsearch',      // goo
        'gooblogsearch',    // goo
        'netEstate',
        'Yeti',             // Naver
        'Daum',
        'Seekport',
        'Qwantify',
        'GoogleImageProxy', // google
        'QQBrowser',
        'ManicTime',
        'Hatena',
        'PocketImageCache',
        'Feedly',
        'Tiny Tiny RSS',
        'Barkrowler',
        'SISTRIX Crawler',
        'woorankreview',
        'Megalodon',
        'Steeler',
        'dataxu',
        'ias-sg',
        'go-resty',
        'python-requests',
        'meg',
        'Scrapy',
        'curl',
        'HeadlessChrome',
        'GoogleOther',
    ];

    public static function matches(string $user_agent, string $additional_keywords = ''): bool
    {
        foreach (array_merge(self::STANDARD_KEYWORDS, self::normalizeKeywords($additional_keywords)) as $keyword) {
            if (mb_stripos($user_agent, $keyword, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * 追加キーワードを正規化する。既存設定に含まれる不正な行は判定に使わない。
     */
    public static function normalizeKeywords(string $value, bool $validate = false): array
    {
        $keywords = [];
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) {
            $keyword = preg_replace('/\A\p{Z}+|\p{Z}+\z/u', '', $line);
            if ($keyword === null || preg_match('/\p{Cc}/u', $keyword) || mb_strlen($keyword, 'UTF-8') > 100) {
                if ($validate) {
                    throw new InvalidArgumentException('制御文字を含めず、1件を100文字以内で入力してください。');
                }
                continue;
            }
            if ($keyword !== '') {
                $key = mb_strtolower($keyword, 'UTF-8');
                $keywords[$key] = $keywords[$key] ?? $keyword;
            }
        }

        if ($validate && count($keywords) > 50) {
            throw new InvalidArgumentException('追加キーワードは50件以内で入力してください。');
        }

        return array_slice(array_values($keywords), 0, 50);
    }
}
