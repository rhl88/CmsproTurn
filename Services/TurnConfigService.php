<?php

namespace App\Apps\CmsproTurn\Services;

use App\Apps\CmsproTurn\Models\TurnSetting;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * TURN 服务配置管理：单行配置读写、业务校验、运行时配置文件生成。
 */
class TurnConfigService
{
    /**
     * 读取当前配置（不存在时自动创建默认行并生成密钥）。
     */
    public function current(): TurnSetting
    {
        $setting = TurnSetting::query()->orderBy('id')->first();
        if (! $setting) {
            $defaults = $this->defaults();
            $setting = new TurnSetting();
            $setting->forceFill(array_merge($defaults, [
                'status' => (int) ((bool) ($defaults['enabled'] ?? false)),
                'auth_secret' => $this->generateSecret(),
                'create_time' => now(),
                'update_time' => now(),
            ]))->save();
        }

        if (trim((string) $setting->auth_secret) === '') {
            $setting->auth_secret = $this->generateSecret();
            $setting->save();
        }

        return $setting;
    }

    /**
     * 配置默认值。
     */
    public function defaults(): array
    {
        return (array) config('apps.cmspro.turn.defaults', []);
    }

    /**
     * 生成 40 位随机认证密钥。
     */
    public function generateSecret(): string
    {
        return Str::random(40);
    }

    /**
     * 输出给表单/接口的配置数据。
     *
     * 默认不返回密钥明文（仅返回是否已设置），配置页需要明文回显时传 $withSecret = true。
     */
    public function formData(TurnSetting $setting, bool $withSecret = false): array
    {
        $data = [
            'enabled' => (bool) $setting->enabled,
            'listen_host' => (string) $setting->listen_host,
            'listen_port' => (int) $setting->listen_port,
            'public_ip' => (string) $setting->public_ip,
            'realm' => (string) $setting->realm,
            'secret_set' => trim((string) $setting->auth_secret) !== '',
            'relay_min_port' => (int) $setting->relay_min_port,
            'relay_max_port' => (int) $setting->relay_max_port,
            'allow_tcp' => (bool) $setting->allow_tcp,
            'log_level' => (string) $setting->log_level,
        ];

        if ($withSecret) {
            $data['auth_secret'] = (string) $setting->auth_secret;
        }

        return $data;
    }

    /**
     * 校验并保存配置，成功时同步写出运行时配置文件。
     *
     * @return array ApiResponse 结构
     */
    public function save(array $data): array
    {
        $setting = $this->current();

        $enabled = array_key_exists('enabled', $data) ? (int) ((bool) $data['enabled']) : (int) (bool) $setting->enabled;
        $listenHost = trim((string) $this->pick($data, 'listen_host', $setting->listen_host));
        $listenPort = $this->pick($data, 'listen_port', $setting->listen_port);
        $publicIp = trim((string) $this->pick($data, 'public_ip', $setting->public_ip));
        $realm = trim((string) $this->pick($data, 'realm', $setting->realm));
        $relayMin = $this->pick($data, 'relay_min_port', $setting->relay_min_port);
        $relayMax = $this->pick($data, 'relay_max_port', $setting->relay_max_port);
        $allowTcp = array_key_exists('allow_tcp', $data) ? (int) ((bool) $data['allow_tcp']) : (int) (bool) $setting->allow_tcp;
        $logLevel = trim((string) $this->pick($data, 'log_level', $setting->log_level));
        $secret = array_key_exists('auth_secret', $data) ? trim((string) $data['auth_secret']) : '';

        if ($listenHost === '') {
            return ApiResponse::error(40001, '监听地址不能为空');
        }
        if (strlen($listenHost) > 64 || ! preg_match('/^[A-Za-z0-9.\-_:\[\]]+$/', $listenHost)) {
            return ApiResponse::error(40001, '监听地址格式不正确');
        }
        $listenPort = $this->positiveInt($listenPort);
        if ($listenPort === null || $listenPort > 65535) {
            return ApiResponse::error(40001, '监听端口必须为 1-65535 的整数');
        }
        if ($publicIp !== '' && (strlen($publicIp) > 128 || ! preg_match('/^[A-Za-z0-9.\-_:\[\]]+$/', $publicIp))) {
            return ApiResponse::error(40001, '公网地址格式不正确（填写 IP 或域名）');
        }
        if ($realm === '') {
            return ApiResponse::error(40001, '认证域不能为空');
        }
        if (strlen($realm) > 128 || preg_match('/\s/', $realm)) {
            return ApiResponse::error(40001, '认证域格式不正确（不超过 128 字符且不能包含空白）');
        }
        $relayMin = $this->positiveInt($relayMin);
        $relayMax = $this->positiveInt($relayMax);
        if ($relayMin === null || $relayMax === null || $relayMin < 1024 || $relayMax > 65535) {
            return ApiResponse::error(40001, '中继端口必须为 1024-65535 的整数');
        }
        if ($relayMin > $relayMax) {
            return ApiResponse::error(40001, '中继起始端口不能大于结束端口');
        }
        if (($relayMax - $relayMin) > 1000) {
            return ApiResponse::error(40001, '中继端口区间不能超过 1000 个端口');
        }
        if ($listenPort >= $relayMin && $listenPort <= $relayMax) {
            return ApiResponse::error(40001, '中继端口区间不能包含监听端口');
        }
        if (! in_array($logLevel, (array) config('apps.cmspro.turn.log_levels', ['debug', 'info', 'warn', 'error']), true)) {
            return ApiResponse::error(40001, '日志级别不正确');
        }
        if ($secret !== '') {
            if (strlen($secret) < 16 || strlen($secret) > 128) {
                return ApiResponse::error(40001, '认证密钥长度需为 16-128 个字符');
            }
        }

        $attrs = [
            'status' => $enabled,
            'enabled' => $enabled,
            'listen_host' => $listenHost,
            'listen_port' => $listenPort,
            'public_ip' => $publicIp,
            'realm' => $realm,
            'relay_min_port' => $relayMin,
            'relay_max_port' => $relayMax,
            'allow_tcp' => $allowTcp,
            'log_level' => $logLevel,
        ];
        if ($secret !== '') {
            $attrs['auth_secret'] = $secret;
        }
        $setting->fill($attrs);
        $setting->save();

        try {
            $path = $this->writeRuntimeFile($setting);
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '运行时配置文件写入失败：' . $e->getMessage());
        }

