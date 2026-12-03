<?php

namespace Tests\Feature\Plugins\User\Databases;

use App\Enums\DatabaseColumnType;
use App\Enums\StatusType;
use App\Models\Common\Buckets;
use App\Models\Common\BucketsRoles;
use App\Models\Core\UsersRoles;
use App\Models\User\Databases\Databases;
use App\Models\User\Databases\DatabasesColumns;
use App\Models\User\Databases\DatabasesFrames;
use App\Models\User\Databases\DatabasesInputCols;
use App\Models\User\Databases\DatabasesInputs;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Plugins\User\DefaultBucketRolesFeatureTestTrait;
use Tests\TestCase;

/**
 * データベースの一覧と詳細で、公開終了後の閲覧範囲が編集権限に従うことを検証する。
 */
class DatabasesExpiredVisibilityTest extends TestCase
{
    use DefaultBucketRolesFeatureTestTrait;
    use RefreshDatabase;

    /**
     * ゲスト、編集者、投稿権限を制限されたモデレータに表示されるレコードを検証する。
     */
    public function testPublishedAndExpiredRecordsFollowBucketUpdatePermissions(): void
    {
        $this->seed();
        $this->travelTo(Carbon::parse('2026-06-20 12:00:00'));

        $editor = $this->createViewer('role_reporter');
        $moderator = $this->createViewer('role_article');
        $admin = $this->createContentAdminUser();
        [$page, $frame] = $this->createPluginFrame('databases');
        $bucket = Buckets::factory()->create(['plugin_name' => 'databases']);
        $frame->update(['bucket_id' => $bucket->id]);

        foreach (['role_reporter', 'role_article'] as $role) {
            BucketsRoles::create([
                'buckets_id' => $bucket->id,
                'role' => $role,
                'post_flag' => 1,
                'approval_flag' => 0,
            ]);
        }

        $database = new Databases();
        $database->bucket_id = $bucket->id;
        $database->databases_name = '公開期間テスト';
        $database->save();

        DatabasesFrames::create([
            'databases_id' => $database->id,
            'frames_id' => $frame->id,
            'view_count' => 10,
            'default_hide' => 0,
            'use_filter_flag' => 0,
        ]);

        $column = new DatabasesColumns();
        $column->databases_id = $database->id;
        $column->column_type = DatabaseColumnType::text;
        $column->column_name = 'タイトル';
        $column->title_flag = 1;
        $column->required = 0;
        $column->display_sequence = 1;
        $column->save();

        $this->createRecord($database, $column, $admin, '公開期間内のレコード', now()->addSecond());
        $own_expired = $this->createRecord($database, $column, $editor, '編集者本人の終了レコード', now());
        $other_expired = $this->createRecord($database, $column, $admin, '他人の終了レコード', now()->subSecond());

        $list_url = $page->permanent_link;
        $detail_url = "/plugin/databases/detail/{$page->id}/{$frame->id}";

        $this->get($list_url)->assertOk()
            ->assertSee('公開期間内のレコード')
            ->assertDontSee('編集者本人の終了レコード')
            ->assertDontSee('他人の終了レコード');
        $this->get("$detail_url/{$own_expired->id}")->assertDontSee('編集者本人の終了レコード');

        $this->actingAs($editor)->get($list_url)->assertOk()
            ->assertSee('公開期間内のレコード')
            ->assertSee('編集者本人の終了レコード')
            ->assertDontSee('他人の終了レコード');
        $this->get("$detail_url/{$own_expired->id}")->assertOk()->assertSee('編集者本人の終了レコード');
        $this->get("$detail_url/{$other_expired->id}")->assertDontSee('他人の終了レコード');

        // 投稿権限があるモデレータは、他人の公開終了レコードも閲覧できる。
        $this->actingAs($moderator)->get($list_url)->assertOk()
            ->assertSee('他人の終了レコード');

        // POSTはバケツ権限を再取得するため、設定変更直後の詳細表示も確認できる。
        BucketsRoles::where('buckets_id', $bucket->id)->delete();
        BucketsRoles::create([
            'buckets_id' => $bucket->id,
            'role' => 'role_article_admin',
            'post_flag' => 1,
            'approval_flag' => 0,
        ]);
        $this->post("$detail_url/{$other_expired->id}")->assertOk()->assertDontSee('他人の終了レコード');
        $this->actingAs($editor)->post("$detail_url/{$own_expired->id}")->assertOk()->assertDontSee('編集者本人の終了レコード');
    }

    /**
     * 指定した基本ロールを持つ閲覧者を作る。
     */
    private function createViewer(string $role): User
    {
        $user = User::factory()->create();
        UsersRoles::factory()->create([
            'users_id' => $user->id,
            'target' => 'base',
            'role_name' => $role,
            'role_value' => 1,
        ]);

        return $user;
    }

    /**
     * 一覧と詳細で識別できるタイトル付きの公開レコードを作る。
     */
    private function createRecord(Databases $database, DatabasesColumns $column, User $owner, string $title, Carbon $expires_at): DatabasesInputs
    {
        $record = DatabasesInputs::create([
            'databases_id' => $database->id,
            'status' => StatusType::active,
            'posted_at' => now()->subDay(),
            'expires_at' => $expires_at,
            'display_sequence' => 1,
            'views' => 0,
        ]);
        DatabasesInputs::whereKey($record->id)->update(['created_id' => $owner->id]);
        DatabasesInputCols::create([
            'databases_inputs_id' => $record->id,
            'databases_columns_id' => $column->id,
            'value' => $title,
        ]);

        return $record;
    }
}
