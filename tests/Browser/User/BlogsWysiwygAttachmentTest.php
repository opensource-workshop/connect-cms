<?php

namespace Tests\Browser\User;

use App\Enums\StatusType;
use App\Models\Common\Buckets;
use App\Models\Common\Frame;
use App\Models\Common\Page;
use App\Models\Common\Uploads;
use App\Models\User\Blogs\Blogs;
use App\Models\User\Blogs\BlogsPosts;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * ブログのWYSIWYGの添付ファイルテスト
 */
class BlogsWysiwygAttachmentTest extends DuskTestCase
{
    private $post_id;
    private $blog_id;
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
        $this->addPluginFirst('blogs', '/test/blog-wysiwyg-attachment', 2, false);

        $this->frame_id = $this->test_frame->id;
        $this->page_id = $this->test_frame->page_id;

        $bucket = Buckets::create([
            'bucket_name' => 'WYSIWYG添付テストブログ',
            'plugin_name' => 'blogs',
            'container_page_id' => $this->page_id,
        ]);
        $this->bucket_id = $bucket->id;

        $blog = Blogs::create([
            'bucket_id' => $bucket->id,
            'blog_name' => 'WYSIWYG添付テストブログ',
        ]);
        $this->blog_id = $blog->id;

        $this->test_frame->bucket_id = $bucket->id;
        $this->test_frame->save();

        $this->browse(function (Browser $browser) {
            $browser->visit('/plugin/blogs/create/' . $this->test_frame->page_id . '/' . $this->test_frame->id)
                ->attach('#cc-file-upload-file1-' . $this->frame_id, dirname(__DIR__) . '/Common/wysiwyg/face_and_dog.jpg')
                ->click('button[aria-label="ファイルアップロード"]')
                ->waitForText('ファイルアップロード')
                ->pause(300)
                ->click('.tox-dialog__footer button:nth-child(2)')
                ->waitUntilMissing('.tox-dialog')
                ->pause(1000)
                ->type('post_title', 'WYSIWYG添付テスト記事')
                ->pause(500)
                ->press('登録確定')
                ->pause(1000);
        });

        $upload = Uploads::where('plugin_name', 'blogs')
            ->where('page_id', $this->page_id)
            ->latest('id')
            ->first();
        $this->assertNotNull($upload);
        $this->upload_id = $upload->id;
        // ここをチェック
        $this->assertNull($upload->check_method, 'WYSIWYG添付のファイルは、記事を公開してもcheck_methodがNULLのままであること（=今まで通り動作が変わらない）');

        // （おまけチェック）
        $post = BlogsPosts::where('blogs_id', Blogs::where('bucket_id', $bucket->id)->first()->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($post);
        $this->post_id = $post->id;
        $this->assertEquals(StatusType::active, $post->status);
        $this->assertStringContainsString('/file/' . $upload->id, $post->post_text);
    }

    protected function tearDown(): void
    {
        if ($this->post_id) {
            BlogsPosts::whereKey($this->post_id)->forceDelete();
        }
        if ($this->upload_id) {
            $upload = Uploads::find($this->upload_id);
            if ($upload) {
                Storage::delete($this->getDirectory($upload->id) . '/' . $upload->id . '.' . $upload->extension);
                $upload->delete();
            }
        }
        if ($this->blog_id) {
            Blogs::whereKey($this->blog_id)->delete();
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
