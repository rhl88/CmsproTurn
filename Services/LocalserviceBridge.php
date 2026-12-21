<?php

namespace App\Apps\CmsproTurn\Services;

use App\Http\Responses\ApiResponse;

/**
 * 本地服务协作桥：只调用 CmsproLocalservice 的公开 Service，不修改其任何代码。
 *
 * 本地服务未安装/未启用时所有方法均返回失败结构，不抛异常。
 */
class LocalserviceBridge
{
    public function extensionName(): string
    {
        return (string) config('apps.cmspro.turn.extension_name', 'turnserver');
    }

    public function available(): bool
    {
        return class_exists(\App\Apps\CmsproLocalservice\Services\ExtensionPackageService::class)
            && class_exists(\App\Apps\CmsproLocalservice\Services\LocalServiceClient::class);
    }

    /**
     * 读取 turnserver 拓展状态（版本、路径、运行状态、可更新标记等）。
     */
    public function extensionState(): array
    {
        if (! $this->available()) {
            return [
                'available' => false,
                'installed' => false,
                'running' => false,
                'message' => '本地服务应用未安装或未启用',
            ];
        }

        try {
            $service = app(\App\Apps\CmsproLocalservice\Services\ExtensionPackageService::class);
            $states = $service->states();
            $items = $states['items'] ?? [];
            foreach ($items as $item) {
                if (($item['name'] ?? '') === $this->extensionName()) {
                    $installed = ! empty($item['installed_version']) || trim((string) ($item['path'] ?? '')) !== '';

                    return array_merge([
                        'available' => true,
                        'installed' => $installed,
                        'running' => false,
                    ], $item);
                }
            }

            return [
                'available' => true,
                'installed' => false,
                'running' => false,
                'server_ok' => (bool) ($states['server_ok'] ?? false),
                'server_message' => (string) ($states['server_message'] ?? ''),
                'message' => '未在本地服务中找到 TURN 拓展（' . $this->extensionName() . '）',
            ];
        } catch (\Throwable $e) {
            return [
                'available' => false,
                'installed' => false,
                'running' => false,
                'message' => '读取本地服务拓展状态失败：' . $e->getMessage(),
            ];
        }
    }

    public function install(): array
    {
        return $this->call('install');
    }

    public function start(): array
    {
        return $this->call('start');
    }

    public function stop(): array
    {
        return $this->call('stop');
    }

    public function restart(): array
    {
        return $this->call('restart');
    }

    /**
     * 写入本地服务 Go 端拓展配置（config JSON + 启用状态）。
     */
    public function applyExtensionConfig(array $payload, int $status = 1): array
    {
        if (! $this->available()) {
            return ApiResponse::error(50301, '本地服务应用未安装或未启用');
        }

        try {
            $client = app(\App\Apps\CmsproLocalservice\Services\LocalServiceClient::class);
            $res = $client->updateExtension($this->extensionName(), [
                'config' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'status' => $status,
            ]);

            return is_array($res) ? $res : ApiResponse::error(50001, '本地服务返回格式异常');
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '调用本地服务失败：' . $e->getMessage());
        }
    }

    protected function call(string $method): array
    {
        if (! $this->available()) {
            return ApiResponse::error(50301, '本地服务应用未安装或未启用');
        }

        try {
            $service = app(\App\Apps\CmsproLocalservice\Services\ExtensionPackageService::class);
            $res = $service->{$method}($this->extensionName());

            return is_array($res) ? $res : ApiResponse::error(50001, '本地服务返回格式异常');
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '调用本地服务失败：' . $e->getMessage());
        }
    }
}