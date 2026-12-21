<?php

namespace App\Apps\CmsproTurn\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 强制 API 路由组以 JSON 方式处理响应。
 *
 * 未登录（401）、CSRF 失效（419）、方法不允许（405）等异常统一返回 JSON，
 * 避免浏览器默认 Accept 下被重定向为 302 HTML 页面。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}