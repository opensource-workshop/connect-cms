<?php

namespace Tests\Feature\Plugins\Manage\SiteManage;

use App\Models\Core\Configs;
use App\Models\Core\UsersRoles;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WYSIWYG設定のiframe除外ドメインを管理画面のHTTP経路から検証する。
 * 管理プラグインの動的ロードによるクラス再宣言を避けるため、各ケースを別プロセスで実行する。
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SiteManageWysiwygIframeSandboxExclusionsTest extends TestCase
{
    use RefreshDatabase;

    private const FIELD = 'wysiwyg_iframe_sandbox_exclusions';
    private const SETTINGS_URL = '/manage/site/wysiwyg';
    private const SAVE_URL = '/manage/site/saveWysiwyg';

    /**
     * 不正な入力は対象項目のエラーになり、保存済みの除外先は維持される。
     *
     * @dataProvider invalidExclusionsProvider
     */
    public function testRejectsInvalidExclusions($invalid_value): void
    {
        Configs::create(['name' => self::FIELD, 'category' => 'wysiwyg', 'value' => 'saved.example.test']);

        $this->actingAs($this->createSiteAdmin())
            ->from(self::SETTINGS_URL)
            ->post(self::SAVE_URL, $this->payload($invalid_value))
            ->assertRedirect(self::SETTINGS_URL)
            ->assertSessionHasErrors([self::FIELD]);

        $this->assertDatabaseHas('configs', ['name' => self::FIELD, 'value' => 'saved.example.test']);
    }

    public static function invalidExclusionsProvider(): array
    {
        return [
            'URL' => ['https://example.com/embed'],
            '複数行に不正な値を含む' => ["valid.example.test\n*.example.test"],
            'IPアドレス' => ['192.0.2.1'],
            '配列' => [['example.com']],
            '4096文字超過' => [str_repeat("valid.example.test\n", 220) . 'example.com'],
        ];
    }

    /**
     * 複数のドメインを入力すると、表記をそろえ、重複を除いて登録できる。
     */
    public function testRegistersNormalizedExclusions(): void
    {
        $this->actingAs($this->createSiteAdmin())
            ->post(self::SAVE_URL, $this->payload("WWW.Example.COM\r\n\r\n  video.example.test  \r\nexample.com"))
            ->assertRedirect(self::SETTINGS_URL)
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('configs', [
            'name' => self::FIELD,
            'category' => 'wysiwyg',
            'value' => "example.com\nvideo.example.test",
        ]);
    }

    /**
     * 除外先を空欄で保存すると、以前に登録したドメインが解除される。
     */
    public function testClearsSavedExclusions(): void
    {
        $setting = Configs::create(['name' => self::FIELD, 'category' => 'wysiwyg', 'value' => 'saved.example.test']);

        $this->actingAs($this->createSiteAdmin())
            ->post(self::SAVE_URL, $this->payload(''))
            ->assertRedirect(self::SETTINGS_URL)
            ->assertSessionDoesntHaveErrors();

        $this->assertSame('', $setting->fresh()->value);
    }

    /**
     * サイト管理の設定を更新できるユーザーを作成する。
     */
    private function createSiteAdmin(): User
    {
        $user = User::factory()->create();
        UsersRoles::factory()->create([
            'users_id' => $user->id,
            'target' => 'manage',
            'role_name' => 'admin_site',
            'role_value' => 1,
        ]);

        return $user;
    }

    /**
     * 既存のWYSIWYG設定項目と一緒に除外ドメインを送信する。
     */
    private function payload($value): array
    {
        return [
            'fontsizeselect' => '1',
            'resized_image_size_initial' => '800',
            self::FIELD => $value,
        ];
    }
}
