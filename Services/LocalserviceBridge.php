<?php

namespace App\Apps\CmsproTurn\Services;

use App\Apps\CmsproLocalservice\Services\ExtensionPackageService;
use App\Apps\CmsproLocalservice\Services\ExtensionRuntimeService;
use App\Apps\CmsproLocalservice\Services\LocalServiceClient;
use App\Http\Responses\ApiResponse;

/**
 * 本地服务协作桥：通过 CmsproLocalservice 公开的通用运行时服务
 * （ExtensionRuntimeService）操作 TURN 拓展，不修改本地服务任何代码。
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
        return class_exists(ExtensionPackageService::class)
            && class_exists(LocalServiceClient::class)
            && class_exists(ExtensionRuntimeService::class);
    }

    /**
     * 读取 turnserver 拓展状态（版本、路径、运行状态、可更新标记、runtime 诊断等）。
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
            $res = app(ExtensionRuntimeService::class)->state($this->extensionName());
            $code = (int) ($res['code'] ?? -1);
            if ($code === 0 && is_array($res['data'] ?? null)) {
                $item = $res['data'];
                $installed = ! empty($item['installed_version']) || trim((string) ($item['path'] ?? '')) !== '';

                return array_merge([
                    'available' => true,
                    'installed' => $installed,
                    'running' => false,
                ], $item);
            }

            if ($code === 40403) {
                $extra = is_array($res['data'] ?? null) ? $res['data'] : [];

                return [
                    'available' => true,
                    'installed' => false,
                    'running' => false,
                    'server_ok' => (bool) ($extra['server_ok'] ?? false),
                    'server_message' => (string) ($extra['server_message'] ?? ''),
                    'message' => '未在本地服务中找到 TURN 拓展（' . $this->extensionName() . '）',
                ];
            }

            return [
                'available' => true,
                'installed' => false,
                'running' => false,
                'message' => (string) ($res['message'] ?? '读取本地服务拓展状态失败'),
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
     * 读取 turnserver 拓展运行日志（守护捕获输出 + 日志文件尾部）。
     */
    public function logs(int $tail = 200): array
    {
        return $this->callRuntime('logs', [$tail]);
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
            $res = app(ExtensionRuntimeService::class)->applyConfig($this->extensionName(), $payload, $status);

            return is_array($res) ? $res : ApiResponse::error(50001, '本地服务返回格式异常');
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '调用本地服务失败：' . $e->getMessage());
        }
    }

    protected function call(string $method): array
    {
        return $this->callRuntime($method, []);
    }

    /**
     * 调用通用运行时服务方法（异常与非法返回统一转为 ApiResponse 错误结构）。
     *
     * @param array<int,mixed> $extraArgs
     */
    protected function callRuntime(string $method, array $extraArgs = []): array
    {
        if (! $this->available()) {
            return ApiResponse::error(50301, '本地服务应用未安装或未启用');
        }

        try {
            $runtime = app(ExtensionRuntimeService::class);
            $res = $runtime->{$method}($this->extensionName(), ...$extraArgs);

            return is_array($res) ? $res : ApiResponse::error(50001, '本地服务返回格式异常');
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '调用本地服务失败：' . $e->getMessage());
        }
    }
}