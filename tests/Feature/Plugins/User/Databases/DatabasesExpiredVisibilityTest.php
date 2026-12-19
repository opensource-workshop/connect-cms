<?php

namespace Tests\Feature\Plugins\User\Databases;

use App\Enums\AreaType;
use App\Enums\DatabaseColumnType;
use App\Enums\StatusType;
use App\Models\Common\Buckets;
use App\Models\Common\BucketsRoles;
use App\Models\Common\Frame;
use App\Models\Common\Page;
use App\Models\Common\Uploads;
use App\Models\Core\UsersRoles;
use App\Models\User\Databases\Databases;
use App\Models\User\Databases\DatabasesColumns;
use App\Models\User\Databases\DatabasesFrames;
use App\Models\User\Databases\DatabasesInputCols;
use App\Models\User\Databases\DatabasesInputs;
use App\Traits\ConnectCommonTrait;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Plugins\User\DefaultBucketRolesFeatureTestTrait;
use Tests\TestCase;

/**
 * データベースの一覧・詳細・添付ファイル配信で、公開終了後の閲覧範囲が編集権限に従うことを検証する。
 */
class DatabasesExpiredVisibilityTest extends TestCase
{
    use ConnectCommonTrait;
    use DefaultBucketRolesFeatureTestTrait;
    use RefreshDatabase;

    /**
     * ゲスト、編集者、投稿権限を制限されたモデレータのレコード表示と添付ファイル取得を検証する。
     */
    public function testPublishedAndExpiredRecordsFollowBucketUpdatePermissions(): void
    {
        $this->seed();
        config(['connect.directory_base' => 'testing/databases-' . uniqid() . '/']);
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

        $published = $this->createRecord($database, $column, $admin, '公開期間内のレコード', now()->addSecond());
        $own_expired = $this->createRecord($database, $column, $editor, '編集者本人の終了レコード', now());
        $other_expired = $this->createRecord($database, $column, $admin, '他人の終了レコード', now()->subSecond());

        $no_expiry = $this->createRecord($database, $column, $admin, '公開終了日時なしのレコード', null);
        $published_file = $this->createAttachment($published, $page->id, DatabaseColumnType::file);
        $own_file = $this->createAttachment($own_expired, $page->id, DatabaseColumnType::image);
        $other_file = $this->createAttachment($other_expired, $page->id, DatabaseColumnType::video);
        $no_expiry_file = $this->createAttachment($no_expiry, $page->id, DatabaseColumnType::file);
        $temporary_file = $this->createAttachment($own_expired, $page->id, DatabaseColumnType::file, true);

        // 従来の添付ファイルにも認可を適用する。
        Uploads::whereKey($other_file->id)->update(['check_method' => null]);
        require_once database_path('migrations/2026_12_08_000000_set_databases_attachment_check_method.php');
        (new \SetDatabasesAttachmentCheckMethod())->up();
        $this->assertSame('canDownloadAttachment', $other_file->fresh()->check_method);

        $this->assertAttachmentResponse($published_file, true);
        $this->assertAttachmentResponse($no_expiry_file, true);
        $this->assertAttachmentResponse($own_file, false);
        $this->assertAttachmentResponse($own_file, false, '?size=small');
        $this->assertAttachmentResponse($other_file, false);
        $this->get("/file/{$temporary_file->id}")->assertNotFound();

        // 共通エリアを継承する間は取得でき、子ページの配置で上書きされると取得できない。
        $parent = Page::factory()->create();
        $parent->appendNode($page);
        $page->update(['layout' => '1|1|1|1']);
        $frame->update(['page_id' => $parent->id, 'area_id' => AreaType::header, 'page_only' => 2]);
        $this->assertAttachmentResponse($published_file, true);

        $child_frame = Frame::factory()->create([
            'page_id' => $page->id,
            'area_id' => AreaType::header,
            'page_only' => 0,
        ]);
        $this->assertAttachmentResponse($published_file, false);
        $child_frame->delete();

        $page->update(['layout' => '0|1|1|1']);
        $this->assertAttachmentResponse($published_file, false);
        $frame->update(['page_id' => $page->id, 'area_id' => AreaType::main, 'page_only' => 0]);

        // 元のフレームが紐づけを解除しても、別ページで公開中の添付を取得できる。
        [$other_page, $other_frame] = $this->createPluginFrame('databases');
        $other_frame->update(['bucket_id' => $bucket->id]);
        DatabasesFrames::create([
            'databases_id' => $database->id,
            'frames_id' => $other_frame->id,
            'view_count' => 10,
            'default_hide' => 0,
            'use_filter_flag' => 0,
        ]);
        $frame->update(['bucket_id' => null]);

        $this->get($other_page->permanent_link)->assertOk()->assertSee('公開期間内のレコード');
        $this->assertAttachmentResponse($published_file, true);
        $this->assertAttachmentResponse($other_file, false);

        // 別ページでレコードを閲覧できても、アップロード元ページの閲覧制限は添付に適用される。
        $page->update(['membership_flag' => 2]);
        $this->get($other_page->permanent_link)->assertOk()->assertSee('公開期間内のレコード');
        $this->assertAttachmentResponse($published_file, false);
        $page->update(['membership_flag' => 0]);

        // 唯一の配置先がログイン必須になれば、ゲストは公開期間内の添付も取得できない。
        $other_page->update(['membership_flag' => 2]);
        $this->assertAttachmentResponse($published_file, false);
        $frame->update(['bucket_id' => $bucket->id]);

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

        $this->assertAttachmentResponse($own_file, true);
        $this->assertAttachmentResponse($other_file, false);
        $this->assertAttachmentResponse($temporary_file, true);

        // 投稿権限があるモデレータは、他人の公開終了レコードも閲覧できる。
        $this->actingAs($moderator)->get($list_url)->assertOk()
            ->assertSee('他人の終了レコード');

        $this->assertAttachmentResponse($other_file, true);
        $this->get("/file/{$temporary_file->id}")->assertNotFound();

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

        $database->data_save_flag = 1;
        $database->save();
        $file_column_id = DatabasesInputCols::where('databases_inputs_id', $published->id)
            ->where('value', $published_file->id)
            ->value('databases_columns_id');
        $store_url = "/redirect/plugin/databases/publicStore/{$page->id}/{$frame->id}";
        $this->actingAs($admin);
        // 他人の一時添付や、別レコード・別カラムの確定済み添付は流用できない。
        $other_page_file = $this->createAttachment($published, $other_page->id, DatabaseColumnType::file, true);
        $record_count = DatabasesInputs::where('databases_id', $database->id)->count();
        foreach ([
            [$store_url, $temporary_file],
            [$store_url, $other_page_file],
            [$store_url, $published_file],
            ["$store_url/{$published->id}", $other_file],
            ["$store_url/{$other_expired->id}", $other_file],
        ] as [$url, $invalid_file]) {
            $this->post($url, [
                'databases_columns_value' => [$file_column_id => $invalid_file->id],
                'posted_at' => '2026-06-19 10:00',
            ])->assertRedirect();
            $this->assertSame($record_count, DatabasesInputs::where('databases_id', $database->id)->count());
        }
        $this->assertTrue((bool) $temporary_file->fresh()->temporary_flag);
        $this->assertSame(1, DatabasesInputCols::where('databases_columns_id', $file_column_id)->count());

        // 元のレコードの同じカラムでは添付を維持できる。
        $this->post("$store_url/{$published->id}", [
            'databases_columns_value' => [$file_column_id => $published_file->id],
            'posted_at' => '2026-06-19 10:00',
        ])->assertRedirect();
        $this->assertAttachmentResponse($published_file, true);

        // 更新前の確認画面から保存した添付にも、公開終了日時が適用される。
        Uploads::whereKey($temporary_file->id)->update(['check_method' => null, 'created_id' => $admin->id]);
        $this->actingAs($admin)->post("/redirect/plugin/databases/publicStore/{$page->id}/{$frame->id}", [
            'databases_columns_value' => [
                $column->id => '更新前に確認した添付のレコード',
                $file_column_id => $temporary_file->id,
            ],
            'posted_at' => '2026-06-19 10:00',
            'expires_at' => '2026-06-20 12:01',
        ])->assertRedirect();
        $this->assertDatabaseHas('uploads', [
            'id' => $temporary_file->id,
            'temporary_flag' => 0,
            'check_method' => 'canDownloadAttachment',
        ]);
        $this->actingAs($editor);
        $this->assertAttachmentResponse($temporary_file, true);
        $this->travel(1)->minute();
        $this->assertAttachmentResponse($temporary_file, false);
    }

