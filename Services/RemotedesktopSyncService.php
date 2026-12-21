<?php

namespace App\Apps\CmsproTurn\Services;

use App\Apps\CmsproTurn\Models\TurnSetting;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 与远程桌面应用（CmsproRemotedesktop）的 TURN 节点对接。
 *
 * 同站部署：直接调用其公开的 TurnService 创建/更新 TURN 节点；
 * 独立部署：仅输出节点信息（urls / secret），由管理员在主站手动新增。
 */
class RemotedesktopSyncService
{
    public function available(): bool
    {
        return class_exists(\App\Apps\CmsproRemotedesktop\Services\TurnService::class)
            && class_exists(\App\Apps\CmsproRemotedesktop\Models\TurnServer::class);
    }

    /**
     * 读取当前同步状态。
     */
    public function status(TurnSetting $setting): array
    {
        $nodeExists = false;
        if ($this->available() && (int) $setting->remote_server_id > 0) {
            try {
                $nodeExists = \App\Apps\CmsproRemotedesktop\Models\TurnServer::query()
                    ->where('id', (int) $setting->remote_server_id)
                    ->exists();
            } catch (\Throwable) {
                $nodeExists = false;
            }
        }

        return [
            'available' => $this->available(),
            'remote_server_id' => (int) $setting->remote_server_id,
            'remote_synced_at' => $setting->remote_synced_at ? (string) $setting->remote_synced_at : '',
            'remote_sync_message' => (string) $setting->remote_sync_message,
            'node_exists' => $nodeExists,
        ];
    }

    /**
     * 生成节点信息。
     *
     * 默认不返回密钥明文（secret 置空，secret_masked 为掩码），仅管理权限接口传 $withSecret = true 时返回明文。
     */
    public function nodeInfo(TurnSetting $setting, TurnConfigService $config, bool $withSecret = false): array
    {
        $urls = $config->buildNodeUrls($setting);
        $remote = (array) config('apps.cmspro.turn.remotedesktop', []);
        $secret = trim((string) $setting->auth_secret) !== '' ? (string) $setting->auth_secret : '';

        return [
            'name' => '本机 TURN（' . (trim((string) $setting->public_ip) !== '' ? trim((string) $setting->public_ip) : trim((string) $setting->listen_host)) . '）',
            'urls' => $urls,
            'urls_text' => implode("\n", $urls),
            'secret' => $withSecret ? $secret : '',
            'secret_masked' => $secret !== '' ? '********' : '',
            'ttl_seconds' => (int) ($remote['ttl_seconds'] ?? 300),
            'weight' => (int) ($remote['weight'] ?? 100),
            'max_sessions' => (int) ($remote['max_sessions'] ?? 0),
            'enabled' => (bool) $setting->enabled,
            'ready' => trim((string) $setting->public_ip) !== '',
            'message' => trim((string) $setting->public_ip) !== '' ? '' : '请先在「服务配置」填写对外公布 IP 或域名',
        ];
    }

    /**
     * 同步本机 TURN 节点到远程桌面应用（远程节点写入与本机同步记录在同一事务内）。
     */
    public function sync(TurnSetting $setting, TurnConfigService $config): array
    {
        if (! $this->available()) {
            return ApiResponse::error(50302, '未检测到远程桌面应用（cmspro.remotedesktop），请确认已安装并启用');
        }

        $info = $this->nodeInfo($setting, $config, true);
        if (! $info['ready']) {
            return ApiResponse::error(40002, $info['message']);
        }
        if (trim($info['secret']) === '') {
            return ApiResponse::error(40002, 'TURN 认证密钥为空，无法同步');
        }

        try {
            $result = DB::transaction(fn () => $this->persistNode($setting, $this->buildPayload($info)));
            Log::info('TURN 服务：远程桌面 TURN 节点同步成功', [
                'app' => 'cmspro.turn',
                'server_id' => (int) $result['server']->id,
                'action' => $result['action'],
            ]);

            return ApiResponse::success([
                'remote_server_id' => (int) $result['server']->id,
                'remote_synced_at' => (string) $setting->remote_synced_at,
                'remote_sync_message' => (string) $setting->remote_sync_message,
            ], $result['message']);
        } catch (\InvalidArgumentException $e) {
            Log::warning('TURN 服务：远程桌面 TURN 节点同步参数校验失败', [
                'app' => 'cmspro.turn',
                'error' => $e->getMessage(),
            ]);

            return ApiResponse::error(40001, $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('TURN 服务：远程桌面 TURN 节点同步失败', [
                'app' => 'cmspro.turn',
                'error' => $e->getMessage(),
            ]);

            return ApiResponse::error(50001, '同步失败：' . $e->getMessage());
        }
    }

    /**
     * 组装远程桌面 TurnService 的节点载荷。
     */
    protected function buildPayload(array $info): array
    {
        return [
            'name' => mb_substr($info['name'], 0, 100),
            'urls' => $info['urls_text'],
            'secret' => $info['secret'],
            'ttl_seconds' => $info['ttl_seconds'],
            'weight' => $info['weight'],
            'max_sessions' => $info['max_sessions'],
            'enabled' => $info['enabled'],
            'remark' => '由 TURN 服务应用同步',
        ];
    }

    /**
     * 事务内写入或更新远程桌面节点，并回写本机同步记录。
     *
     * @return array{server:object,message:string,action:string}
     */
    protected function persistNode(TurnSetting $setting, array $payload): array
    {
        $service = app(\App\Apps\CmsproRemotedesktop\Services\TurnService::class);

        $server = null;
        if ((int) $setting->remote_server_id > 0) {
            $server = \App\Apps\CmsproRemotedesktop\Models\TurnServer::query()->find((int) $setting->remote_server_id);
        }

        if ($server) {
            $server = $service->update($server, $payload);
            $action = 'update';
            $message = '已更新远程桌面 TURN 节点 #' . $server->id;
        } else {
            $server = $service->create($payload);
            $action = 'create';
            $message = '已创建远程桌面 TURN 节点 #' . $server->id;
        }

        $setting->forceFill([
            'remote_server_id' => (int) $server->id,
            'remote_synced_at' => now(),
            'remote_sync_message' => mb_substr($message, 0, 255),
        ])->save();

        return ['server' => $server, 'message' => $message, 'action' => $action];
    }
}