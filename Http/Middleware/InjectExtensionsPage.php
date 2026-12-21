<?php

namespace App\Apps\CmsproTurn\Http\Middleware;

use App\Apps\CmsproTurn\Controllers\Admin\Concerns\ChecksTurnPermission;
use App\Apps\CmsproTurn\Services\LocalserviceBridge;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * 不改动本地服务源码的前提下，向本地服务「拓展管理」页注入 TURN 服务管理入口脚本。
 *
 * 仅处理 admin/cmspro/localservice/extensions 的 200 HTML 响应，且仅对有
 * cmspro.turn.manage 权限的登录管理员生效；任何异常均静默跳过，不影响本地服务页面。
 */
class InjectExtensionsPage
{
    use ChecksTurnPermission;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            if (! $request->is('admin/cmspro/localservice/extensions')) {
                return $response;
            }
            if (! method_exists($response, 'getContent') || $response->getStatusCode() !== 200) {
                return $response;
            }
            $contentType = (string) $response->headers->get('Content-Type');
            if ($contentType !== '' && stripos($contentType, 'text/html') === false) {
                return $response;
            }
            if (! $this->can($request, self::PERMISSION_MANAGE)) {
                return $response;
            }

            // 仅在 turnserver 拓展实际已安装时注入入口；卸载后不再显示「TURN 服务管理」按钮
            $extension = app(LocalserviceBridge::class)->extensionState();
            if (empty($extension['installed'])) {
                return $response;
            }

            $content = $response->getContent();
            if (! is_string($content) || strpos($content, 'data-cmspro-turn-inject') !== false) {
                return $response;
            }
            $pos = strripos($content, '</body>');
            if ($pos === false) {
                return $response;
            }

            $script = view('cmspro.turn::Admin.partials.extension-inject')->render();
            $response->setContent(substr($content, 0, $pos) . $script . substr($content, $pos));
        } catch (\Throwable $e) {
            Log::warning('TURN 服务：本地服务拓展页注入失败：' . $e->getMessage());
        }

        return $response;
    }
}