    /**
     * 指定の投稿に添付を保存する。一時ファイルは確認画面と同様にカラムへ紐づけない。
     */
    private function createAttachment(DatabasesInputs $record, int $page_id, string $type, bool $temporary = false): Uploads
    {
        $extension = [DatabaseColumnType::file => 'txt', DatabaseColumnType::image => 'png', DatabaseColumnType::video => 'mp4'][$type];
        $upload = Uploads::factory()->create([
            'plugin_name' => 'databases',
            'page_id' => $page_id,
            'extension' => $extension,
            'client_original_name' => "sample.{$extension}",
            'temporary_flag' => $temporary ? 1 : 0,
            'check_method' => 'canDownloadAttachment',
            'created_id' => $record->fresh()->created_id,
        ]);
        $path = $this->getDirectory($upload->id) . "/{$upload->id}.{$upload->extension}";
        Storage::put($path, 'attachment content');
        $this->beforeApplicationDestroyed(function () use ($path) {
            Storage::delete($path);
        });

        if (!$temporary) {
            $column = new DatabasesColumns();
            $column->databases_id = $record->databases_id;
            $column->column_type = $type;
            $column->column_name = '添付';
            $column->required = 0;
            $column->display_sequence = 2;
            $column->save();

            DatabasesInputCols::create([
                'databases_inputs_id' => $record->id,
                'databases_columns_id' => $column->id,
                'value' => $upload->id,
            ]);
        }

        return $upload;
    }

    /**
     * 拒否時は共通の代替画像を返すため、ステータスに加えて配信したファイルを確認する。
     */
    private function assertAttachmentResponse(Uploads $upload, bool $allowed, string $query = ''): void
    {
        $response = $this->get("/file/{$upload->id}{$query}")->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $path = $allowed
            ? storage_path('app/' . $this->getDirectory($upload->id) . "/{$upload->id}.{$upload->extension}")
            : storage_path(config('connect.forbidden_image_path'));
        $this->assertSame($path, $response->baseResponse->getFile()->getPathname());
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
    private function createRecord(Databases $database, DatabasesColumns $column, User $owner, string $title, ?Carbon $expires_at): DatabasesInputs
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
