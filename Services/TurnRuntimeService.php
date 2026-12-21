<?php

namespace App\Apps\CmsproTurn\Services;

use App\Apps\CmsproTurn\Models\TurnSetting;
use App\Http\Responses\ApiResponse;

/**
 * TURN 服务运行编排：概览聚合、配置下发、拓展安装与启停。
 */
class TurnRuntimeService
{
    public function __construct(
        protected TurnConfigService $config,
        protected LocalserviceBridge $bridge,
        protected TurnProbeService $probe,
        protected RemotedesktopSyncService $remote
    ) {
    }

    /**
     * 概览数据：配置、拓展状态、探测结果、远程桌面状态。
     */
    public function overview(): array
    {
        $setting = $this->config->current();

        return [
            'setting' => $this->config->formData($setting),
            'extension' => $this->bridge->extensionState(),
            'probe' => $this->probe->status(),
            'remotedesktop' => $this->remote->status($setting),
            'config_path' => $this->config->configPath(),
        ];
    }

    /**
     * 保存配置并下发到本地服务。
     */
    public function saveConfig(array $data): array
    {
        $saved = $this->config->save($data);
        if (($saved['code'] ?? -1) !== 0) {
            return $saved;
        }

        $setting = $this->config->current();
        $apply = $this->applyToLocalService($setting);

        return ApiResponse::success([
            'setting' => $this->config->formData($setting, true),
            'local_service' => $apply,
        ], $apply['ok'] ? '配置已保存并下发' : '配置已保存（' . $apply['message'] . '）');
    }

    /**
     * 把运行配置下发到本地服务拓展并重启/停止进程。
     *
     * 说明：本地服务 extrun 巡检只检查进程存活，配置变化不会重启运行中的进程，必须显式重启。
     */
    public function applyToLocalService(TurnSetting $setting): array
    {
        if (! $this->bridge->available()) {
            return ['ok' => false, 'message' => '本地服务应用未安装或未启用'];
        }

        $state = $this->bridge->extensionState();
        if (empty($state['installed'])) {
            return ['ok' => false, 'skipped' => true, 'message' => '尚未安装 ' . $this->bridge->extensionName() . ' 拓展，安装后生效'];
        }

        $enabled = (bool) $setting->enabled;
        $payload = $this->config->extensionConfigPayload($setting);

        $res = $this->bridge->applyExtensionConfig($payload, $enabled ? 1 : 0);
        if (($res['code'] ?? -1) !== 0) {
            return [
                'ok' => false,
                'message' => '写入本地服务拓展配置失败：' . (string) ($res['message'] ?? '未知错误'),
            ];
        }

        $action = $enabled ? 'restart' : 'stop';
        $act = $action === 'restart' ? $this->bridge->restart() : $this->bridge->stop();
        if (($act['code'] ?? -1) !== 0) {
            return [
                'ok' => false,
                'message' => ($enabled ? '重启' : '停止') . ' TURN 服务失败：' . (string) ($act['message'] ?? '未知错误'),
            ];
        }

        return [
            'ok' => true,
            'action' => $action,
            'message' => $enabled ? '已下发配置并重启 TURN 服务' : '已停用 TURN 服务',
        ];
    }

    /**
     * 在线安装/更新 turnserver 拓展，安装成功后自动下发配置并启动。
     */
    public function installExtension(): array
    {
        $res = $this->bridge->install();
        if (($res['code'] ?? -1) !== 0) {
            return $res;
        }

        $apply = $this->applyToLocalService($this->config->current());

        if (! $apply['ok']) {
            $message = '拓展安装成功，但启停失败：' . $apply['message'];
        } elseif (($apply['action'] ?? '') === 'restart') {
            $message = '拓展安装成功，TURN 服务已启动';
        } else {
            $message = '拓展安装成功，' . ($apply['message'] ?? '配置已下发');
        }

        return ApiResponse::success([
            'install' => $res['data'] ?? null,
            'local_service' => $apply,
        ], $message);
    }

    public function startExtension(): array
    {
        return $this->bridge->start();
    }

    public function stopExtension(): array
    {
        return $this->bridge->stop();
    }

    public function restartExtension(): array
    {
        return $this->bridge->restart();
    }
}