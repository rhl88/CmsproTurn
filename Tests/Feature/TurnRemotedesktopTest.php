<?php

namespace App\Apps\CmsproTurn\Tests\Feature;

use App\Apps\CmsproTurn\Install;
use App\Apps\CmsproTurn\Models\TurnSetting;
use App\Apps\CmsproTurn\ServiceProvider as TurnServiceProvider;
use App\Apps\CmsproTurn\Services\LocalserviceBridge;
use App\Apps\CmsproRemotedesktop\Models\TurnServer;
use App\Apps\CmsproRemotedesktop\Services\TurnService;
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
 * TURN 服务与远程桌面应用对接测试。
 */
class TurnRemotedesktopTest extends TestCase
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

        $this->mock(LocalserviceBridge::class, function ($mock) {
            $mock->shouldReceive('available')->andReturn(true);
            $mock->shouldReceive('extensionName')->andReturn('turnserver');
            $mock->shouldReceive('extensionState')->andReturn([
                'available' => true,
                'installed' => true,
                'running' => true,
            ]);
            $mock->shouldReceive('applyExtensionConfig')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('restart')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
            $mock->shouldReceive('stop')->andReturn(['code' => 0, 'message' => 'ok', 'data' => null]);
        });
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

    protected function updateSetting(array $attrs): void
    {
        $setting = app(\App\Apps\CmsproTurn\Services\TurnConfigService::class)->current();
        $setting->forceFill($attrs)->save();
    }

    public function test_未填写公网地址时节点信息未就绪且同步返回业务错误(): void
    {
        $secret = (string) app(\App\Apps\CmsproTurn\Services\TurnConfigService::class)->current()->auth_secret;

        // status 接口不返回密钥明文（仅返回掩码）
        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/turn/remotedesktop/status')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.node.ready', false)
            ->assertJsonPath('data.node.urls', [])
            ->assertJsonPath('data.node.secret', '')
            ->assertJsonPath('data.node.secret_masked', '********');
        $this->assertStringNotContainsString($secret, (string) $res->getContent());

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/remotedesktop/sync')
            ->assertStatus(200)
            ->assertJsonPath('code', 40002);
    }

    public function test_填写公网地址后节点信息包含密钥并可同步到远程桌面(): void
    {
        $this->updateSetting([
            'public_ip' => 'turn.example.com',
            'listen_port' => 3478,
            'allow_tcp' => true,
            'enabled' => true,
        ]);

        $info = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/turn/remotedesktop/node-info')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.ready', true)
            ->assertJsonPath('data.urls.0', 'turn:turn.example.com:3478?transport=udp')
            ->assertJsonPath('data.urls.1', 'turn:turn.example.com:3478?transport=tcp');
        $secret = (string) $info->json('data.secret');
        $this->assertNotSame('', $secret);

        // 查看权限可访问的 status 接口不返回密钥明文
        $statusRes = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/turn/remotedesktop/status')
            ->assertStatus(200)
            ->assertJsonPath('data.node.secret', '');
        $this->assertStringNotContainsString($secret, (string) $statusRes->getContent());

        $server = new TurnServer();
        $server->forceFill(['id' => 88]);
        $captured = [];
        $this->mock(TurnService::class, function ($mock) use ($server, &$captured) {
            $mock->shouldReceive('create')
                ->once()
                ->withArgs(function ($payload) use (&$captured) {
                    $captured = $payload;

                    return true;
                })
                ->andReturn($server);
        });

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/remotedesktop/sync')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.remote_server_id', 88);

        $this->assertStringContainsString('turn.example.com', $captured['name']);
        $this->assertStringContainsString('turn:turn.example.com:3478?transport=udp', $captured['urls']);
        $this->assertSame($secret, $captured['secret']);
        $this->assertTrue((bool) $captured['enabled']);

        $setting = TurnSetting::query()->first();
        $this->assertSame(88, (int) $setting->remote_server_id);
        $this->assertNotNull($setting->remote_synced_at);
        $this->assertStringContainsString('#88', (string) $setting->remote_sync_message);
    }

    public function test_远程同步失败时不回写同步记录(): void
    {
        $this->updateSetting([
            'public_ip' => 'turn.example.com',
            'listen_port' => 3478,
            'allow_tcp' => true,
            'enabled' => true,
        ]);

        $this->mock(TurnService::class, function ($mock) {
            $mock->shouldReceive('create')->once()->andThrow(new \RuntimeException('remote error'));
        });

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/turn/remotedesktop/sync')
            ->assertStatus(200)
            ->assertJsonPath('code', 50001);

        $setting = TurnSetting::query()->first();
        $this->assertSame(0, (int) $setting->remote_server_id);
        $this->assertNull($setting->remote_synced_at);
    }

    public function test_无权限用户不能同步与查看节点密钥(): void
    {
        $user = $this->makeNoPermUser();

        $this->actingAs($user, 'admin')
            ->postJson('/api/admin/cmspro/turn/remotedesktop/sync')
            ->assertStatus(403)
            ->assertJsonPath('code', 40101);

        $this->actingAs($user, 'admin')
            ->getJson('/api/admin/cmspro/turn/remotedesktop/node-info')
            ->assertStatus(403)
            ->assertJsonPath('code', 40101);
    }
}