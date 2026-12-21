<?php

namespace App\Apps\CmsproTurn\Tests\Feature;

use App\Apps\CmsproTurn\Install;
use App\Apps\CmsproTurn\ServiceProvider as TurnServiceProvider;
use App\Apps\CmsproTurn\Services\LocalserviceBridge;
use App\Enums\Status;
use App\Models\AdminUser;
use Database\Seeders\AdminMenuSeeder;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 本地服务「拓展管理」页响应注入测试（不改本地服务源码）。
 */
class ExtensionsInjectTest extends TestCase
{
    use RefreshDatabase;

    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        $this->seed(AdminMenuSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->admin = AdminUser::first();

        $this->app->register(\App\Apps\CmsproLocalservice\ServiceProvider::class);
        $this->app->register(TurnServiceProvider::class);

        if (! Schema::hasTable('app_cmspro_turn_settings')) {
            (new Install())->install();
        }
    }

    protected function makeNoPermUser(): AdminUser
    {
        return AdminUser::create([
            'username' => 'noperm_turn_' . uniqid(),
            'name' => '无权限用户',
            'password' => bcrypt('password'),
            'status' => Status::ENABLED,
        ]);
    }

    public function test_超管访问本地服务拓展页会注入TURN入口脚本(): void
    {
        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('extensionState')->andReturn(['installed' => true, 'available' => true]);
        });

        $res = $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/localservice/extensions')
            ->assertStatus(200)
            ->assertSee('data-cmspro-turn-inject', false)
            ->assertSee('TURN 管理', false)
            ->assertDontSee('data-cmspro-turn-header', false)
            ->assertDontSee('injectHeaderButton', false)
            ->assertSee('/admin/cmspro/turn/panel', false)
            ->assertSee('cmspro-turn-close', false);

        $content = (string) $res->getContent();
        $this->assertSame(1, substr_count($content, 'data-cmspro-turn-inject'));

        // 注入片段位于 </body> 之前
        $this->assertLessThan(strripos($content, '</body>'), strpos($content, 'data-cmspro-turn-inject'));
        // 原页面关键内容未被破坏
        $this->assertStringContainsString('已安装', $content);
    }

    public function test_TURN拓展已卸载时不注入入口脚本(): void
    {
        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('extensionState')->andReturn(['installed' => false, 'available' => true]);
        });

        $res = $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/localservice/extensions')
            ->assertStatus(200);

        $content = (string) $res->getContent();
        $this->assertStringNotContainsString('data-cmspro-turn-inject', $content);
        $this->assertStringNotContainsString('TURN 管理', $content);
    }

    public function test_无权限用户访问本地服务拓展页不注入脚本(): void
    {
        $user = $this->makeNoPermUser();

        $res = $this->actingAs($user, 'admin')
            ->get('/admin/cmspro/localservice/extensions')
            ->assertStatus(200);

        $this->assertStringNotContainsString('data-cmspro-turn-inject', (string) $res->getContent());
    }

    public function test_未登录访问本地服务拓展页不会注入脚本(): void
    {
        $res = $this->get('/admin/cmspro/localservice/extensions');
        $res->assertRedirect();
        $this->assertStringNotContainsString('data-cmspro-turn-inject', (string) $res->getContent());
    }
}