<?php

namespace Tests\Feature\Plugins\User\Searchs;

use App\Enums\SearchsFrameConfig;
use App\Enums\SearchsFrameSelect;
use App\Enums\SearchsPageSelect;
use App\Models\Common\Buckets;
use App\Models\User\Searchs\Searchs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Plugins\User\DefaultBucketRolesFeatureTestTrait;
use Tests\TestCase;

/**
 * サイト内検索の対象フレームと検索結果の遷移先を検証する。
 *
 * 設定保存の公開ルートを通して、フレーム選択UIの表示状態に左右されず、
 * 既存の対象フレーム指定の維持と、設定したページでの検索結果表示を確認する。
 */
class SearchsTargetFrameSaveFeatureTest extends TestCase
{
    use DefaultBucketRolesFeatureTestTrait;
    use RefreshDatabase;

    /**
     * テスト前に初期データを投入する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    /**
     * 「全て表示する」で保存しても、画面上では使わない既存の対象フレーム指定を保持すること。
     */
    public function testSaveBucketsKeepsTargetFrameIdsWhenAllFramesRequestOmitsThem(): void
    {
        $admin = $this->createContentAdminUser();
        [$page, $frame] = $this->createPluginFrame('searchs');
        $searchs = $this->createSearchsBucket($frame->id, '10,20');

        $response = $this->actingAs($admin)->post("/redirect/plugin/searchs/saveBuckets/{$page->id}/{$frame->id}", [
            'redirect_path' => url("/plugin/searchs/editBuckets/{$page->id}/{$frame->id}#frame-{$frame->id}"),
            'searchs_id' => $searchs->id,
            'search_name' => 'サイト内検索を更新',
            'count' => 20,
            'view_posted_name' => 0,
            'view_posted_at' => 0,
            'target_plugin' => ['blogs' => 'blogs'],
            'frame_select' => SearchsFrameSelect::all_frames,
            'recieve_keyword' => 0,
            'page_select' => SearchsPageSelect::all_pages,
        ]);

        $response->assertStatus(302);
        $this->assertDatabaseHas('searchs', [
            'id' => $searchs->id,
            'frame_select' => SearchsFrameSelect::all_frames,
            'target_frame_ids' => '10,20',
        ]);
    }

    /**
     * 「選択したものだけ表示する」で保存した場合は、送信された対象フレーム指定へ更新すること。
     */
    public function testSaveBucketsUpdatesTargetFrameIdsWhenSelectedOnlySendsThem(): void
    {
        $admin = $this->createContentAdminUser();
        [$page, $frame] = $this->createPluginFrame('searchs');
        $searchs = $this->createSearchsBucket($frame->id, '10,20');

        $response = $this->actingAs($admin)->post("/redirect/plugin/searchs/saveBuckets/{$page->id}/{$frame->id}", [
            'redirect_path' => url("/plugin/searchs/editBuckets/{$page->id}/{$frame->id}#frame-{$frame->id}"),
            'searchs_id' => $searchs->id,
            'search_name' => 'サイト内検索を更新',
            'count' => 20,
            'view_posted_name' => 0,
            'view_posted_at' => 0,
            'target_plugin' => ['blogs' => 'blogs'],
            'frame_select' => SearchsFrameSelect::selected_only,
            'target_frame_ids' => [30 => 30],
            'recieve_keyword' => 0,
            'page_select' => SearchsPageSelect::all_pages,
        ]);

        $response->assertStatus(302);
        $this->assertDatabaseHas('searchs', [
            'id' => $searchs->id,
            'frame_select' => SearchsFrameSelect::selected_only,
            'target_frame_ids' => '30',
        ]);
    }

