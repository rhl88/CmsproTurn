<?php

namespace App\Apps\CmsproTurn\Tests\Feature;

use App\Apps\CmsproTurn\Install;
use App\Apps\CmsproTurn\Models\TurnSetting;
use App\Apps\CmsproTurn\ServiceProvider as TurnServiceProvider;
use App\Apps\CmsproTurn\Services\LocalserviceBridge;
use App\Enums\Status;
use App\Models\AdminUser;
use Database\Seeders\AdminMenuSeeder;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TURN 服务启动/重启流程：必须把 autostart 等运行配置下发到本地服务拓展，
 * 否则本地服务 extrun 只看到 status=1 而不会拉起进程（Linux 上表现为进程未运行、状态接口不可达）。
 */
class TurnStartFlowTest extends TestCase
{
    use RefreshDatabase;

    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'apps.cmspro.turn.config_dir' => 'app_cmspro_turn_test_start/config',
            'apps.cmspro.turn.log_dir' => 'app_cmspro_turn_test_start/logs',
        ]);

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        $this->seed(AdminMenuSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->admin = AdminUser::first();

        $this->app->register(TurnServiceProvider::class);

        if (! Schema::hasTable('app_cmspro_turn_settings')) {
            (new Install())->install();
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app_cmspro_turn_test_start'));
        parent::tearDown();
    }

    public function test_默认未启用时点击启动会打开启用并下发autostart配置(): void
    {
        $captured = [];
        $this->mock(LocalserviceBridge::class, function ($mock) use (&$captured) {
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('extensionState')->once()->andReturn([
                'available' => true,
                'installed' => true,
                'running' => false,
            ]);
            $mock->shouldReceive('applyExtensionConfig')
                ->once()
                ->withArgs(function ($payload, $status) use (&$captured) {
                    $captured = ['payload' => $payload, 'status' => $status];

                    return true;
                })
                ->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('start')->once()->andReturn(['code' => 0, 'message' => '已启动', 'data' => null]);
        });

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/extension/start')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', '已启动');

        $this->assertSame(1, $captured['status'] ?? null);
        $payload = $captured['payload'] ?? [];
        $this->assertTrue($payload['autostart'] ?? null);
        $this->assertFalse($payload['user_session'] ?? null);
        $this->assertSame(['--config', storage_path('app_cmspro_turn_test_start/config/turn.json')], $payload['args'] ?? null);

        $setting = TurnSetting::query()->first();
        $this->assertNotNull($setting);
        $this->assertTrue((bool) $setting->enabled);
        $this->assertSame(1, (int) $setting->status);
        $this->assertFileExists(storage_path('app_cmspro_turn_test_start/config/turn.json'));
    }

    public function test_重启也会先下发autostart配置并确保启用(): void
    {
        $captured = [];
        $this->mock(LocalserviceBridge::class, function ($mock) use (&$captured) {
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('extensionState')->once()->andReturn([
                'available' => true,
                'installed' => true,
                'running' => false,
            ]);
            $mock->shouldReceive('applyExtensionConfig')
                ->once()
                ->withArgs(function ($payload, $status) use (&$captured) {
                    $captured = ['payload' => $payload, 'status' => $status];

                    return true;
                })
                ->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('restart')->once()->andReturn(['code' => 0, 'message' => '已重启', 'data' => null]);
        });

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/extension/restart')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', '已重启');

        $this->assertSame(1, $captured['status'] ?? null);
        $this->assertTrue($captured['payload']['autostart'] ?? null);
        $this->assertFalse($captured['payload']['user_session'] ?? null);
        $this->assertTrue((bool) TurnSetting::query()->first()->enabled);
    }

    public function test_未安装拓展时启动被拒绝且不下发配置不启动(): void
    {
        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('extensionState')->once()->andReturn([
                'available' => true,
                'installed' => false,
                'running' => false,
            ]);
            $mock->shouldReceive('applyExtensionConfig')->never();
            $mock->shouldReceive('start')->never();
        });

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/extension/start')
            ->assertStatus(200)
            ->assertJsonPath('code', 40003);

        $this->assertSame(0, TurnSetting::query()->count());
        $this->assertFileDoesNotExist(storage_path('app_cmspro_turn_test_start/config/turn.json'));
    }

    public function test_下发配置失败时启动返回错误且不调用启动(): void
    {
        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('extensionState')->once()->andReturn([
                'available' => true,
                'installed' => true,
                'running' => false,
            ]);
            $mock->shouldReceive('applyExtensionConfig')
                ->once()
                ->andReturn(['code' => 50001, 'message' => '本地服务不可达', 'data' => null]);
            $mock->shouldReceive('start')->never();
        });

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/extension/start')
            ->assertStatus(200)
            ->assertJsonPath('code', 50003);

        // 启动已失败，不应留下「已启用但无进程」的半成品状态
        $setting = TurnSetting::query()->first();
        $this->assertNotNull($setting);
        $this->assertFalse((bool) $setting->enabled);
    }
}