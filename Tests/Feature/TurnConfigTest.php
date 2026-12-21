<?php

namespace App\Apps\CmsproTurn\Tests\Feature;

use App\Apps\CmsproTurn\Install;
use App\Apps\CmsproTurn\Models\TurnSetting;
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
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TURN 服务配置读写、校验与下发测试。
 */
class TurnConfigTest extends TestCase
{
    use RefreshDatabase;

    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'apps.cmspro.turn.config_dir' => 'app_cmspro_turn_test/config',
            'apps.cmspro.turn.log_dir' => 'app_cmspro_turn_test/logs',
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
        File::deleteDirectory(storage_path('app_cmspro_turn_test'));
        parent::tearDown();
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

    protected function mockBridge(bool $installed = true): void
    {
        $this->mock(LocalserviceBridge::class, function ($mock) use ($installed) {
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('available')->andReturn(true);
            $mock->shouldReceive('extensionState')->andReturn([
                'available' => true,
                'installed' => $installed,
                'running' => false,
            ]);
            $mock->shouldReceive('applyExtensionConfig')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('restart')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('stop')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
        });
    }

    public function test_超管可读取默认配置并明文回显密钥(): void
    {
        $this->mockBridge();

        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/turn/config')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.setting.listen_port', 3478)
            ->assertJsonPath('data.setting.realm', 'cmspro.turn')
            ->assertJsonPath('data.setting.secret_set', true);

        $secret = (string) TurnSetting::query()->first()->auth_secret;
        $this->assertGreaterThanOrEqual(16, strlen($secret));
        $this->assertSame($secret, $res->json('data.setting.auth_secret'));
    }

    public function test_保存配置成功并写入运行配置文件(): void
    {
        $this->mockBridge();

        $res = $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', [
                'enabled' => 1,
                'listen_host' => '0.0.0.0',
                'listen_port' => 3479,
                'public_ip' => 'turn.example.com',
                'realm' => 'cmspro.turn',
                'auth_secret' => '',
                'relay_min_port' => 49200,
                'relay_max_port' => 49300,
                'allow_tcp' => 1,
                'log_level' => 'debug',
            ])
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.setting.listen_port', 3479)
            ->assertJsonPath('data.setting.public_ip', 'turn.example.com')
            ->assertJsonPath('data.local_service.ok', true);

        $setting = TurnSetting::query()->first();
        $this->assertSame((string) $setting->auth_secret, $res->json('data.setting.auth_secret'));
        $this->assertSame(3479, (int) $setting->listen_port);
        $this->assertSame('turn.example.com', $setting->public_ip);
        $this->assertSame('debug', $setting->log_level);

        $configPath = storage_path('app_cmspro_turn_test/config/turn.json');
        $this->assertFileExists($configPath);
        $json = json_decode((string) file_get_contents($configPath), true);
        $this->assertIsArray($json);
        $this->assertSame(3479, (int) $json['listen_port']);
        $this->assertSame('turn.example.com', $json['public_ip']);
        $this->assertSame((string) $setting->auth_secret, $json['auth_secret']);
        $this->assertSame(49200, (int) $json['relay_min_port']);
        $this->assertTrue($json['allow_tcp']);
    }

    public function test_保存配置时密钥留空不修改原密钥(): void
    {
        $this->mockBridge();

        $before = (string) app(\App\Apps\CmsproTurn\Services\TurnConfigService::class)->current()->auth_secret;

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', [
                'enabled' => 1,
                'listen_host' => '0.0.0.0',
                'listen_port' => 3478,
                'public_ip' => '',
                'realm' => 'cmspro.turn',
                'auth_secret' => '',
                'relay_min_port' => 49160,
                'relay_max_port' => 49200,
                'allow_tcp' => 1,
                'log_level' => 'info',
            ])
            ->assertStatus(200)
            ->assertJsonPath('code', 0);

        $after = (string) TurnSetting::query()->first()->auth_secret;
        $this->assertSame($before, $after);
    }

    public function test_保存配置时填写新密钥会更新密钥(): void
    {
        $this->mockBridge();

        $newSecret = 'new-turn-secret-0123456789abcdef';

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', [
                'enabled' => 0,
                'listen_host' => '0.0.0.0',
                'listen_port' => 3478,
                'public_ip' => '',
                'realm' => 'cmspro.turn',
                'auth_secret' => $newSecret,
                'relay_min_port' => 49160,
                'relay_max_port' => 49200,
                'allow_tcp' => 0,
                'log_level' => 'info',
            ])
            ->assertStatus(200)
            ->assertJsonPath('code', 0);

        $this->assertSame($newSecret, (string) TurnSetting::query()->first()->auth_secret);
    }

    public function test_非法端口与中继区间返回业务校验错误(): void
    {
        $this->mockBridge();

        $base = [
            'enabled' => 1,
            'listen_host' => '0.0.0.0',
            'listen_port' => 3478,
            'public_ip' => '',
            'realm' => 'cmspro.turn',
            'auth_secret' => '',
            'relay_min_port' => 49160,
            'relay_max_port' => 49200,
            'allow_tcp' => 1,
            'log_level' => 'info',
        ];

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', array_merge($base, ['listen_port' => 0]))
            ->assertStatus(200)
            ->assertJsonPath('code', 40001);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', array_merge($base, ['relay_min_port' => 49300, 'relay_max_port' => 49200]))
            ->assertStatus(200)
            ->assertJsonPath('code', 40001);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', array_merge($base, ['relay_min_port' => 3470, 'relay_max_port' => 3500]))
            ->assertStatus(200)
            ->assertJsonPath('code', 40001);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', array_merge($base, ['realm' => '']))
            ->assertStatus(200)
            ->assertJsonPath('code', 40001);
    }

    public function test_未安装拓展时保存配置成功但标记跳过下发(): void
    {
        $this->mockBridge(false);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', [
                'enabled' => 1,
                'listen_host' => '0.0.0.0',
                'listen_port' => 3478,
                'public_ip' => '',
                'realm' => 'cmspro.turn',
                'auth_secret' => '',
                'relay_min_port' => 49160,
                'relay_max_port' => 49200,
                'allow_tcp' => 1,
                'log_level' => 'info',
            ])
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.local_service.ok', false)
            ->assertJsonPath('data.local_service.skipped', true);
    }

    public function test_停用服务时下发会调用停止而非重启(): void
    {
        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('available')->andReturn(true);
            $mock->shouldReceive('extensionState')->andReturn([
                'available' => true,
                'installed' => true,
                'running' => true,
            ]);
            $mock->shouldReceive('applyExtensionConfig')
                ->once()
                ->withArgs(function ($payload, $status) {
                    return ($payload['autostart'] ?? null) === false && $status === 0;
                })
                ->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('stop')->once()->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('restart')->never();
        });

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', [
                'enabled' => 0,
                'listen_host' => '0.0.0.0',
                'listen_port' => 3478,
                'public_ip' => '',
                'realm' => 'cmspro.turn',
                'auth_secret' => '',
                'relay_min_port' => 49160,
                'relay_max_port' => 49200,
                'allow_tcp' => 1,
                'log_level' => 'info',
            ])
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.local_service.ok', true)
            ->assertJsonPath('data.local_service.action', 'stop');
    }

    public function test_无权限用户无法保存配置(): void
    {
        $this->mock(TurnProbeService::class, function ($mock) {
            $mock->shouldReceive('status')->andReturn(['ok' => false, 'message' => 'stub']);
        });

        $user = $this->makeNoPermUser();

        $this->actingAs($user, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', [
                'listen_host' => '0.0.0.0',
                'listen_port' => 3478,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 40101);
    }
}