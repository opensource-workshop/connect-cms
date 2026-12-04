<?php

namespace Tests\Unit\Utilities\Request;

use App\Utilities\Request\BotDetector;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * 標準・追加キーワードによる User-Agent 判定を検証する。
 */
class BotDetectorTest extends TestCase
{
    /**
     * 標準キーワードと追加キーワードを大文字小文字にかかわらず判定する。
     */
    public function testMatchesBuiltInAndAdditionalKeywords(): void
    {
        $this->assertTrue(BotDetector::matches('Mozilla HEADLESSCHROME'));
        $this->assertTrue(BotDetector::matches('Mozilla ExampleMonitor/1', "  examplemonitor \r\nEXAMPLEMONITOR"));
        $this->assertTrue(BotDetector::matches('GOOGLEOTHER', ''));
        $this->assertFalse(BotDetector::matches('Mozilla Firefox', "\n  \n"));
    }

    /**
     * 保存済み設定に不正な行があっても一般の閲覧が誤って除外されないこと。
     */
    public function testIgnoresInvalidAndOversizedStoredKeywords(): void
    {
        $long_keyword = str_repeat('x', 101);
        $this->assertFalse(BotDetector::matches("Firefox\t {$long_keyword}", "Firefox\t\n{$long_keyword}\n "));
        $this->assertSame(['巡回', 'Monitor'], BotDetector::normalizeKeywords("　巡回　\r\nMonitor\nmonitor", true));
    }

    /**
     * 上限を超えた追加ルールを保存前に拒否する。
     */
    public function testRejectsTooManyKeywords(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BotDetector::normalizeKeywords(implode("\n", range(1, 51)), true);
    }
}