    /**
     * 検索窓から別ページに結果を表示でき、遷移先が削除された場合は元の画面で検索できること。
     */
    public function testSearchResultsCanBeDisplayedOnTheConfiguredPage(): void
    {
        $admin = $this->createContentAdminUser();
        [$source_page, $source_frame] = $this->createPluginFrame('searchs');
        [$target_page, $target_frame] = $this->createPluginFrame('searchs');
        $searchs = $this->createSearchsBucket($source_frame->id, '');
        $target_frame->update(['bucket_id' => $searchs->bucket_id, 'frame_title' => '検索結果の表示枠']);

        $settings_path = "/plugin/searchs/editView/{$source_page->id}/{$source_frame->id}";
        $save_path = "/plugin/searchs/saveView/{$source_page->id}/{$source_frame->id}";
        $source_path = "/plugin/searchs/search/{$source_page->id}/{$source_frame->id}";
        $target_path = "/plugin/searchs/search/{$target_page->id}/{$target_frame->id}";

        $this->actingAs($admin)->get($settings_path)
            ->assertOk()
            ->assertSee('検索後の遷移先')
            ->assertSee($target_page->page_name . ' − 検索結果の表示枠');

        $this->post($save_path, [SearchsFrameConfig::searchs_destination_frame => $target_frame->id])
            ->assertOk()
            ->assertSee('表示設定を変更しました。');
        $this->assertDatabaseHas('frame_configs', [
            'frame_id' => $source_frame->id,
            'name' => SearchsFrameConfig::searchs_destination_frame,
            'value' => $target_frame->id,
        ]);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($source_page->getLinkUrl())
            ->assertOk()
            ->assertSee('action="' . url($target_path) . "#frame-{$target_frame->id}\"", false);

        $this->post($target_path, ['search_keyword' => '検索結果の確認用'])
            ->assertOk()
            ->assertSee(__('messages.search_results_empty'))
            ->assertSee('action="' . url($target_path) . "#frame-{$target_frame->id}\"", false);

        $target_frame->delete();
        $this->get($source_page->getLinkUrl())
            ->assertOk()
            ->assertSee('action="' . url($source_path) . "#frame-{$source_frame->id}\"", false);
    }

    /**
     * 別の検索設定を使うフレームは遷移先に保存できないこと。
     */
    public function testSearchDestinationMustUseTheSameSearchSettings(): void
    {
        $admin = $this->createContentAdminUser();
        [$source_page, $source_frame] = $this->createPluginFrame('searchs');
        [, $other_frame] = $this->createPluginFrame('searchs');
        $this->createSearchsBucket($source_frame->id, '');
        $this->createSearchsBucket($other_frame->id, '');

        $this->actingAs($admin)
            ->post("/plugin/searchs/saveView/{$source_page->id}/{$source_frame->id}", [
                SearchsFrameConfig::searchs_destination_frame => $other_frame->id,
            ])
            ->assertOk()
            ->assertSee('同じ検索設定を使う別ページのフレームを選択してください。');
        $this->assertDatabaseMissing('frame_configs', [
            'frame_id' => $source_frame->id,
            'name' => SearchsFrameConfig::searchs_destination_frame,
        ]);
    }

    /**
     * 既存バケツとサイト内検索設定を作成し、指定フレームに紐づける。
     */
    private function createSearchsBucket(int $frame_id, string $target_frame_ids): Searchs
    {
        $bucket = Buckets::factory()->create([
            'bucket_name' => 'サイト内検索',
            'plugin_name' => 'searchs',
        ]);
        $this->assertDatabaseHas('frames', [
            'id' => $frame_id,
        ]);

        app('db')->table('frames')
            ->where('id', $frame_id)
            ->update(['bucket_id' => $bucket->id]);

        return Searchs::create([
            'bucket_id' => $bucket->id,
            'search_name' => 'サイト内検索',
            'count' => 10,
            'view_posted_name' => 0,
            'view_posted_at' => 0,
            'target_plugins' => 'blogs',
            'frame_select' => SearchsFrameSelect::selected_only,
            'target_frame_ids' => $target_frame_ids,
            'recieve_keyword' => 0,
            'page_select' => SearchsPageSelect::all_pages,
        ]);
    }
}
