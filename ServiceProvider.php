<?php

namespace App\Apps\CmsproTurn;

use App\Apps\CmsproTurn\Http\Middleware\ForceJsonResponse;
use App\Apps\CmsproTurn\Http\Middleware\InjectExtensionsPage;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path('app/Apps/CmsproTurn/Config/turn.php'),
            'apps.cmspro.turn'
        );
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
        $this->registerExtensionsPageInjection();
    }

    protected function registerRoutes(): void
    {
        // 后台页面路由
        Route::prefix('admin/cmspro/turn')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproTurn/Routes/admin.php'));

        // 后台接口路由（不限定命名空间，路由文件内使用完整类名）；ForceJsonResponse 置于最前，保证异常均返回 JSON
        Route::prefix('api/admin/cmspro/turn')
            ->middleware([ForceJsonResponse::class, 'web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproTurn/Routes/admin_api.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproTurn/Views'),
            'cmspro.turn'
        );
    }

    /**
     * 不改动本地服务源码的前提下，向本地服务「拓展管理」页注入 TURN 服务管理入口。
     */
    protected function registerExtensionsPageInjection(): void
    {
        try {
            if (! $this->app->bound(Kernel::class)) {
                return;
            }
            $kernel = $this->app->make(Kernel::class);
            if (method_exists($kernel, 'pushMiddleware')) {
                $kernel->pushMiddleware(InjectExtensionsPage::class);
            }
        } catch (\Throwable) {
            // 注入失败不影响应用其余功能与本地服务页面
        }
    }
}