# CmsPro TURN 服务 · 开发与实施 SOP

> 应用 ID：`cmspro.turn` ｜ 应用目录：`app/Apps/CmsproTurn/` ｜ 版本：1.0.5
> 适用系统：CmsPro v5.1.1+ / PHP 8.3+ ｜ 依赖应用：`cmspro.localservice`

## 1. 目标与边界

本应用为 CmsPro 提供标准 WebRTC TURN 中继服务的可视化管理，供 `CmsproRemotedesktop` 在 P2P 失败时中转使用。

| 角色 | 职责 | 是否改动源码 |
| --- | --- | --- |
| `CmsproTurn`（本应用） | 配置管理、运行控制、状态探测、监控、与远程桌面对接、拓展管理页 iframe 面板入口 | 本次新建（白名单内） |
| `CmsproLocalservice` | 拓展包在线安装、`autostart` 进程守护、启停/重启、Go HTTP API | **不改**，仅调用其公开 Service |
| `CmsproRemotedesktop` | TURN 节点表 `app_cmspro_remotedesktop_turn_servers`、REST 临时凭证签发、健康探测 | **不改**，仅调用其公开 Service |
| `turnserver` 拓展（Go） | 实际 TURN 中继进程，读取运行配置文件，监听 3478/udp+tcp，校验 REST 临时凭证 | 本次新建（源码统一位于 `CmsproLocalservice/ext-src/turn/`） |

核心约束：`CmsproRemotedesktop\Services\TurnService` 按 TURN REST API 约定签发临时凭证：
`username = 过期时间戳:身份标识`，`password = base64(HMAC-SHA1(secret, username))`。
TURN 引擎必须支持 `static-auth-secret` 语义的长期凭证校验，密钥与远程桌面 TURN 节点 `secret` 保持一致。

## 2. 部署形态

| 形态 | 安装内容 | 对接方式 |
| --- | --- | --- |
| 同机部署 | CMSPro 框架 + `cmspro.localservice` + `cmspro.turn`（已有远程桌面） | 应用「远程对接」页一键同步：直接调用远程桌面 `TurnService` 写入/更新本机节点 |
| 独立部署（纯 TURN 节点） | CMSPro 框架 + `cmspro.localservice` + `cmspro.turn` | 「远程对接」页展示节点信息（urls / secret / 参数），在远程桌面主站「中转服务」手动新增节点（自动推送需远程桌面提供机对机接口，暂未实现） |

`manifest.json` 的 `dependencies.app_ids` 仅声明 `cmspro.localservice`，不强依赖远程桌面应用。

## 3. 架构与运行链路

```
管理员浏览器
  ├─ 独立菜单「TURN 服务」 /admin/cmspro/turn{,/settings,/remotedesktop}
  │    （旧地址 /admin/cmspro/turn/config 302 重定向到 /admin/cmspro/turn/settings）
  └─ 本地服务「拓展管理」页（注入脚本追加「TURN 服务管理」入口）
         └─ layer iframe → /admin/cmspro/turn/panel?embed=1

CmsproTurn (PHP)
  ├─ TurnConfigService        校验配置 → 写 MySQL（secret 加密）→ 生成运行时 JSON
  ├─ LocalserviceBridge       调 ExtensionPackageService / LocalServiceClient
  ├─ TurnProbeService         读取 Go 状态接口 http://127.0.0.1:19478/status
  ├─ RemotedesktopSyncService 调远程桌面 TurnService 写入本机 TURN 节点（数据库事务 + 关键操作日志）
  ├─ ForceJsonResponse        全局 API 路由组中间件：强制 JSON 响应（未登录/CSRF 失效等返回 JSON 而非 302）
  └─ InjectExtensionsPage     全局中间件：仅对本地服务拓展页 HTML 响应注入入口脚本

CmsproLocalservice (PHP → Go)
  ├─ ExtensionPackageService::install('turnserver') / start / stop / restart / states
  └─ LocalServiceClient::updateExtension('turnserver', {config, status})
         └─ extrun 守护：status=1 且 config.autostart=true → 拉起进程（3 秒巡检）

turnserver 拓展（Go + pion/turn）
  └─ --config <storage/app_cmspro_turn/config/turn.json>
       监听 0.0.0.0:3478（udp/tcp），中继端口 49160-49200，状态接口 127.0.0.1:19478
```

## 4. 配置与下发流程（保存即生效）

