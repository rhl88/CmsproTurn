# CmsPro TURN 服务 · 扩展指南

本指南面向后续维护与二次开发者，说明与其它应用、本地服务、Go 拓展的集成边界。

## 1. 应用边界

- `CmsproTurn` 只读写自己的表 `app_cmspro_turn_settings` 与自己的运行目录 `storage/app_cmspro_turn/`；
- 对 `CmsproLocalservice`：只调用公开 Service（`ExtensionPackageService`、`LocalServiceClient`），不修改其文件；
- 对 `CmsproRemotedesktop`：只调用公开 Service `TurnService`（`create` / `update`）与模型查询，不修改其表结构与代码；
- 所有跨应用调用均先 `class_exists` 判断，目标应用未安装时友好降级。

## 2. 配置项扩展

1. 在 `Migrations/` 新增迁移文件增加字段（幂等：先 `Schema::hasTable` / `Schema::hasColumn` 判断）；
2. `Models/TurnSetting.php` 的 `$fillable`、`$casts` 同步字段；
3. `Services/TurnConfigService.php`：`formData()`、`save()` 校验与赋值、`runtimeConfig()` 输出；
4. `Controllers/Admin/ConfigController.php` 的 `only([...])` 加入新字段；
5. `Services/RemotedesktopSyncService.php` 如涉及节点参数同步调整 `nodeInfo()`；
6. `Views/Admin/settings/index.blade.php` 表单增加控件（标签 ≤5 个汉字，说明放 `data-tips`）；
7. `app/Apps/CmsproLocalservice/ext-src/turn/main.go` 的 `Config` 结构体与校验同步字段；
8. 补充测试并更新本目录文档。

> 数据库结构变更须在 `Migrations/` 新增幂等迁移文件（`Schema::hasTable` / `Schema::hasColumn` 判断，`down()` 提供回滚），由 `Install.php` 在安装/升级时自动执行。

## 3. 新增面板或页面

- 独立菜单页面：在 `manifest.json` 的 `menus.children` 增加项，在 `Routes/admin.php` 增加路由，新建控制器与 `Views/Admin/{module}/index.blade.php`；应用设置页按约定使用路径 `/admin/{app_id}/settings` 与 `Views/Admin/settings/index.blade.php`；
- iframe 精简面板（`/admin/cmspro/turn/panel`）：保持无后台布局，只依赖面板自身样式；通过 `postMessage({type:'cmspro-turn-close'})` 请求父页面关闭弹层；
- 本地服务拓展页的注入脚本在 `Views/Admin/partials/extension-inject.blade.php`，所有 DOM 操作包在 try/catch 中；修改后运行 `ExtensionsInjectTest` 回归；拓展专属功能按钮只允许注入对应拓展行的操作列，禁止在页面顶部/标题栏等全局位置追加按钮（该约定同样适用于后续新增的拓展相关按钮）。

## 4. 本地服务协作接口

`Services/LocalserviceBridge.php` 封装的调用：

| 方法 | 本地服务方法 | 返回 |
| --- | --- | --- |
| `extensionState()` | `ExtensionPackageService::states()` | 提取 `turnserver` 项，补充 `available / installed / running` |
| `install()` / `start()` / `stop()` / `restart()` | `ExtensionPackageService` 同名方法 | ApiResponse 结构数组 |
| `applyExtensionConfig($payload, $status)` | `LocalServiceClient::updateExtension()` | ApiResponse 结构数组 |

注意：`extrun` 巡检只检查进程存活，配置变化不会重启进程；配置保存后必须显式调用 `restart()`（停用则 `stop()`）。

## 5. 远程桌面对接协议

- 节点地址格式：`turn:{host}:{port}?transport=udp`、`turn:{host}:{port}?transport=tcp`（IPv6 自动加方括号）；
- 密钥：本应用 `auth_secret` 原样写入远程桌面 `TurnServer.secret`（仅同步逻辑内部使用明文）；`status` 接口的节点信息仅返回掩码 `secret_masked`，明文仅在 `node-info`（manage）接口返回；
- 默认参数：`ttl_seconds=300`、`weight=100`、`max_sessions=0`、`enabled` 跟随本机启用状态；
- 已同步节点记录在 `remote_server_id`，同步时存在则 `update`，不存在则 `create`；
- 若远程桌面提供跨站机对机接口，可在 `RemotedesktopSyncService::sync()` 中按站点配置扩展 HTTP 推送分支。

## 6. Go 拓展维护

- 源码：`app/Apps/CmsproLocalservice/ext-src/turn/`（本地服务 `.exportignore` 排除 `ext-src/`），依赖 `github.com/pion/turn/v4`；
- 认证：`turn.LongTermTURNRESTAuthHandler(authSecret, logger)`，与远程桌面凭证签发规则一致；
- 中继：`turn.RelayAddressGeneratorPortRange` 限制中继端口区间；
- 状态接口：`GET /status`、`GET /healthz`，字段变更时同步 `Views/Admin/dashboard/index.blade.php` 与 `panel/index.blade.php` 的渲染逻辑；
- 变更 Go 拓展版本需同步修改 `main.go` 的 `version` 常量与 `extension.json` 的 `version`；应用自身版本在 `manifest.json` 单独维护，发布前同步更新本目录文档与根目录 `README.md` 变更记录。