<?php

namespace Tests\Browser\User;

use App\Enums\AreaType;
use App\Enums\FormColumnType;
use App\Enums\FormMode;
use App\Enums\FormStatusType;
use App\Enums\PluginName;
use App\Enums\StatusType;
use App\Models\Common\Buckets;
use App\Models\Common\Frame;
use App\Models\Common\Group;
use App\Models\Common\GroupUser;
use App\Models\Common\PageRole;
use App\Models\Common\Uploads;
use App\Models\Core\UsersRoles;
use App\Models\User\Bbses\Bbs;
use App\Models\User\Bbses\BbsPost;
use App\Models\User\Blogs\Blogs;
use App\Models\User\Blogs\BlogsPosts;
use App\Models\User\Faqs\Faqs;
use App\Models\User\Faqs\FaqsPosts;
use App\Models\User\Forms\Forms;
use App\Models\User\Forms\FormsColumns;
use App\Models\User\Forms\FormsInputCols;
use App\Models\User\Forms\FormsInputs;
use App\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * フォームの他プラグイン連携テスト
 *
 * @see https://github.com/opensource-workshop/connect-cms/wiki/Dusk#テスト実行 [How to test]
 */
class FormsPluginLinkageTest extends DuskTestCase
{
    private const LINKAGE_TEXT = "フォーム連携の本文です。\n2行目の本文です。\n3行目の本文です。";

    /** @var Frame フォームフレーム */
    private $form_frame;

    /** @var Frame ブログ連携フレーム */
    private $blogs_frame;

    /** @var Frame 非連携のブログフレーム（同じバケツを共有） */
    private $second_blogs_frame;

    /** @var Frame 掲示板連携フレーム */
    private $bbses_frame;

    /** @var Frame 2ページ目の掲示板フレーム（同じバケツを共有） */
    private $second_bbses_frame;

    /** @var Frame FAQ連携フレーム */
    private $faqs_frame;

    /** @var Forms フォーム */
    private $form;

    /** @var FormsColumns 連携本文用の項目 */
    private $text_column;

    /** @var FormsColumns 1行テキスト項目 */
    private $name_column;

    /** @var FormsColumns ファイル項目 */
    private $file_column;

    /** @var array 作成した権限テストユーザ */
    private $temporary_access_users = [];

    /** @var int 編集者テスト用グループID */
    private $editor_group_id;

    /**
     * 添付ファイルありでフォームのブログ・掲示板・FAQ連携を検証する
     *
     * @group user
     * @see https://readouble.com/laravel/6.x/ja/dusk.html#running-tests
     */
    public function testOtherPluginsLinkageWithAttachment()
    {
        // 準備
        //
        $this->init();

        $this->login(1);
        $this->createLinkageTargets();
        $this->createForm();
        $this->configureLinkage();

        $this->logout();
        $this->submitForm(true);

        // 連携テスト
        //
        $this->login(1);
        $this->registerOtherPlugins();
        $this->assertLinkagePosts(true);
    }

    /**
     * 添付ファイルなしでも他プラグインへ連携できることを検証する
     *
     * @group user
     */
    public function testOtherPluginsLinkageWithoutAttachment()
    {
        // 準備
        //
        $this->init();

        $this->login(1);
        $this->createLinkageTargets();
        $this->createForm();
        $this->configureLinkage();

        $this->logout();
        $this->submitForm(false);

        // 連携テスト
        //
        $this->login(1);
        $this->registerOtherPlugins();
        $this->assertLinkagePosts(false);
    }

    /**
     * ページ権限で編集者になった連携者が、（連携直後=一時保存でも）自分の連携記事と添付ファイルを閲覧できることを検証する
     *
     * @group user
     */
    public function testPagePermissionOwnLinkedPostIsVisibleAndAttachmentDownloadable()
    {
        // 準備
        //
        $this->init();

        $linker = User::findOrFail(1);
        $this->login($linker->id);
        $this->createLinkageTargets();
        $this->createForm();
        $this->configureLinkage();

        $this->logout();
        $this->submitForm(true);

        $this->configurePagePermissionsForLinkedPages($linker, [
            $this->blogs_frame,
            $this->bbses_frame,
            $this->faqs_frame,
        ]);

        // 連携テスト
        //
        $this->login($linker->id);
        $this->registerOtherPlugins();

        // blog：連携記事
        //
        $blogs_id = Blogs::where('bucket_id', $this->blogs_frame->bucket_id)->first()->id;
        $blog_post = BlogsPosts::where('blogs_id', $blogs_id)
            ->where('post_title', 'フォーム「連携テストフォーム」から連携')
            ->latest('id')
            ->first();
        $this->assertNotNull($blog_post, '連携した記事が作成されていること');
        $this->assertEquals($linker->id, $blog_post->created_id, '連携した記事の作成者が、連携者本人であること');
        $this->assertEquals(StatusType::temporary, $blog_post->status);

        // blog：他の利用者の記事
        //
        $other_user = User::factory()->create();
        $this->temporary_access_users[] = $other_user->id;
        $other_post = BlogsPosts::create([
            'blogs_id' => $blogs_id,
            'post_title' => '他の利用者の一時保存記事',
            'posted_at' => now(),
            'post_text' => '他の利用者の記事',
            'read_more_flag' => 0,
            'status' => StatusType::temporary,
            'created_id' => $other_user->id,
        ]);
        $other_post->contents_id = $other_post->id;
        $other_post->save();

        // （連携直後=一時保存でも）自分の連携記事と添付ファイルを閲覧できることを検証
        $this->assertPagePermissionLinkedPostAndFile(
            '/test/linkage-blog',
            $blog_post->post_title,
            $blog_post->post_text,
            'ページ権限（編集者）・ブログ連携者本人'
        );

        // bbs
        //
        $bbs_post = BbsPost::where('bbs_id', Bbs::where('bucket_id', $this->bbses_frame->bucket_id)->first()->id)
            ->where('title', 'フォーム「連携テストフォーム」から連携')
            ->latest('id')
            ->first();
        $this->assertNotNull($bbs_post, '掲示板に連携した記事が作成されていること');
        $this->assertEquals($linker->id, $bbs_post->created_id, '掲示板連携記事の作成者が連携者本人であること');
        $this->assertEquals(StatusType::temporary, $bbs_post->status);
        $this->assertPagePermissionLinkedPostAndFile(
            '/test/linkage-bbs',
            $bbs_post->title,
            $bbs_post->body,
            'ページ権限（編集者）・掲示板連携者本人'
        );

        // faq
        //
        $faq_post = FaqsPosts::where('faqs_id', Faqs::where('bucket_id', $this->faqs_frame->bucket_id)->first()->id)
            ->where('post_title', 'フォーム「連携テストフォーム」から連携')
            ->latest('id')
            ->first();
        $this->assertNotNull($faq_post, 'FAQに連携した記事が作成されていること');
        $this->assertEquals($linker->id, $faq_post->created_id, 'FAQ連携記事の作成者が連携者本人であること');
        $this->assertEquals(StatusType::temporary, $faq_post->status);
        $this->assertPagePermissionLinkedPostAndFile(
            '/test/linkage-faq',
            $faq_post->post_title,
            $faq_post->post_text,
            'ページ権限（編集者）・FAQ連携者本人',
            '#button_collapse_faq' . $faq_post->id
        );
    }