1. 表单提交 → `PUT /api/admin/cmspro/turn/config`（`ConfigController::apiSave`）。
2. `TurnConfigService` 校验参数（端口范围、密钥长度、中继区间等）并规范化。
3. 写入 `app_cmspro_turn_settings`（单行 id=1；`auth_secret` 使用 `encrypted` cast 加密存储，`status` 与 `enabled` 同步；配置读取接口对管理权限明文回显密钥用于编辑，查看权限不返回密钥；概览接口不回显；密钥留空表示不修改）。
4. 生成运行配置文件 `storage/app_cmspro_turn/config/turn.json`（权限 0600）：
   `listen_host / listen_port / public_ip / realm / auth_secret / relay_min_port / relay_max_port / allow_tcp / log_level / log_file / status_listen`。
5. 通过 `LocalserviceBridge::applyExtensionConfig()` 写拓展 config：
   `{"autostart":true,"args":["--config","<固定绝对路径>"],"env":{}}` 并 `status=1`。
   **密钥不写入本地服务 SQLite**（不在 args/env 中传密钥，只传配置文件路径）。
6. 调用 `ExtensionPackageService::restart('turnserver')`（**必须显式重启**：`extrun` 巡检只检查进程存活，配置变化不会让运行中的进程重启）。
7. 保存配置**不会**自动同步远程桌面节点：同站同步由「远程对接」页点击「同步到远程桌面」（`POST /api/admin/cmspro/turn/remotedesktop/sync`）触发；同步在数据库事务内写入远程桌面 TURN 节点并回写本机 `remote_server_id / remote_synced_at / remote_sync_message`。
8. 关键业务操作（配置保存下发、拓展安装/启动/停止/重启、远程桌面同步）均写入应用日志（不含密钥等敏感信息）。

## 5. 本地服务协作接口（LocalserviceBridge）

所有调用均先判断 `class_exists`，本地服务未安装/未启用时返回 `{ok:false, message}`，不抛异常。

| 方法 | 调用目标 | 说明 |
| --- | --- | --- |
| `extensionState()` | `ExtensionPackageService::states()` | 取 `turnserver` 项：`installed_version / running / pids / status / path / published / update_available / remote_version` |
| `install()` | `ExtensionPackageService::install('turnserver')` | 从版本服务器「服务拓展」拉包；注意 50021 版本闸门（需先升级本地服务应用） |
| `start()` / `stop()` / `restart()` | `ExtensionPackageService::start/stop/restart('turnserver')` | 封装启停重启 |
| `applyExtensionConfig(array $payload, int $status = 1)` | `LocalServiceClient::updateExtension('turnserver', ['config' => json, 'status' => ...])` | 写入 autostart/args；配置保存时由 `TurnRuntimeService::applyToLocalService()` 编排「下发配置 → 重启/停止」 |

## 6. 本地服务拓展管理页扩展（不改本地服务）

`CmsproTurn` 在 `ServiceProvider::boot()` 中通过 `Illuminate\Contracts\Http\Kernel::pushMiddleware()` 追加全局中间件 `InjectExtensionsPage`：

- 仅处理路径为 `admin/cmspro/localservice/extensions` 且状态 200 的 `text/html` 响应；
- 仅对拥有 `cmspro.turn.manage` 权限的登录管理员注入；
- 在 `</body>` 前插入 `Views/Admin/partials/extension-inject.blade.php` 渲染的脚本片段（带 `data-cmspro-turn-inject` 标记，防重复注入）；
- 脚本内容：`MutationObserver` 监听 Layui 已安装表格，找到 `name = turnserver` 的行并在操作列追加「TURN 管理」按钮（仅在行内操作列显示，页面顶部/标题栏不注入额外按钮）；点击以 `layer.open({type:2})` iframe 打开 `/admin/cmspro/turn/panel?embed=1`；监听面板 `postMessage` 关闭弹层；整体 try/catch，页面改版时静默失效，不影响本地服务原功能。

**风险说明**：该方式与本地服务页面 DOM 弱耦合；若后续允许修改本地服务，可替换为正式的面板注册点，本应用面板页无需改动。

## 7. 权限

| 权限码 | 名称 | 用途 |
| --- | --- | --- |
| `cmspro.turn.manage` | TURN 服务管理 | 配置保存、启停重启、安装更新拓展、远程同步、查看节点密钥、配置页明文回显密钥 |
| `cmspro.turn.view` | 查看 TURN 服务 | 查看概览、配置只读（密钥不返回）、面板只读、远程对接状态（节点密钥掩码） |

超级管理员默认拥有全部权限。后端每个接口校验权限；页面管理按钮由服务端按 `$canManage` 渲染（`@if($canManage)`），页面 `</head>` 前引入 `@include('admin.partials.permission-script')` 提供前端权限上下文；密钥按上述权限规则脱敏，仅管理权限接口（配置读取、节点信息）返回明文。