        return ApiResponse::success([
            'setting' => $this->formData($setting),
            'runtime_file' => $path,
        ], '配置已保存');
    }

    /**
     * 运行时配置文件绝对路径。
     */
    public function configPath(): string
    {
        $dir = trim((string) config('apps.cmspro.turn.config_dir', 'app_cmspro_turn/config'), '/');

        return storage_path($dir . '/' . config('apps.cmspro.turn.config_file', 'turn.json'));
    }

    /**
     * 运行日志绝对路径。
     */
    public function logPath(): string
    {
        $dir = trim((string) config('apps.cmspro.turn.log_dir', 'app_cmspro_turn/logs'), '/');

        return storage_path($dir . '/' . config('apps.cmspro.turn.log_file', 'turn.log'));
    }

    /**
     * 生成供 Go 拓展进程读取的运行配置数组。
     */
    public function runtimeConfig(TurnSetting $setting): array
    {
        return [
            'listen_host' => (string) $setting->listen_host,
            'listen_port' => (int) $setting->listen_port,
            'public_ip' => (string) $setting->public_ip,
            'realm' => (string) $setting->realm,
            'auth_secret' => (string) $setting->auth_secret,
            'relay_min_port' => (int) $setting->relay_min_port,
            'relay_max_port' => (int) $setting->relay_max_port,
            'allow_tcp' => (bool) $setting->allow_tcp,
            'log_level' => (string) $setting->log_level,
            'log_file' => $this->logPath(),
            'status_listen' => (string) config('apps.cmspro.turn.status_listen', '127.0.0.1:19478'),
        ];
    }

    /**
     * 写入运行时配置文件（0600）。
     */
    public function writeRuntimeFile(TurnSetting $setting): string
    {
        $path = $this->configPath();
        $dir = dirname($path);
        File::ensureDirectoryExists($dir);
        File::ensureDirectoryExists(dirname($this->logPath()));

        $json = json_encode($this->runtimeConfig($setting), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('运行配置序列化失败');
        }
        if (file_put_contents($path, $json) === false) {
            throw new \RuntimeException('无法写入配置文件');
        }
        @chmod($path, 0600);

        return $path;
    }

    /**
     * 下发到本地服务拓展的 config 字段内容（仅启动控制，不含密钥）。
     *
     * user_session 固定为 false：turnserver 是纯服务端网络守护进程，不需要图形桌面会话；
     * Linux 下本地服务若按图形桌面用户降权启动，会读不到属主为 Web 用户、权限 0600 的 turn.json。
     */
    public function extensionConfigPayload(TurnSetting $setting): array
    {
        return [
            'autostart' => (bool) $setting->enabled,
            'user_session' => false,
            'args' => ['--config', $this->configPath()],
            'env' => new \stdClass(),
        ];
    }

    /**
     * 生成标准 TURN 地址列表（公网地址为空时返回空数组）。
     *
     * @return array<int,string>
     */
    public function buildNodeUrls(TurnSetting $setting): array
    {
        $host = trim((string) $setting->public_ip);
        if ($host === '') {
            return [];
        }
        if (strpos($host, ':') !== false && $host[0] !== '[') {
            $host = '[' . $host . ']';
        }
        $port = (int) $setting->listen_port;

        $urls = ['turn:' . $host . ':' . $port . '?transport=udp'];
        if ($setting->allow_tcp) {
            $urls[] = 'turn:' . $host . ':' . $port . '?transport=tcp';
        }

        return $urls;
    }

    protected function pick(array $data, string $key, $current)
    {
        return array_key_exists($key, $data) ? $data[$key] : $current;
    }

    protected function positiveInt($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value))) {
            $n = (int) trim($value);

            return $n > 0 ? $n : null;
        }

        return null;
    }
}