    /**
     * （基記事から連携ファイルリンクを削除し）別バケツの記事に基記事連携ファイルリンクを張った場合のダウンロード可否を検証する
     * ※ 基記事から連携ファイルリンクを削除した場合と同じ動作
     *
     * @group user
     */
    public function testLinkRemovedFromBasePostAndAddedToAnotherBucket()
    {
        // 準備
        //
        $linker = $this->createTemporaryAccessUser('role_article_admin');     // コンテンツ管理者（一時的）
        $editor = $this->createTemporaryAccessUser('role_reporter');
        $approver = $this->createTemporaryAccessUser('role_approval');
        $moderator = $this->createTemporaryAccessUser('role_article');

        $this->init();

        // 連携者でログイン
        $this->login($linker->id);

        $this->createLinkageTargets();
        $this->createForm();
        $this->configureLinkage();

        $this->submitForm(true);

        // フォームの登録一覧から連携
        $this->registerOtherPlugins();

        // blog のみでチェック
        //
        $blogs_id = Blogs::where('bucket_id', $this->blogs_frame->bucket_id)->first()->id;
        $base_post = BlogsPosts::where('blogs_id', $blogs_id)
            ->where('post_title', 'フォーム「連携テストフォーム」から連携')
            ->latest('id')
            ->first();
        $this->assertNotNull($base_post, '基となるブログ連携記事が作成されていること');
        $this->assertEquals($linker->id, $base_post->created_id, '基記事の作成者が連携者であること');

        $this->assertSame(1, preg_match('/\/file\/(\d+)/', $base_post->post_text, $matches), '基記事本文に連携ファイルリンクがあること');
        $linked_upload = Uploads::find((int) $matches[1]);
        $this->assertNotNull($linked_upload, '連携ファイルレコードがあること');

        $actual_hash = hash('sha256', Storage::get($this->getDirectory($linked_upload->id) . '/' . $linked_upload->id . '.' . $linked_upload->extension));
        $forbidden_hash = hash('sha256', file_get_contents(storage_path(config('connect.forbidden_image_path'))));

        // 基記事からリンクを削除
        //
        $base_post->status = StatusType::active;
        $base_post->posted_at = now()->subMinute();
        // 記事上書きで、連携ファイルリンクを削除
        $base_post->post_text = '<p>基記事から連携ファイルリンクを削除しました。</p>';
        $base_post->save();

        $this->assertStringNotContainsString('/file/', $base_post->fresh()->post_text, '基記事本文から連携ファイルリンクを削除したこと');

        // 別バケツに記事を作成し、削除したリンクを張る
        //
        $this->addPluginFirst(PluginName::getPluginName(PluginName::blogs), '/test/linkage-other-blog', AreaType::main);

        $other_bucket = Buckets::create([
            'bucket_name' => '連携ファイル別バケツテスト',
            'plugin_name' => PluginName::getPluginName(PluginName::blogs),
            'container_page_id' => $this->test_frame->page_id,
        ]);
        $other_blog = Blogs::create([
            'bucket_id' => $other_bucket->id,
            'blog_name' => '連携ファイル別バケツテスト',
        ]);
        // 別ページのフレームに別バケツを設定
        $this->test_frame->bucket_id = $other_bucket->id;
        $this->test_frame->save();

        $other_post = BlogsPosts::create([
            'blogs_id' => $other_blog->id,
            'post_title' => '別バケツの記事から削除済みリンクを参照',
            'posted_at' => now()->subMinute(),
            // 別バケツ記事に基記事の連携ファイルリンクを貼る
            'post_text' => '<p>別バケツの記事です。</p><a href="/file/' . $linked_upload->id . '">ドキュメント.pdf</a>',
            'read_more_flag' => 0,
            'status' => StatusType::active,
            'created_id' => $linker->id,
        ]);
        $other_post->contents_id = $other_post->id;
        $other_post->save();

        $this->assertEquals($linker->id, $other_post->fresh()->created_id, '別バケツの記事の作成者が連携者であること');
        $this->assertStringContainsString('/file/' . $linked_upload->id, $other_post->fresh()->post_text, '別バケツの記事に基記事の連携ファイルリンクを張ったこと');

        // ダウンロード検証前に、連携した人を編集者へ降格（ページ権限で編集者に降格した時を想定して、疑似的に再現）
        $this->downgradeUserToEditor($linker);

        $this->browse(function (Browser $browser) use ($linked_upload, $actual_hash, $forbidden_hash, $editor, $approver, $moderator, $linker) {
            $browser->logout()->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, '別バケツ・未ログイン');

            $browser->loginAs($editor)->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, '別バケツ・編集者');

            $browser->loginAs($approver)->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, '別バケツ・承認者');

