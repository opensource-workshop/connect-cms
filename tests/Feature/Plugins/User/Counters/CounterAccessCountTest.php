<?php

namespace Tests\Feature\Plugins\User\Counters;

use App\Enums\AreaType;
use App\Enums\ContentOpenType;
use App\Enums\CsvCharacterCode;
use App\Models\Common\Buckets;
use App\Models\Common\Frame;
use App\Models\Common\Page;
use App\Models\Core\Configs;
use App\Models\Core\UsersRoles;
use App\Models\User\Counters\Counter;
use App\Models\User\Counters\CounterCount;
use App\Models\User\Counters\CounterFrame;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 公開カウントと管理用の除外情報を HTTP ルートから検証する。
 */
class CounterAccessCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    /**
     * フレーム設定では現在の表示を確認でき、プレビューから集計要求を送らない。
     */
    public function testFrameSettingsPreviewDoesNotCountAsPageView(): void
    {
        [$page, $frame, $counter] = $this->createCounter();
        $user = User::factory()->create();
        UsersRoles::factory()->create([
            'users_id' => $user->id, 'target' => 'base', 'role_name' => 'role_arrangement', 'role_value' => 1,
        ]);

        $this->actingAs($user)->get("/plugin/counters/editView/{$page->id}/{$frame->id}")
            ->assertOk()
            ->assertSee('現在の表示')
            ->assertDontSee('count_token:', false);
        $this->assertDatabaseMissing('counter_counts', ['counter_id' => $counter->id]);
    }

    /**
     * HTML取得では集計せず、有効なPOSTを同じセッションでは一度だけ加算する。
     */
    public function testCountsOnlyOnceAfterPageView(): void
    {
        [$page, $frame, $counter] = $this->createCounter();
        $token = $this->readToken($page);
        $this->assertDatabaseMissing('counter_counts', ['counter_id' => $counter->id]);

        $url = $this->countUrl($page, $frame);
        $this->getJson($url);
        $this->postJson($url, ['count_token' => 'invalid'])->assertForbidden();
        $this->assertDatabaseMissing('counter_counts', ['counter_id' => $counter->id]);

        for ($request_number = 0; $request_number < 2; $request_number++) {
            $this->postJson($url, ['count_token' => $token], ['User-Agent' => 'Mozilla Firefox'])
                ->assertOk()
                ->assertJsonPath('counts.today_count', 1)
                ->assertJsonPath('counts.total_count', 1)
                ->assertJsonStructure(['fragments' => ['total_count']]);
        }

        $this->assertDatabaseHas('counter_counts', [
            'counter_id' => $counter->id, 'day_count' => 1, 'total_count' => 1, 'excluded_count' => 0,
        ]);
    }

    /**
     * 既存の独自テンプレートでも閲覧を集計し、再表示時に最新の件数を表示する。
     */
    public function testLegacyCustomTemplateCountsPageView(): void
    {
        [$page, $frame] = $this->createCounter();
        $template = 'custom-counter-' . Str::random(12);
        $frame->update(['template' => $template]);
        $directory = resource_path('views/plugins/user/counters/' . $template);
        File::makeDirectory($directory);

        try {
            File::put($directory . '/index.blade.php', <<<'BLADE'
@extends('core.cms_frame_base')
@section("plugin_contents_$frame->id")
    <p id="custom-counter">独自表示 {{ $counter_count->total_count }} 件</p>
@endsection
BLADE
            );

            $token = $this->readToken($page, '<p id="custom-counter">独自表示 0 件</p>');
            $this->postJson($this->countUrl($page, $frame), ['count_token' => $token], ['User-Agent' => 'Mozilla Firefox'])
                ->assertOk()->assertJsonPath('counts.total_count', 1);
            $this->get($page->permanent_link)->assertOk()
                ->assertSee('<p id="custom-counter">独自表示 1 件</p>', false);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * 表示設定がないフレームでも初期設定で件数を表示し、集計後の値を反映できる。
     */
    public function testCountsAreDisplayedWithoutSavedFrameSettings(): void
    {
        [$page, $frame] = $this->createCounter(false);
        $frame->update(['template' => 'flat']);

        $token = $this->readToken($page, 'id="counter-total_count-' . $frame->id . '"');
        $response = $this->postJson($this->countUrl($page, $frame), ['count_token' => $token], ['User-Agent' => 'Mozilla Firefox'])
            ->assertOk()
            ->assertJsonPath('counts.total_count', 1)
            ->assertJsonStructure(['fragments' => ['total_count', 'today_count', 'yesterday_count']]);
        $this->assertStringContainsString('累計 1', $response->json('fragments.total_count'));
        $this->assertStringContainsString('今日 1', $response->json('fragments.today_count'));
        $this->assertStringContainsString('昨日 0', $response->json('fragments.yesterday_count'));
        $this->assertDatabaseMissing('counter_frames', ['frame_id' => $frame->id]);
    }

    /**
     * 保存済みの非表示指定は、ページ表示と集計後の更新用 HTML に反映する。
     */
    public function testSavedFrameSettingsKeepCountsHidden(): void
    {
        [$page, $frame] = $this->createCounter();
        $frame->update(['template' => 'flat']);
        CounterFrame::where('frame_id', $frame->id)->update(['use_today_count' => 0]);

        $this->get($page->permanent_link)->assertOk()->assertDontSee('id="counter-today_count-' . $frame->id . '"', false);
        $token = $this->readToken($page, 'id="counter-total_count-' . $frame->id . '"');
        $response = $this->postJson($this->countUrl($page, $frame), ['count_token' => $token], ['User-Agent' => 'Mozilla Firefox'])
            ->assertOk()
            ->assertJsonPath('counts.today_count', 1);
        $this->assertArrayNotHasKey('today_count', $response->json('fragments'));
    }

    /**
     * 除外対象のアクセスは日別の除外件数にだけ反映する。
     *
     * @dataProvider userAgents
     */
    public function testClassifiesUserAgent(?string $user_agent, ?string $treat_empty_as_bot, bool $excluded): void
    {
        if ($treat_empty_as_bot !== null) {
            Configs::updateOrCreate(['name' => 'bot_treat_empty_user_agent_as_bot'], ['value' => $treat_empty_as_bot]);
        }
        Configs::updateOrCreate(['name' => 'bot_user_agent_keywords'], ['value' => 'ExampleMonitor']);
        [$page, $frame, $counter] = $this->createCounter();
        $token = $this->readToken($page);

        $headers = ['User-Agent' => $user_agent];
        $url = $this->countUrl($page, $frame);
        $this->postJson($url, ['count_token' => $token], $headers)
            ->assertOk()
            ->assertJsonPath('counts.today_count', $excluded ? 0 : 1);
        $this->postJson($url, ['count_token' => $token], ['User-Agent' => $excluded ? 'Mozilla Firefox' : 'Googlebot'])
            ->assertOk()
            ->assertJsonPath('counts.today_count', $excluded ? 0 : 1);

        $this->assertDatabaseHas('counter_counts', ['counter_id' => $counter->id, 'excluded_count' => (int)$excluded]);
    }

    public function userAgents(): array
    {
        return [
            'built-in' => ['gOoGlEbOt', '0', true],
            'custom' => ['examplemonitor/1', null, true],
            'missing' => [null, null, true],
            'empty' => ['', null, true],
            'whitespace' => ['   ', '1', true],
            'enabled' => ['', '0', false],
        ];
    }

    /**
     * 他ページや別フレームから同じトークンを流用できないこと。
     */
    public function testTokenCannotBeUsedWithAnotherPageOrFrame(): void
    {
        [$page, $frame] = $this->createCounter();
        [$other_page, $other_frame] = $this->createCounter();
        $token = $this->readToken($page);

        $this->postJson($this->countUrl($other_page, $frame), ['count_token' => $token])->assertForbidden();
        $this->postJson($this->countUrl($other_page, $other_frame), ['count_token' => $token])->assertForbidden();
        $this->assertDatabaseCount('counter_counts', 0);
    }

    /**
     * 共通エリアに継承されるカウンターは子ページから集計でき、非表示にした後は受け付けない。
     */
    public function testCountsFromInheritedFlatFrameOnlyWhenVisible(): void
    {
        [$parent, $frame, $counter] = $this->createCounter();
        $frame->update(['area_id' => AreaType::header, 'template' => 'flat']);
        $parent->update(['layout' => '1|1|1|1', 'layout_inherit_flag' => 1]);
        $page = Page::factory()->make(['permanent_link' => $parent->permanent_link . '/counter-child']);
        $page->appendToNode($parent)->save();

        $token = $this->readToken($page);
        $url = $this->countUrl($page, $frame);
        $headers = ['User-Agent' => 'Mozilla Firefox'];
        $this->postJson($url, ['count_token' => $token], $headers)
            ->assertOk()->assertJsonPath('counts.today_count', 1);

        $page->update(['layout' => '0|1|1|1', 'layout_inherit_flag' => 1]);
        $this->postJson($url, ['count_token' => $token], $headers)->assertForbidden();
        $this->assertDatabaseHas('counter_counts', ['counter_id' => $counter->id, 'day_count' => 1]);
    }

    /**
     * 日付をまたいでも期間内の再訪は集計せず、新しいセッションでは過去の累計を引き継ぐ。
     */
    public function testDeduplicationSpansMidnightWithinSession(): void
    {
        $this->travelTo(now()->setTime(23, 59));
        [$page, $frame, $counter] = $this->createCounter();
        $token = $this->readToken($page);
        $url = $this->countUrl($page, $frame);
        $headers = ['User-Agent' => 'Mozilla Firefox'];
        $this->postJson($url, ['count_token' => $token], $headers)->assertOk();

        $this->travel(2)->minutes();
        $this->postJson($url, ['count_token' => $token], $headers)
            ->assertOk()
            ->assertJsonPath('counts.today_count', 0)
            ->assertJsonPath('counts.yesterday_count', 1);
        $this->assertDatabaseMissing('counter_counts', ['counter_id' => $counter->id, 'counted_at' => now()->toDateString()]);

        $this->flushSession();
        $this->app['session']->regenerate();
        $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
        $this->postJson($url, ['count_token' => $token], $headers)->assertForbidden();
        $token = $this->readToken($page);
        $this->postJson($url, ['count_token' => $token], $headers)
            ->assertOk()
            ->assertJsonPath('counts.today_count', 1)
            ->assertJsonPath('counts.total_count', 2);
    }

    /**
     * 許可された利用者が一覧とCSVで除外件数と計測前の行を確認できる。
     */
    public function testManagementShowsExclusionsAndPreservesCsvColumns(): void
    {
        [$page, $frame, $counter] = $this->createCounter();
        CounterCount::create([
            'counter_id' => $counter->id, 'counted_at' => now()->subDay()->toDateString(), 'day_count' => 5, 'total_count' => 1234,
        ]);
        $token = $this->readToken($page);
        $response = $this->postJson($this->countUrl($page, $frame), ['count_token' => $token], ['User-Agent' => 'Googlebot'])
            ->assertOk()
            ->assertJsonPath('counts.total_count', 1234);
        $this->assertStringContainsString('累計 1,234', $response->json('fragments.total_count'));

        $path = "/counters/listCounters/{$page->id}/{$frame->id}/{$counter->id}";
        $download = "/download/plugin/counters/downloadCsv/{$page->id}/{$frame->id}/{$counter->id}";
        $this->get('/plugin' . $path)->assertDontSee('除外アクセス');
        $this->post($download, ['character_code' => CsvCharacterCode::utf_8])->assertDontSee('除外アクセス数');

        $user = User::factory()->create();
        UsersRoles::factory()->create([
            'users_id' => $user->id, 'target' => 'base', 'role_name' => 'role_arrangement', 'role_value' => 1,
        ]);
        $this->actingAs($user)->get('/plugin' . $path)->assertOk()
            ->assertSee('通常カウント')->assertSee('未計測')->assertSee('除外アクセス');

        foreach ([CsvCharacterCode::utf_8 => 'UTF-8', CsvCharacterCode::sjis_win => 'SJIS-win'] as $code => $encoding) {
            $csv = $this->post($download, ['character_code' => $code])->assertOk()->getContent();
            $csv = mb_convert_encoding($csv, 'UTF-8', $encoding);
            $this->assertStringContainsString('カウント日,累計カウント,当日カウント,除外アクセス数', str_replace('"', '', $csv));
            $this->assertStringContainsString('未計測', $csv);
            $this->assertStringContainsString(now()->format('Y/m/d') . ',1234,0,1', str_replace('"', '', $csv));
        }
    }

    private function createCounter(bool $with_frame_settings = true): array
    {
        $page = Page::factory()->create();
        $bucket = Buckets::factory()->create(['plugin_name' => 'counters']);
        $counter = Counter::create(['bucket_id' => $bucket->id, 'name' => 'アクセスカウンター']);
        $frame = Frame::factory()->create([
            'page_id' => $page->id,
            'area_id' => AreaType::main,
            'plugin_name' => 'counters',
            'bucket_id' => $bucket->id,
            'content_open_type' => ContentOpenType::always_open,
        ]);
        if ($with_frame_settings) {
            CounterFrame::create(['frame_id' => $frame->id, 'design_type' => 'numeric_comma', 'total_count_title' => '累計']);
        }

        return [$page, $frame, $counter];
    }

    private function readToken(Page $page, ?string $expected_html = null): string
    {
        $response = $this->get($page->permanent_link)->assertOk();
        if ($expected_html !== null) {
            $response->assertSee($expected_html, false);
        }
        $this->assertSame(1, preg_match_all('/count_token: "([0-9]+\.[a-f0-9]{64})"/', $response->getContent(), $matches));
        $this->withCredentials()->withCookie(config('session.cookie'), app('session')->driver()->getId());

        return $matches[1][0];
    }

    private function countUrl(Page $page, Frame $frame): string
    {
        return "/json/counters/count/{$page->id}/{$frame->id}";
    }
}