## 8. 数据模型

表 `app_cmspro_turn_settings`（单行配置）：

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| id | bigint | 主键 |
| status | tinyint | 记录状态：0-停用 1-启用（与 enabled 同步，迁移 `2026_12_21_000002_add_status_to_turn_settings_table.php` 幂等补充） |
| enabled | tinyint | 是否启用本机 TURN 服务：0-禁用 1-启用 |
| listen_host | varchar(64) | 监听地址（默认 0.0.0.0） |
| listen_port | int | 监听端口（默认 3478） |
| public_ip | varchar(128) | 对外公布 IP 或域名（external-ip） |
| realm | varchar(128) | 认证域 |
| auth_secret | text | 认证共享密钥（encrypted 加密存储；配置读取接口仅管理权限明文回显，查看权限不返回） |
| relay_min_port / relay_max_port | int | 中继端口区间 |
| allow_tcp | tinyint | 是否同时监听 TCP：0-否 1-是 |
| log_level | varchar(16) | 日志级别 debug/info/warn/error |
| remote_server_id | bigint | 同站同步的远程桌面 TURN 节点 ID（0 表示未同步） |
| remote_synced_at | datetime | 最近同步时间 |
| remote_sync_message | varchar(255) | 最近同步结果说明 |
| create_time / update_time | datetime | 时间戳 |

## 9. 接口清单

后台页面（`web` + `auth:admin`，前缀 `/admin/cmspro/turn`）：

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/` | view | 服务概览 |
| GET | `/settings` | view | 服务设置（设置页约定路径 `/admin/{app_id}/settings`） |
| GET | `/config` | — | 兼容旧地址：302 重定向到 `/settings` |
| GET | `/remotedesktop` | view | 远程桌面对接 |
| GET | `/panel` | view | iframe 精简面板（`embed=1`） |

后台接口（前缀 `/api/admin/cmspro/turn`）：

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/overview` | view | 配置摘要 + 拓展状态 + 探测结果 + 远程桌面可用性 |
| POST | `/extension/install` | manage | 在线安装/更新 `turnserver` 拓展 |
| POST | `/extension/start` | manage | 启动拓展服务 |
| POST | `/extension/stop` | manage | 停止拓展服务 |
| POST | `/extension/restart` | manage | 重启拓展服务 |
| GET | `/config` | view | 读取配置（管理权限明文回显 `auth_secret` 用于配置页编辑；仅查看权限不返回密钥，仅返回 `secret_set`） |
| PUT | `/config` | manage | 保存配置并下发（写文件 → 写拓展 config → 重启/停止） |
| GET | `/remotedesktop/status` | view | 远程桌面应用可用性与同步状态（`node` 中密钥仅返回掩码，不含明文） |
| GET | `/remotedesktop/node-info` | manage | 节点信息（含密钥明文，供独立部署手动填写） |
| POST | `/remotedesktop/sync` | manage | 同步本机节点到远程桌面 TURN 节点表 |

## 10. Go 拓展 `turnserver`

源码目录：`app/Apps/CmsproLocalservice/ext-src/turn/`（统一放在本地服务 `ext-src/` 目录；本地服务 `.exportignore` 已排除 `ext-src/`，不会进入本地服务应用导出包）。

- 技术：Go + `github.com/pion/turn/v4`，单二进制，支持 windows / linux / linux-arm64。
- 启动：`turnserver --config <config.json>`；配置路径也可由环境变量 `CMSPRO_TURN_CONFIG` 指定。
- 鉴权：`AuthHandler` 校验 `username = 过期时间戳:身份`：解析过期时间（Unix 秒）必须大于当前时间；使用共享密钥计算 `password = base64(HMAC-SHA1(secret, username))`，再返回 `turn.GenerateAuthKey(username, realm, password)`（pion 的 long-term credential key）。
- 监听：UDP（必选）与 TCP（`allow_tcp=true`）；`RelayAddressGeneratorStatic` 绑定 `listen_host` 并对外宣告 `public_ip`。
- 状态接口：`127.0.0.1:19478`，`GET /status` 返回 `{ok, version, uptime_seconds, listen, realm, public_ip, allow_tcp, auth_success_total, auth_failed_total}`。
- 日志：写入配置中的 `log_file`（`storage/app_cmspro_turn/logs/turn.log`），同时输出 stderr。
- 打包：`go build -trimpath -ldflags "-s -w" -o turnserver.exe .`（Windows 可加 `-H=windowsgui`），将 `turnserver.exe` 与 `extension.json` 打包为 `turnserver-{version}-{platform}.zip`，在版本服务器「服务拓展」新建标识 `turnserver` 并按平台上传发布。