            $browser->loginAs($linker)->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, '別バケツ・自分（連携した人）');

            $browser->loginAs($moderator)->visit('/');
            // 取得できる
            $this->assertDownloadedHash($browser, $linked_upload, $actual_hash, '別バケツ・モデレータ');

            $browser->logout();
        });
    }

    /**
     * テストデータの初期処理
     */
    private function init()
    {
        Forms::truncate();
        FormsColumns::truncate();
        FormsInputCols::truncate();
        FormsInputs::truncate();

        BlogsPosts::truncate();
        BbsPost::truncate();
        FaqsPosts::truncate();

        Blogs::truncate();
        Bbs::truncate();
        Faqs::truncate();

        Uploads::truncate();
        Storage::deleteDirectory(config('connect.directory_base'));

        $this->initPlugin(PluginName::getPluginName(PluginName::forms), '/test/form-linkage', AreaType::main);
        $this->initPlugin(PluginName::getPluginName(PluginName::blogs), '/test/linkage-blog', AreaType::main);
        $this->initPlugin(PluginName::getPluginName(PluginName::bbses), '/test/linkage-bbs', AreaType::main);
        $this->initPlugin(PluginName::getPluginName(PluginName::faqs), '/test/linkage-faq', AreaType::main);
    }

    /**
     * 連携先フレームとバケツを作成する
     */
    private function createLinkageTargets()
    {
        $this->createTarget(PluginName::getPluginName(PluginName::blogs), 'linkage-blog', '連携先ブログ', new Blogs());

        // 同じバケツを別ページにも配置
        $this->addPluginFirst(PluginName::getPluginName(PluginName::blogs), '/test/linkage-blog2', AreaType::main);
        $this->test_frame->bucket_id = $this->blogs_frame->bucket_id;
        $this->test_frame->save();
        $this->second_blogs_frame = Frame::find($this->test_frame->id);

        $this->createTarget(PluginName::getPluginName(PluginName::bbses), 'linkage-bbs', '連携先掲示板', new Bbs());

        // 同じバケツを別ページにも配置
        $this->addPluginFirst(PluginName::getPluginName(PluginName::bbses), '/test/linkage-bbs2', AreaType::main);
        $this->test_frame->bucket_id = $this->bbses_frame->bucket_id;
        $this->test_frame->save();
        $this->second_bbses_frame = Frame::find($this->test_frame->id);

        $this->createTarget(PluginName::getPluginName(PluginName::faqs), 'linkage-faq', '連携先FAQ', new Faqs());
    }

    /**
     * 指定プラグインの連携先を作成する
     */
    private function createTarget($plugin_name, $linkage_name, $bucket_name, $target)
    {
        $this->addPluginFirst($plugin_name, '/test/' . $linkage_name, AreaType::main);

        $bucket = Buckets::create([
            'bucket_name' => $bucket_name,
            'plugin_name' => $plugin_name,
            'container_page_id' => $this->test_frame->page_id,
        ]);

        $target->bucket_id = $bucket->id;
        if ($plugin_name === PluginName::getPluginName(PluginName::blogs)) {
            // blog
            $target->blog_name = $bucket_name;
        } elseif ($plugin_name === PluginName::getPluginName(PluginName::bbses)) {
            // bbs
            $target->name = $bucket_name;
        } else {
            // faq
            $target->faq_name = $bucket_name;
            $target->view_count = 10;
        }
        $target->save();

        $this->test_frame->bucket_id = $bucket->id;
        $this->test_frame->save();
        $this->{$plugin_name . '_frame'} = Frame::find($this->test_frame->id);
    }

    /**
     * フォームと本文項目を作成する
     */
    private function createForm()
    {
        $this->addPluginFirst(PluginName::getPluginName(PluginName::forms), '/test/form-linkage', 2);

        $bucket = Buckets::create([
            'bucket_name' => '連携テストフォーム',
            'plugin_name' => PluginName::getPluginName(PluginName::forms),
            'container_page_id' => $this->test_frame->page_id,
        ]);

        $this->test_frame->bucket_id = $bucket->id;
        $this->test_frame->save();
        $this->form_frame = Frame::find($this->test_frame->id);

        $this->form = Forms::create([
            'bucket_id' => $bucket->id,
            'forms_name' => '連携テストフォーム',
            'form_mode' => FormMode::form,
            'data_save_flag' => 1,
            'after_message' => '連携テストの送信ありがとうございます。',
        ]);

        $this->text_column = FormsColumns::create([
            'forms_id' => $this->form->id,
            'column_type' => FormColumnType::textarea,
            'column_name' => '連携本文',
            'required' => 1,
            'display_sequence' => 1,
        ]);

        $this->name_column = FormsColumns::create([
            'forms_id' => $this->form->id,
            'column_type' => FormColumnType::text,
            'column_name' => '登録者名',
            'required' => 1,
            'display_sequence' => 2,
        ]);

        $this->file_column = FormsColumns::create([
            'forms_id' => $this->form->id,
            'column_type' => FormColumnType::file,
            'column_name' => '添付ファイル',
            'required' => 0,
            'display_sequence' => 3,
        ]);
    }

    /**
     * フォーム設定画面で3種類の連携先を設定する
     */
    private function configureLinkage()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/plugin/forms/editBuckets/' . $this->form_frame->page_id . '/' . $this->form_frame->id)
                    ->pause(300);

            $browser->driver->executeScript("var el = document.querySelector('.phpdebugbar'); if (el) el.remove();");

            $browser->assertSee('他プラグイン連携')
                    ->click('label[for=other_plugins_register_use_flag]')
                    ->pause(500)
                    ->scrollIntoView('#collapse_other_plugins' . $this->form_frame->id)
                    ->pause(300)
                    ->click('a[href="#blogs' . $this->form_frame->id . '"]')
                    ->pause(300)
                    ->click('label[for=target_plugins_frame_' . $this->blogs_frame->id . ']')
                    ->click('a[href="#bbses' . $this->form_frame->id . '"]')
                    ->pause(300)
                    ->click('label[for=target_plugins_frame_' . $this->bbses_frame->id . ']')
                    ->click('label[for=target_plugins_frame_' . $this->second_bbses_frame->id . ']')
                    ->click('a[href="#faqs' . $this->form_frame->id . '"]')
                    ->pause(300)
                    ->click('label[for=target_plugins_frame_' . $this->faqs_frame->id . ']')
                    ->press('変更確定')
                    ->pause(500);
        });

        // 設定が変更できたか
        //
        $this->form->refresh();
        $this->assertEquals(1, $this->form->other_plugins_register_use_flag);

        $target_ids = explode(',', $this->form->target_frame_ids);
        $this->assertContains((string) $this->blogs_frame->id, $target_ids);
        $this->assertContains((string) $this->bbses_frame->id, $target_ids);
        $this->assertContains((string) $this->second_bbses_frame->id, $target_ids);
        $this->assertEquals($this->bbses_frame->bucket_id, $this->second_bbses_frame->bucket_id);
        $this->assertContains((string) $this->faqs_frame->id, $target_ids);
        $this->assertNotContains((string) $this->second_blogs_frame->id, $target_ids);
        $this->assertEquals($this->blogs_frame->bucket_id, $this->second_blogs_frame->bucket_id);
    }

    /**
     * 一般画面からフォームを送信する
     */
    private function submitForm($with_attachment)
    {
        $this->browse(function (Browser $browser) use ($with_attachment) {
            $browser->visit('/test/form-linkage')
                    ->assertSee('連携テストフォーム')
                    ->type('forms_columns_value[' . $this->name_column->id . ']', '連携テスト太郎')
                    ->type('forms_columns_value[' . $this->text_column->id . ']', self::LINKAGE_TEXT);

            if ($with_attachment) {
                $browser->attach('forms_columns_value[' . $this->file_column->id . ']', __DIR__.'/form/ドキュメント.pdf');
            }

            $browser->press('確認画面へ')
                    ->pause(500)
                    ->assertSee('連携テスト太郎')
                    ->assertSee('フォーム連携の本文です。')
                    ->assertSee('2行目の本文です。')
                    ->assertSee('3行目の本文です。');

            if ($with_attachment) {
                $browser->assertSee('ドキュメント.pdf');
            }
        });

        $this->browse(function (Browser $browser) {
            $browser->press('送信')
                    ->pause(1000);
        });

        $this->browse(function (Browser $browser) {
            $browser->visit('/test/form-linkage')
                    ->pause(500);
        });

        $input = FormsInputs::where('forms_id', $this->form->id)->latest('id')->first();
        $this->assertNotNull($input);
        $this->assertEquals(FormStatusType::active, $input->status);

        $input_col = FormsInputCols::where('forms_inputs_id', $input->id)
            ->where('forms_columns_id', $this->text_column->id)
            ->first();
        $this->assertNotNull($input_col);
        $this->assertEquals(self::LINKAGE_TEXT, $this->normalizeLineEndings($input_col->value));

        $name_col = FormsInputCols::where('forms_inputs_id', $input->id)
            ->where('forms_columns_id', $this->name_column->id)
            ->first();
        $this->assertNotNull($name_col);
        $this->assertEquals('連携テスト太郎', $name_col->value);

        $file_col = FormsInputCols::where('forms_inputs_id', $input->id)
            ->where('forms_columns_id', $this->file_column->id)
            ->first();
        $this->assertNotNull($file_col);

        if ($with_attachment) {
            $upload = Uploads::find($file_col->value);
            $this->assertNotNull($upload);
            $this->assertEquals('ドキュメント.pdf', $upload->client_original_name);
        } else {
            $this->assertTrue(empty($file_col->value), '添付ファイルなしの場合はファイル項目の値が空であること。');
        }
    }

    /**
     * 登録一覧画面から他プラグインへ連携する
     */
    private function registerOtherPlugins()
    {
        $input = FormsInputs::where('forms_id', $this->form->id)->latest('id')->first();

        $this->browse(function (Browser $browser) use ($input) {
            $browser->visit('/plugin/forms/listInputs/' . $this->form_frame->page_id . '/' . $this->form_frame->id)
                    ->assertSee('連携')
                    ->click('button[onclick="submit_register_other_plugins(' . $input->id . ');"]')
                    ->acceptDialog()
                    ->pause(1000);
        });
    }

    /**
     * 連携先に一時保存記事が作成されたことを検証する
     */
    private function assertLinkagePosts($with_attachment = true)
    {
        $title = 'フォーム「連携テストフォーム」から連携';
        $linked_uploads = [];

        // blog
        //
        $blog_post = BlogsPosts::where('blogs_id', Blogs::where('bucket_id', $this->blogs_frame->bucket_id)->first()->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($blog_post, 'ブログ連携記事なし、連携が失敗しています。ログ等を確認してください。');
        $this->assertEquals(StatusType::temporary, $blog_post->status);
        $this->assertEquals($title, $blog_post->post_title);
        $blog_text = $this->normalizeLineEndings($blog_post->post_text);
        $this->assertStringContainsString("フォーム連携の本文です。<br />\n", $blog_text);
        $this->assertStringContainsString('2行目の本文です。', $blog_text);
        $this->assertStringContainsString('3行目の本文です。', $blog_text);
        if ($with_attachment) {
            $this->assertMatchesRegularExpression('/<a href="[^"]+\/file\/\d+"[^>]*>ドキュメント\.pdf<\/a>/', $blog_text);

            $this->assertSame(1, preg_match('/\/file\/(\d+)/', $blog_text, $matches));
            $linked_upload = Uploads::find((int) $matches[1]);
            $this->assertNotNull($linked_upload, 'ブログ連携本文のアップロードファイルレコードがありません。');
            $linked_uploads['blogs'] = $linked_upload;

            $this->assertNotEquals($this->form_frame->page_id, $linked_upload->page_id);
            // 同じバケツを2つのページに配置し、片方だけを連携先に選んだとき、複製ファイルの page_id が選んだフレームのページになる
            $this->assertEquals($this->blogs_frame->page_id, $linked_upload->page_id, 'ブログ連携本文のアップロードファイルのページIDが、選択したブログフレームのページIDであること。');

            $this->browse(function (Browser $browser) {
                $browser->visit('/test/linkage-blog')
                        ->screenshot('user/forms/linkage/images/blog_linkage_with_attachment');
            });
        } else {
            $this->assertStringNotContainsString('/file/', $blog_text);
            $this->assertStringNotContainsString('ドキュメント.pdf', $blog_text);

            $this->browse(function (Browser $browser) {
                $browser->visit('/test/linkage-blog')
                        ->screenshot('user/forms/linkage/images/blog_linkage_no_attachment');
            });
        }

        // bbs
        //
        $bbs_id = Bbs::where('bucket_id', $this->bbses_frame->bucket_id)->first()->id;
        // 同じバケツのフレームを2つとも連携先に選んでも、投稿は1件だけ作られる（二重投稿の防止が保たれている）
        $this->assertEquals(1, BbsPost::where('bbs_id', $bbs_id)->count(), '同じバケツへ2フレームから連携しても、掲示板連携記事は1件であること。');

        $bbs_post = BbsPost::where('bbs_id', $bbs_id)
            ->latest('id')
            ->first();
        $this->assertNotNull($bbs_post, 'BBS連携記事なし、連携が失敗しています。ログ等を確認してください。');
        $this->assertEquals(StatusType::temporary, $bbs_post->status);
        $this->assertEquals($title, $bbs_post->title);
        $bbs_body = $this->normalizeLineEndings($bbs_post->body);
        $this->assertStringContainsString("フォーム連携の本文です。<br />\n", $bbs_body);
        $this->assertStringContainsString('2行目の本文です。', $bbs_body);
        $this->assertStringContainsString('3行目の本文です。', $bbs_body);
        if ($with_attachment) {
            $this->assertMatchesRegularExpression('/<a href="[^"]+\/file\/\d+"[^>]*>ドキュメント\.pdf<\/a>/', $bbs_body);

            $this->assertSame(1, preg_match('/\/file\/(\d+)/', $bbs_body, $matches));
            $linked_upload = Uploads::find((int) $matches[1]);
            $this->assertNotNull($linked_upload, 'BBS連携本文のアップロードファイルレコードがありません。');
            $linked_uploads['bbses'] = $linked_upload;

            $this->browse(function (Browser $browser) {
                $browser->visit('/test/linkage-bbs')
                        ->screenshot('user/forms/linkage/images/bbs_linkage_with_attachment');
            });
        } else {
            $this->assertStringNotContainsString('/file/', $bbs_body);
            $this->assertStringNotContainsString('ドキュメント.pdf', $bbs_body);

             $this->browse(function (Browser $browser) {
                $browser->visit('/test/linkage-bbs')
                    ->screenshot('user/forms/linkage/images/bbs_linkage_no_attachment');
             });
        }

        // faq
        //
        $faq_post = FaqsPosts::where('faqs_id', Faqs::where('bucket_id', $this->faqs_frame->bucket_id)->first()->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($faq_post, 'FAQ連携記事なし、連携が失敗しています。ログ等を確認してください。');
        $this->assertEquals(StatusType::temporary, $faq_post->status);
        $this->assertEquals($title, $faq_post->post_title);
        $faq_text = $this->normalizeLineEndings($faq_post->post_text);
        $this->assertStringContainsString("フォーム連携の本文です。<br />\n", $faq_text);
        $this->assertStringContainsString('2行目の本文です。', $faq_text);
        $this->assertStringContainsString('3行目の本文です。', $faq_text);
        if ($with_attachment) {
            $this->assertMatchesRegularExpression('/<a href="[^"]+\/file\/\d+"[^>]*>ドキュメント\.pdf<\/a>/', $faq_text);

            $this->assertSame(1, preg_match('/\/file\/(\d+)/', $faq_text, $matches));
            $linked_upload = Uploads::find((int) $matches[1]);
            $this->assertNotNull($linked_upload, 'FAQ連携本文のアップロードファイルレコードがありません。');
            $linked_uploads['faqs'] = $linked_upload;

            $this->browse(function (Browser $browser) use ($faq_post) {
                $browser->visit('/test/linkage-faq')
                        ->click('#button_collapse_faq' . $faq_post->id)
                        ->pause(500)
                        ->screenshot('user/forms/linkage/images/faq_linkage_with_attachment');
            });
        } else {
            $this->assertStringNotContainsString('/file/', $faq_text);
            $this->assertStringNotContainsString('ドキュメント.pdf', $faq_text);

            $this->browse(function (Browser $browser) use ($faq_post) {
                $browser->visit('/test/linkage-faq')
                        ->click('#button_collapse_faq' . $faq_post->id)
                        ->pause(500)
                        ->screenshot('user/forms/linkage/images/faq_linkage_no_attachment');
            });
        }

        if ($with_attachment) {
            $published_posts = [
                'blogs' => $blog_post,
                'bbses' => $bbs_post,
                'faqs' => $faq_post,
            ];
            $this->assertTemporaryLinkedAttachmentPermission($linked_uploads, $published_posts);
        }
    }

    /**
     * 連携した記事に含まれる添付ファイルについて権限別のダウンロード可否を検証する
     */
    private function assertTemporaryLinkedAttachmentPermission(array $linked_uploads, array $published_posts = [])
    {
        $editor = $this->createTemporaryAccessUser('role_reporter');
        $approver = $this->createTemporaryAccessUser('role_approval');
        $moderator = $this->createTemporaryAccessUser('role_article');

        $forbidden_hash = hash('sha256', file_get_contents(storage_path(config('connect.forbidden_image_path'))));
        $actual_hashes = [];

        foreach ($linked_uploads as $plugin_name => $linked_upload) {
            $actual_hashes[$plugin_name] = hash('sha256', Storage::get($this->getDirectory($linked_upload->id) . '/' . $linked_upload->id . '.' . $linked_upload->extension));
        }

        // 連携直後テスト（連携直後の記事は一時保存。その状態での記事内添付ファイルのダウンロード可否テスト）
        //
        $this->browse(function (Browser $browser) use ($linked_uploads, $actual_hashes, $editor, $approver, $moderator, $forbidden_hash) {
            $browser->logout()->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・未ログイン');
            }

            $browser->loginAs($editor)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・編集者');
            }

            $browser->loginAs($approver)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・承認者');
            }

            $browser->loginAs($moderator)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // ダウンロード可
                $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・モデレータ');
            }

            $browser->logout();
        });

        if (!empty($published_posts)) {
            // 公開後テスト
            //
            foreach ($published_posts as $plugin_name => $published_post) {
                // 公開状態に変更
                $published_post->status = StatusType::active;
                // bbses に posted_at なし
                if ($plugin_name !== 'bbses') {
                    $published_post->posted_at = now()->subMinute();
                }
                $published_post->save();

                $this->assertEquals(StatusType::active, $published_post->fresh()->status, $plugin_name . 'の連携した記事が公開状態であること');
            }

            $this->browse(function (Browser $browser) use ($linked_uploads, $actual_hashes, $editor, $approver, $moderator) {
                $browser->logout()->visit('/');
                foreach ($linked_uploads as $plugin_name => $linked_upload) {
                    // ダウンロード可
                    $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・公開後・未ログイン');
                }

                $browser->loginAs($editor)->visit('/');
                foreach ($linked_uploads as $plugin_name => $linked_upload) {
                    // ダウンロード可
                    $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・公開後・編集者');
                }

                $browser->loginAs($approver)->visit('/');
                foreach ($linked_uploads as $plugin_name => $linked_upload) {
                    // ダウンロード可
                    $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・公開後・承認者');
                }

                $browser->loginAs($moderator)->visit('/');
                foreach ($linked_uploads as $plugin_name => $linked_upload) {
                    // ダウンロード可
                    $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・公開後・モデレータ');
                }

                $browser->logout();
            });

            // （公開後）未来記事テスト
            //
            $future_posted_at = now()->addDay();
            $future_plugin_names = ['blogs', 'faqs'];
            foreach ($future_plugin_names as $plugin_name) {
                // 未来日時に変更
                $published_posts[$plugin_name]->posted_at = $future_posted_at;
                $published_posts[$plugin_name]->save();

                $this->assertTrue(
                    $published_posts[$plugin_name]->fresh()->posted_at->gt(now()),
                    $plugin_name . 'の連携した公開記事の posted_at が未来日時であること'
                );
            }

            $this->browse(function (Browser $browser) use ($linked_uploads, $actual_hashes, $editor, $approver, $moderator, $forbidden_hash, $future_plugin_names) {
                $browser->logout()->visit('/');
                foreach ($future_plugin_names as $plugin_name) {
                    // forbidden
                    $this->assertDownloadedHash($browser, $linked_uploads[$plugin_name], $forbidden_hash, $plugin_name . '・未来記事・未ログイン');
                }

                $browser->loginAs($editor)->visit('/');
                foreach ($future_plugin_names as $plugin_name) {
                    // forbidden
                    $this->assertDownloadedHash($browser, $linked_uploads[$plugin_name], $forbidden_hash, $plugin_name . '・未来記事・編集者');
                }

                $browser->loginAs($moderator)->visit('/');
                foreach ($future_plugin_names as $plugin_name) {
                    // ダウンロード可
                    $this->assertDownloadedHash($browser, $linked_uploads[$plugin_name], $actual_hashes[$plugin_name], $plugin_name . '・未来記事・モデレータ');
                }

                $browser->loginAs($approver)->visit('/');
                foreach ($future_plugin_names as $plugin_name) {
                    // ダウンロード可
                    $this->assertDownloadedHash($browser, $linked_uploads[$plugin_name], $actual_hashes[$plugin_name], $plugin_name . '・未来記事・承認者');
                }

                $browser->logout();
            });
        }

        // （公開後）本文からリンクを削除
        //
        foreach ($published_posts as $plugin_name => $published_post) {
            if ($plugin_name === 'blogs') {
                // blog
                //
                $published_post->posted_at = now()->subMinute();
                // 記事を上書きしてリンクをなくす
                $published_post->post_text = '<p>本文から添付リンクを削除しました。</p>';
            } elseif ($plugin_name === 'bbses') {
                // bbs
                //
                $published_post->body = '本文から添付リンクを削除しました。';
            } else {
                // faq
                //
                $published_post->posted_at = now()->subMinute();
                $published_post->post_text = '<p>本文から添付リンクを削除しました。</p>';
            }
            $published_post->save();

            $body_column = $plugin_name === 'bbses' ? 'body' : 'post_text';
            $this->assertStringNotContainsString('/file/', $published_post->fresh()->{$body_column}, $plugin_name . 'の記事本文から添付リンクを削除したこと');
        }

        $this->browse(function (Browser $browser) use ($linked_uploads, $actual_hashes, $editor, $approver, $moderator, $forbidden_hash) {
            $browser->logout()->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・リンク削除後・未ログイン');
            }

            $browser->loginAs($editor)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・リンク削除後・編集者');
            }

            $browser->loginAs($approver)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・リンク削除後・承認者');
            }

            $browser->loginAs($moderator)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // ダウンロード可
                $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・リンク削除後・モデレータ');
            }

            $browser->logout();
        });

        // （公開後）/file/2 と /file/20 の判定境界テスト
        //
        // /file/2を含む連携記事は blog だったので blog を指定
        $this->assertFileIdPrefixBoundary($linked_uploads['blogs'], $published_posts['blogs']);

        // （公開後）連携記事を削除
        //
        foreach ($published_posts as $plugin_name => $published_post) {
            $published_post->delete();
            $trashed_post = $published_post->newQueryWithoutScopes()->whereKey($published_post->id)->first();
            $this->assertNotNull($trashed_post, $plugin_name . 'の投稿を論理削除したこと');
            $this->assertNotNull($trashed_post->deleted_at, $plugin_name . 'の投稿のdeleted_atが設定されていること');
        }

        $this->browse(function (Browser $browser) use ($linked_uploads, $actual_hashes, $editor, $approver, $moderator, $forbidden_hash) {
            $browser->logout()->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・投稿削除後・未ログイン');
            }

            $browser->loginAs($editor)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・投稿削除後・編集者');
            }

            $browser->loginAs($approver)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // forbidden
                $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, $plugin_name . '・投稿削除後・承認者');
            }

            $browser->loginAs($moderator)->visit('/');
            foreach ($linked_uploads as $plugin_name => $linked_upload) {
                // ダウンロード可
                $this->assertDownloadedHash($browser, $linked_upload, $actual_hashes[$plugin_name], $plugin_name . '・投稿削除後・モデレータ');
            }

            $browser->logout();
        });
    }

    /**
     * 指定ユーザを編集者へ降格する
     */
    private function downgradeUserToEditor(User $member)
    {
        $base_roles = UsersRoles::where('users_id', $member->id)
            ->where('target', 'base')
            ->get();

        foreach ($base_roles as $base_role) {
            $base_role->role_name = 'role_reporter';
            $base_role->save();
        }
    }

    /**
     * 指定ロールを持つテストユーザを作成する
     */
    private function createTemporaryAccessUser($role_name)
    {
        $user = User::factory()->create();
        UsersRoles::factory()->create([
            'users_id' => $user->id,
            'target' => 'base',
            'role_name' => $role_name,
            'role_value' => 1,
        ]);
        $this->temporary_access_users[] = $user->id;

        return $user;
    }

    /**
     * 指定フレームのページ権限で、参加者を編集者権限にする
     */
    private function configurePagePermissionsForLinkedPages(User $member, array $frames)
    {
        $group = Group::create(['name' => 'フォーム連携メンバーシップテスト']);
        $this->editor_group_id = $group->id;

        GroupUser::create([
            'group_id' => $group->id,
            'user_id' => $member->id,
        ]);

        foreach ($frames as $frame) {
            PageRole::create([
                'page_id' => $frame->page_id,
                'group_id' => $group->id,
                'target' => 'base',
                'role_name' => 'role_reporter',
                'role_value' => 1,
            ]);
        }
    }

    /**
     * ページ権限で編集者になった連携者が、自分の記事と添付ファイルを閲覧できることを検証する
     */
    private function assertPagePermissionLinkedPostAndFile($url, $title, $body, $role_label, $expand_selector = null)
    {
        $this->assertSame(1, preg_match('/\/file\/(\d+)/', $body, $matches), $role_label . 'の本文に添付ファイルリンクがあること');
        $linked_upload = Uploads::find((int) $matches[1]);
        $this->assertNotNull($linked_upload, $role_label . 'の添付ファイルレコードがあること');
        $actual_hash = hash('sha256', Storage::get($this->getDirectory($linked_upload->id) . '/' . $linked_upload->id . '.' . $linked_upload->extension));

        $this->browse(function (Browser $browser) use ($url, $title, $linked_upload, $actual_hash, $role_label, $expand_selector) {
            $browser->visit($url);
            if ($expand_selector) {
                $browser->click($expand_selector)->pause(300);
            }
            $browser->assertSee($title);

            // 連携した本人＋ページ権限で編集者に降格しても、ダウンロード可
            $this->assertDownloadedHash($browser, $linked_upload, $actual_hash, $role_label);
        });
    }

    /**
     * /file/{id} のレスポンス実体が期待ハッシュと一致すること（同じファイルだよね）を検証する
     * （/file/{id}/のURL直打ちでチェック）
     */
    private function assertDownloadedHash(Browser $browser, Uploads $linked_upload, $expected_hash, $role_label)
    {
        $script = "var done = arguments[arguments.length - 1];"
            . "fetch('/file/" . (int) $linked_upload->id . "', {credentials: 'same-origin'})"
            . ".then(function(response){ return response.arrayBuffer().then(function(buffer){"
            . "done({status:response.status, bytes:Array.from(new Uint8Array(buffer))});"
            . "}); }).catch(function(error){ done({error:String(error), bytes:[]}); });";

        $result = $browser->driver->executeAsyncScript($script);
        $this->assertArrayHasKey('bytes', $result, $role_label . 'のレスポンス取得');

        $bytes = '';
        foreach ($result['bytes'] as $byte) {
            $bytes .= chr((int) $byte);
        }

        $this->assertEquals($expected_hash, hash('sha256', $bytes), $role_label . 'の連携した添付ファイルの取得可否');
    }

    /**
     * /file/2 の判定が /file/20 を参照する投稿に影響されないことを検証する
     */
    private function assertFileIdPrefixBoundary(Uploads $linked_upload, BlogsPosts $linked_post)
    {
        $this->assertSame(2, $linked_upload->id, '連携したブログ添付のアップロードIDが2であること');

        // 基となる連携記事から /file/2 を消し、代わりに /file/20 を本文へ含める。
        // このとき /file/2 を参照しなくなった基の記事内の /file/20 で誤判定しないことを検証する。
        $linked_post->status = StatusType::active;
        $linked_post->posted_at = now()->subMinute();
        // 記事上書きで対応
        $linked_post->post_text = '<p>/file/20の判定境界テスト</p><a href="/file/20">/file/20を参照</a>';
        $linked_post->save();

        $updated_post = $linked_post->fresh();
        $this->assertStringNotContainsString('/file/2"', $updated_post->post_text, '基の記事本文から /file/2 を削除したこと');
        $this->assertStringContainsString('/file/20', $updated_post->post_text, '基の記事本文に /file/20 を含めたこと');

        // ダミーファイル /file/20
        //
        $decoy_upload = new Uploads();
        $decoy_upload->id = 20;
        $decoy_upload->client_original_name = 'prefix-decoy.pdf';
        $decoy_upload->mimetype = 'application/pdf';
        $decoy_upload->extension = 'pdf';
        $decoy_upload->size = 12;
        $decoy_upload->plugin_name = 'blogs';
        $decoy_upload->page_id = $linked_upload->page_id;
        $decoy_upload->temporary_flag = 0;
        $decoy_upload->check_method = 'canDownload';
        $decoy_upload->save();

        Storage::put(
            $this->getDirectory($decoy_upload->id) . '/' . $decoy_upload->id . '.' . $decoy_upload->extension,
            'prefix decoy file'
        );

        $actual_hash = hash('sha256', Storage::get($this->getDirectory($linked_upload->id) . '/' . $linked_upload->id . '.' . $linked_upload->extension));
        $forbidden_hash = hash('sha256', file_get_contents(storage_path(config('connect.forbidden_image_path'))));

        $editor = $this->createTemporaryAccessUser('role_reporter');
        $approver = $this->createTemporaryAccessUser('role_approval');
        $moderator = $this->createTemporaryAccessUser('role_article');

        $this->browse(function (Browser $browser) use ($linked_upload, $actual_hash, $forbidden_hash, $editor, $approver, $moderator) {
            $browser->logout()->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, 'ファイルID境界・未ログイン');

            $browser->loginAs($editor)->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, 'ファイルID境界・編集者');

            $browser->loginAs($approver)->visit('/');
            // forbidden
            $this->assertDownloadedHash($browser, $linked_upload, $forbidden_hash, 'ファイルID境界・承認者');

            $browser->loginAs($moderator)->visit('/');
            // ダウンロード可
            $this->assertDownloadedHash($browser, $linked_upload, $actual_hash, 'ファイルID境界・モデレータ');

            $browser->logout();
        });

        Storage::delete($this->getDirectory($decoy_upload->id) . '/' . $decoy_upload->id . '.' . $decoy_upload->extension);
        $decoy_upload->delete();
    }

    /**
     * CRLFをLFへ正規化する
     */
    private function normalizeLineEndings($text)
    {
        $text = str_replace("\r\n", "\n", $text);
        return str_replace("\r", "\n", $text);
    }

    protected function tearDown(): void
    {
        // 後片付け
        //
        if ($this->editor_group_id) {
            PageRole::where('group_id', $this->editor_group_id)->delete();
            GroupUser::where('group_id', $this->editor_group_id)->delete();
            Group::whereKey($this->editor_group_id)->delete();
        }

        if (!empty($this->temporary_access_users)) {
            UsersRoles::whereIn('users_id', $this->temporary_access_users)->delete();
            User::whereIn('id', $this->temporary_access_users)->delete();
        }

        parent::tearDown();
    }
}
