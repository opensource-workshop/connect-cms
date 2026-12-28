<?php

namespace Tests\Browser\User;

use App\Enums\StatusType;
use App\Models\Common\Buckets;
use App\Models\Common\Frame;
use App\Models\Common\Page;
use App\Models\Common\Uploads;
use App\Models\User\Bbses\Bbs;
use App\Models\User\Bbses\BbsPost;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * 掲示板のWYSIWYGの添付ファイルテスト
 */
class BbsesWysiwygAttachmentTest extends DuskTestCase
{
    private $post_id;
    private $bbs_id;
    private $bucket_id;
    private $upload_id;
    private $frame_id;
    private $page_id;

    /**
     * WYSIWYGで添付ファイルテストを付けた時のチェック方式はNULLのままであること（回帰テスト）
     *
     * @group user
     */
    public function testPublishedPostKeepsWysiwygUploadCheckMethodNull(): void
    {
        $this->login(1);
        $this->addPluginFirst('bbses', '/test/bbs-wysiwyg-attachment', 2, false);

        $this->frame_id = $this->test_frame->id;
        $this->page_id = $this->test_frame->page_id;

        $bucket = Buckets::create([
            'bucket_name' => 'WYSIWYG添付テスト掲示板',
            'plugin_name' => 'bbses',
            'container_page_id' => $this->page_id,
        ]);
        $this->bucket_id = $bucket->id;

        $bbs = Bbs::create([
            'bucket_id' => $bucket->id,
            'name' => 'WYSIWYG添付テスト掲示板',
        ]);
        $this->bbs_id = $bbs->id;

        $this->test_frame->bucket_id = $bucket->id;
        $this->test_frame->save();

        $this->browse(function (Browser $browser) {
            $browser->visit('/plugin/bbses/edit/' . $this->test_frame->page_id . '/' . $this->test_frame->id)
                ->attach('#cc-file-upload-file1-' . $this->frame_id, dirname(__DIR__) . '/Common/wysiwyg/face_and_dog.jpg')
                ->click('button[aria-label="ファイルアップロード"]')
                ->waitForText('ファイルアップロード')
                ->pause(300)
                ->click('.tox-dialog__footer button:nth-child(2)')
                ->waitUntilMissing('.tox-dialog')
                ->pause(1000)
                ->type('title', 'WYSIWYG添付テスト投稿')
                ->pause(500)
                ->press('登録確定')
                ->acceptDialog()
                ->pause(1000);
        });

        $upload = Uploads::where('plugin_name', 'bbses')
            ->where('page_id', $this->page_id)
            ->latest('id')
            ->first();
        $this->assertNotNull($upload);
        $this->upload_id = $upload->id;
        // ここをチェック
        $this->assertNull($upload->check_method, 'WYSIWYG添付のファイルは、記事を公開してもcheck_methodがNULLのままであること（=今まで通り動作が変わらない）');

        // （おまけチェック）
        $post = BbsPost::where('bbs_id', $bbs->id)->latest('id')->first();
        $this->assertNotNull($post);
        $this->post_id = $post->id;
        $this->assertEquals(StatusType::active, $post->status);
        $this->assertStringContainsString('/file/' . $upload->id, $post->body);
    }

    protected function tearDown(): void
    {
        if ($this->post_id) {
            BbsPost::whereKey($this->post_id)->forceDelete();
        }
        if ($this->upload_id) {
            $upload = Uploads::find($this->upload_id);
            if ($upload) {
                Storage::delete($this->getDirectory($upload->id) . '/' . $upload->id . '.' . $upload->extension);
                $upload->delete();
            }
        }
        if ($this->bbs_id) {
            Bbs::whereKey($this->bbs_id)->forceDelete();
        }
        if ($this->bucket_id) {
            Buckets::whereKey($this->bucket_id)->delete();
        }
        if ($this->frame_id) {
            Frame::whereKey($this->frame_id)->delete();
        }
        if ($this->page_id) {
            Page::whereKey($this->page_id)->delete();
        }

        parent::tearDown();
    }
}