## 11. 开发与验收流程

1. 应用代码位于 `app/Apps/CmsproTurn/`，所有改动限该目录；不修改 `CmsproLocalservice`、`CmsproRemotedesktop` 与框架文件。
2. 运行应用测试（在 `code/` 目录）：
   - `php artisan test app/Apps/CmsproTurn/Tests/Feature/TurnConfigTest.php`
   - `php artisan test app/Apps/CmsproTurn/Tests/Feature/TurnDashboardTest.php`
   - `php artisan test app/Apps/CmsproTurn/Tests/Feature/TurnRemotedesktopTest.php`
   - `php artisan test app/Apps/CmsproTurn/Tests/Feature/ExtensionsInjectTest.php`
   （分开运行，避免超时强杀）。
3. 测试须覆盖：页面 200 与权限 403、配置保存成功与业务校验错误（40001）、密钥留空不改、非法端口/中继区间/密钥长度/日志级别等边界校验、普通请求（不带 Accept）返回 JSON 而非 302 重定向、仅查看权限不返回密钥明文、`status` 字段与 `enabled` 同步、拓展启停与安装成功路径、远程同步成功与失败不回写、拓展页注入存在与无权限不注入、面板页可访问。
4. 联调验收：安装本地服务 → 安装 `turnserver` 拓展 → 保存配置 → 远程对接同步 → 远程桌面 TURN 健康探测通过 → WebRTC 实际中转成功。
5. 文档同步：`doc/` 下特性清单、使用指南、扩展指南与本 SOP 随功能变更更新。
6. Git：在应用目录内提交，仅 `git add` 本次涉及文件，不自动 push。

## 12. 已知约束与风险

- 修改拓展 config 不会触发运行中进程重启（`extrun` 行为），必须显式调用 restart。
- 远程桌面的 TURN 节点表只接受后台会话鉴权接口，独立部署暂不支持自动注册，只能人工填节点信息。
- `ExtensionPackageService::install()` 有本地服务应用版本闸门（50021）。
- 响应注入依赖本地服务拓展页的 DOM 结构，页面改版需回归注入测试。
- Go TURN 服务端性能与 TLS（5349）尚未纳入一期，后续版本补充。

## 13. 变更记录

| 版本 | 日期 | 说明 |
| --- | --- | --- |
| 1.0.5 | 2026-12-21 | 拓展管理页入口收敛：移除页面卡片标题栏的「TURN 服务管理」按钮，仅保留 `turnserver` 行操作列内的「TURN 管理」按钮；本地服务应用扩展指南 5.5 同步约定「后续新增拓展相关功能按钮只允许放对应拓展行操作列，禁止顶部/全局注入」；35 个测试全部通过 |
| 1.0.4 | 2026-12-21 | 修复 `turnserver` 拓展卸载后本地服务「拓展管理」页仍显示「TURN 服务管理」入口：`InjectExtensionsPage` 注入前经 `LocalserviceBridge::extensionState()` 校验拓展已安装（`installed` 为真）才注入，卸载后不再注入；新增「TURN 拓展已卸载时不注入入口脚本」测试，35 个测试全部通过 |
| 1.0.3 | 2026-12-21 | 接入本地服务通用拓展运行时：`LocalserviceBridge` 改为调用 `CmsproLocalservice\Services\ExtensionRuntimeService`（状态/安装/启停/配置下发/日志均走通用服务，公开方法名与返回结构不变），新增 `logs()` 读取守护捕获日志；配合本地服务 1.8.56（Go 1.5.19）获得统一状态机、健康探测与诊断透传；34 个测试全部通过 |
| 1.0.2 | 2026-12-21 | 修复 Linux 下点击启动后进程未运行：概览「启动/重启」先确保启用状态与 `turn.json` 存在，并向本地服务下发 `autostart=true` 的拓展配置后再启停；下发配置固定 `user_session=false`，避免 Linux 桌面环境下被降权为桌面用户而读不到 `0600` 的 `turn.json` |
| 1.0.1 | 2026-12-21 | 验收整改：API 路由组强制 JSON 响应；页面统一 `$.ajaxSetup` 与 401/错误消息处理；配置表补充 `status` 字段；设置页迁移至 `/admin/cmspro/turn/settings`（旧 `/config` 302 重定向）；节点密钥按权限脱敏；远程同步使用事务并记录关键业务日志；三页/面板 UI 与交互规范化 |
| 1.0.0 | 2026-12-21 | 首个版本：独立菜单、配置下发闭环、本地服务拓展页入口注入、iframe 精简面板、远程桌面 TURN 节点同步 |