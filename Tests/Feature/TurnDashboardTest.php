<?php

namespace App\Apps\CmsproTurn\Tests\Feature;

use App\Apps\CmsproTurn\Install;
use App\Apps\CmsproTurn\ServiceProvider as TurnServiceProvider;
use App\Apps\CmsproTurn\Services\LocalserviceBridge;
use App\Apps\CmsproTurn\Services\TurnProbeService;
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
 * TURN 服务后台页面、概览接口与权限测试。
 */
class TurnDashboardTest extends TestCase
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

        $this->app->register(TurnServiceProvider::class);

        if (! Schema::hasTable('app_cmspro_turn_settings')) {
            (new Install())->install();
        }

        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('available')->andReturn(true);
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('extensionState')->andReturn([
                'available' => true,
                'installed' => true,
                'running' => true,
                'installed_version' => '1.0.0',
                'pids' => [1234],
                'update_available' => false,
            ]);
            $mock->shouldReceive('install')->andReturn(['code' => 0, 'message' => '安装成功', 'data' => ['version' => '1.0.0']]);
            $mock->shouldReceive('start')->andReturn(['code' => 0, 'message' => '已启动', 'data' => null]);
            $mock->shouldReceive('stop')->andReturn(['code' => 0, 'message' => '已停止', 'data' => null]);
            $mock->shouldReceive('restart')->andReturn(['code' => 0, 'message' => '已重启', 'data' => null]);
            $mock->shouldReceive('applyExtensionConfig')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
        });

        $this->mock(TurnProbeService::class, function ($mock) {
            $mock->shouldReceive('status')->andReturn([
                'ok' => true,
                'version' => '1.0.0',
                'uptime_seconds' => 65,
                'active_allocations' => 0,
                'auth_success_total' => 2,
                'auth_failed_total' => 1,
            ]);
        });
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

    public function test_未登录访问概览页跳转后台登录(): void
    {
        $this->get('/admin/cmspro/turn')->assertRedirect();
    }

    public function test_超管可访问概览配置远程对接与面板页面(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/turn')
            ->assertStatus(200)
            ->assertSee('服务状态', false)
            ->assertSee('安装/更新拓展', false)
            ->assertSee("area: ['98%', '98%']", false);

        $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/turn/config')
            ->assertStatus(200)
            ->assertSee('保存并下发', false)
            ->assertSee('认证密钥', false);

        $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/turn/remotedesktop')
            ->assertStatus(200)
            ->assertSee('同站对接状态', false)
            ->assertSee('同步到远程桌面', false);

        $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/turn/panel?embed=1')
            ->assertStatus(200)
            ->assertSee('TURN 服务', false)
            ->assertSee('关闭', false);
    }

    public function test_无权限用户访问页面返回403(): void
    {
        $user = $this->makeNoPermUser();

        $this->actingAs($user, 'admin')->get('/admin/cmspro/turn')->assertStatus(403);
        $this->actingAs($user, 'admin')->get('/admin/cmspro/turn/config')->assertStatus(403);
        $this->actingAs($user, 'admin')->get('/admin/cmspro/turn/remotedesktop')->assertStatus(403);
        $this->actingAs($user, 'admin')->get('/admin/cmspro/turn/panel')->assertStatus(403);
    }

    public function test_概览接口返回配置拓展探测与远程桌面状态(): void
    {
        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/turn/overview')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.setting.listen_port', 3478)
            ->assertJsonPath('data.extension.installed', true)
            ->assertJsonPath('data.extension.running', true)
            ->assertJsonPath('data.probe.ok', true)
            ->assertJsonPath('data.probe.uptime_seconds', 65)
            ->assertJsonStructure(['data' => ['setting', 'extension', 'probe', 'remotedesktop', 'config_path']]);

        // 概览接口不返回认证密钥明文，明文回显仅限配置页接口
        $secret = (string) \App\Apps\CmsproTurn\Models\TurnSetting::query()->first()->auth_secret;
        $this->assertGreaterThanOrEqual(16, strlen($secret));
        $this->assertStringNotContainsString($secret, $res->getContent());
    }

    public function test_无权限用户访问概览接口返回403(): void
    {
        $user = $this->makeNoPermUser();

        $this->actingAs($user, 'admin')
            ->getJson('/api/admin/cmspro/turn/overview')
            ->assertStatus(403)
            ->assertJsonPath('code', 40101);
    }

    public function test_无权限用户不能执行启停与安装操作(): void
    {
        $user = $this->makeNoPermUser();

        foreach (['install', 'start', 'stop', 'restart'] as $action) {
            $this->actingAs($user, 'admin')
                ->postJson('/api/admin/cmspro/turn/extension/' . $action)
                ->assertStatus(403)
                ->assertJsonPath('code', 40101);
        }
    }

    public function test_超管可安装并启动拓展(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/extension/install')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.local_service.ok', true);

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/extension/restart')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', '已重启');
    }
}