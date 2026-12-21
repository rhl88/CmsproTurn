<?php

namespace App\Apps\CmsproTurn\Tests\Feature;

use App\Apps\CmsproTurn\Install;
use App\Apps\CmsproTurn\Models\TurnSetting;
use App\Apps\CmsproTurn\ServiceProvider as TurnServiceProvider;
use App\Apps\CmsproTurn\Services\LocalserviceBridge;
use App\Apps\CmsproTurn\Services\TurnConfigService;
use App\Apps\CmsproTurn\Services\TurnProbeService;
use App\Enums\Status;
use App\Models\AdminPermission;
use App\Models\AdminRole;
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

    /**
     * 构造仅拥有 cmspro.turn.view 权限的普通管理员。
     */
    protected function makeViewOnlyUser(): AdminUser
    {
        $permission = AdminPermission::firstOrCreate(
            ['code' => 'cmspro.turn.view'],
            ['name' => '查看 TURN 服务', 'module' => 'cmspro.turn', 'app_id' => 'cmspro.turn', 'status' => Status::ENABLED]
        );
        $role = AdminRole::create([
            'name' => 'TURN 只读角色',
            'code' => 'turn_viewer_' . uniqid(),
            'description' => '仅查看 TURN 服务',
            'parent_id' => 1,
            'sort' => 0,
            'status' => Status::ENABLED,
        ]);
        $role->permissions()->attach($permission->id);

        $user = AdminUser::create([
            'username' => 'viewer_turn_' . uniqid(),
            'name' => '只读用户',
            'password' => bcrypt('password'),
            'status' => Status::ENABLED,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * 合法的基础提交载荷。
     */
    protected function validPayload(array $override = []): array
    {
        return array_merge([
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
        ], $override);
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
        // status 基础字段与 enabled 同步
        $this->assertSame(1, (int) $setting->status);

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

    public function test_保存配置时status字段与enabled同步(): void
    {
        $this->mockBridge();

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', $this->validPayload(['enabled' => 1]))
            ->assertStatus(200)
            ->assertJsonPath('code', 0);
        $this->assertSame(1, (int) TurnSetting::query()->first()->status);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', $this->validPayload(['enabled' => 0]))
            ->assertStatus(200)
            ->assertJsonPath('code', 0);
        $this->assertSame(0, (int) TurnSetting::query()->first()->status);
    }

    public function test_必填为空与边界非法值均返回业务校验错误且不落库(): void
    {
        $this->mockBridge();

        $invalidCases = [
            '监听地址为空' => ['listen_host' => ''],
            '监听地址非法字符' => ['listen_host' => 'bad host!'],
            '公网地址非法字符' => ['public_ip' => 'bad host!'],
            '监听端口非法' => ['listen_port' => 65536],
            '日志级别非法' => ['log_level' => 'trace'],
            '密钥过短' => ['auth_secret' => 'short'],
            '密钥过长' => ['auth_secret' => str_repeat('a', 129)],
            '中继区间超过1000' => ['relay_min_port' => 49160, 'relay_max_port' => 50161],
            '监听端口落入中继区间' => ['listen_port' => 49170],
            '中继端口越界' => ['relay_min_port' => 1023],
            '认证域含空白' => ['realm' => 'cmspro turn'],
        ];

        foreach ($invalidCases as $label => $override) {
            $this->actingAs($this->admin, 'admin')
                ->putJson('/api/admin/cmspro/turn/config', $this->validPayload($override))
                ->assertStatus(200)
                ->assertJsonPath('code', 40001);
        }

        $setting = TurnSetting::query()->first();
        $this->assertSame(3478, (int) $setting->listen_port);
        $this->assertSame('0.0.0.0', $setting->listen_host);
        $this->assertSame('info', $setting->log_level);
        $this->assertSame('cmspro.turn', $setting->realm);
    }

    public function test_普通PUT请求非法载荷返回JSON响应而不重定向(): void
    {
        $this->mockBridge();

        // 已登录：普通 PUT（不带 Accept: application/json）仍按 JSON 返回业务错误
        $res = $this->actingAs($this->admin, 'admin')
            ->put('/api/admin/cmspro/turn/config', $this->validPayload(['listen_port' => 0]))
            ->assertStatus(200);
        $this->assertStringContainsString('application/json', (string) $res->headers->get('Content-Type'));
        $payload = json_decode((string) $res->getContent(), true);
        $this->assertIsArray($payload);
        $this->assertSame(40001, $payload['code'] ?? null);
        $this->assertSame(3478, (int) TurnSetting::query()->first()->listen_port);
    }

    public function test_未登录普通GET与POST请求接口返回401JSON而不重定向(): void
    {
        foreach ([['GET', '/api/admin/cmspro/turn/overview'], ['POST', '/api/admin/cmspro/turn/extension/start']] as [$method, $uri]) {
            $request = $method === 'GET' ? $this->get($uri) : $this->post($uri);
            $res = $request->assertStatus(401);
            $this->assertStringContainsString('application/json', (string) $res->headers->get('Content-Type'));
            $this->assertIsArray(json_decode((string) $res->getContent(), true));
        }
    }

    public function test_仅查看权限用户读取配置不返回密钥明文且不能保存(): void
    {
        $this->mockBridge();
        $viewer = $this->makeViewOnlyUser();
        $secret = (string) app(TurnConfigService::class)->current()->auth_secret;

        $res = $this->actingAs($viewer, 'admin')
            ->getJson('/api/admin/cmspro/turn/config')
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.setting.secret_set', true)
            ->assertJsonPath('data.setting.listen_port', 3478);
        $this->assertArrayNotHasKey('auth_secret', (array) $res->json('data.setting'));
        $this->assertStringNotContainsString($secret, (string) $res->getContent());

        $this->actingAs($viewer, 'admin')
            ->putJson('/api/admin/cmspro/turn/config', $this->validPayload(['listen_port' => 3479]))
            ->assertStatus(403)
            ->assertJsonPath('code', 40101);
        $this->assertSame(3478, (int) TurnSetting::query()->first()->listen_port);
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