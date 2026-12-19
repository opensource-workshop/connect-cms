<?php

namespace Tests\Feature\Plugins\Manage\SiteManage;

use App\Models\Core\Configs;
use App\Models\Core\UsersRoles;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * サイト管理の bot 設定の表示、保存、入力検証、権限を確認する。
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SiteManageBotSettingsTest extends TestCase
{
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
     * サイト管理者が追加ルールとブラウザ情報なしの扱いを設定できること。
     */
    public function testSavesBotSettings(): void
    {
        $this->actingAs($this->createSiteAdminUser())->post('/manage/site/saveBotSettings', [
            'bot_user_agent_keywords' => " ExampleMonitor \r\n\r\nexamplemonitor\nCustomCrawler",
            'bot_treat_empty_user_agent_as_bot' => '0',
        ])->assertRedirect('/manage/site/botSettings');

        $this->assertDatabaseHas('configs', ['name' => 'bot_user_agent_keywords', 'value' => "ExampleMonitor\nCustomCrawler"]);
        $this->assertDatabaseHas('configs', ['name' => 'bot_treat_empty_user_agent_as_bot', 'value' => '0']);
    }

    /**
     * 保存済みの判定設定をサイト管理者が元に戻せること。
     */
    public function testClearsBotSettings(): void
    {
        Configs::updateOrCreate(['name' => 'bot_user_agent_keywords'], ['value' => 'Existing']);
        Configs::updateOrCreate(['name' => 'bot_treat_empty_user_agent_as_bot'], ['value' => '0']);

        $this->actingAs($this->createSiteAdminUser())->post('/manage/site/saveBotSettings', [
            'bot_user_agent_keywords' => '',
            'bot_treat_empty_user_agent_as_bot' => '1',
        ])->assertRedirect('/manage/site/botSettings');

        $this->assertDatabaseHas('configs', ['name' => 'bot_user_agent_keywords', 'value' => '']);
        $this->assertDatabaseHas('configs', ['name' => 'bot_treat_empty_user_agent_as_bot', 'value' => '1']);
    }

    /**
     * 入力エラーがあると保存済みの判定設定を上書きしないこと。
     *
     * @dataProvider invalidBotKeywords
     */
    public function testBotSettingsRejectInvalidKeywords(string $invalid_keyword): void
    {
        Configs::updateOrCreate(['name' => 'bot_user_agent_keywords'], ['value' => 'Existing']);
        Configs::updateOrCreate(['name' => 'bot_treat_empty_user_agent_as_bot'], ['value' => '0']);

        $this->actingAs($this->createSiteAdminUser())->from('/manage/site/botSettings')->post('/manage/site/saveBotSettings', [
            'bot_user_agent_keywords' => $invalid_keyword,
            'bot_treat_empty_user_agent_as_bot' => '1',
        ])->assertRedirect('/manage/site/botSettings')->assertSessionHasErrors('bot_user_agent_keywords');

        $this->assertDatabaseHas('configs', ['name' => 'bot_user_agent_keywords', 'value' => 'Existing']);
        $this->assertDatabaseHas('configs', ['name' => 'bot_treat_empty_user_agent_as_bot', 'value' => '0']);
    }

    public function invalidBotKeywords(): array
    {
        return [
            'control character' => ["bad\tkeyword"],
            'too long' => [str_repeat('x', 101)],
            'too many' => [implode("\n", range(1, 51))],
        ];
    }

    /**
     * サイト管理権限のない利用者はbot の判定設定を変更できないこと。
     */
    public function testBotSettingsRejectUnauthorizedRequests(): void
    {
        Configs::updateOrCreate(['name' => 'bot_user_agent_keywords'], ['value' => 'Existing']);
        Configs::updateOrCreate(['name' => 'bot_treat_empty_user_agent_as_bot'], ['value' => '0']);

        $this->actingAs(User::factory()->create())->post('/manage/site/saveBotSettings', [
            'bot_user_agent_keywords' => 'Unauthorized',
            'bot_treat_empty_user_agent_as_bot' => '1',
        ]);

        $this->assertDatabaseHas('configs', ['name' => 'bot_user_agent_keywords', 'value' => 'Existing']);
        $this->assertDatabaseHas('configs', ['name' => 'bot_treat_empty_user_agent_as_bot', 'value' => '0']);
    }

    /**
     * サイト管理者権限を持つユーザーを作成する。
     */
    private function createSiteAdminUser(): User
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
}
