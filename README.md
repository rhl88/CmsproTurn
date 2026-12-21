# TURN 服务 应用文档

> 应用ID：`cmspro.turn` | 文档版本：1.0.2 | 应用版本：1.0.2 | 依赖：PHP ≥ 8.3, CmsPro ≥ 5.1.1, 应用 `cmspro.localservice`

- 官方地址：https://www.cmspro.cn/apps/cmspro.turn
- 本应用基于 CmsPro v5 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)

## 1. 应用概述

为 CmsPro 提供标准 WebRTC TURN 中继服务的可视化管理，供 `CmsproRemotedesktop` 在 P2P 失败时中转使用：

- **独立后台菜单**：「TURN 服务」下含服务概览、服务配置、远程对接三个页面
- **运行控制**：经 `cmspro.localservice` 拓展机制安装、启停、重启 Go TURN 拓展 `turnserver`，查看进程状态、状态探测与认证统计
- **配置下发闭环**：配置落库（认证密钥加密存储）→ 生成运行时配置文件 `storage/app_cmspro_turn/config/turn.json` → 写入本地服务拓展 config → 显式重启/停止进程
- **本地服务拓展页入口**：不改本地服务源码，通过全局响应中间件向「拓展管理」页注入「TURN 服务管理」与行内「TURN 管理」按钮，以 layer iframe 打开精简面板
- **远程桌面对接**：同站部署一键同步本机 TURN 节点到远程桌面 TURN 节点表；独立部署展示节点信息供主站手动新增
- **权限控制**：`cmspro.turn.view`（查看）/ `cmspro.turn.manage`（管理），API 路由组强制 JSON 响应

## 2. 目录结构

```
CmsproTurn/
├── Config/turn.php                   # 默认配置（拓展名、运行目录、默认参数、远程桌面参数）
├── Controllers/Admin/                # 后台控制器（概览/配置/远程对接/面板）与权限 Trait
├── Http/Middleware/
│   ├── ForceJsonResponse.php         # API 路由组强制 JSON 响应
│   └── InjectExtensionsPage.php      # 本地服务拓展页响应注入入口脚本
├── Migrations/                       # 应用表迁移（app_cmspro_turn_settings 及后续字段补充）
├── Models/TurnSetting.php            # TURN 服务配置模型（单行配置）
├── Routes/                           # 后台页面路由与后台接口路由
├── Services/
│   ├── LocalserviceBridge.php        # 本地服务协作桥（拓展安装/启停/配置下发）
│   ├── TurnConfigService.php         # 配置校验、读写与运行时配置文件生成
│   ├── TurnRuntimeService.php        # 概览聚合、配置下发、拓展安装与启停编排
│   ├── TurnProbeService.php          # Go 拓展状态接口探测
│   └── RemotedesktopSyncService.php  # 远程桌面 TURN 节点同步
├── Tests/Feature/                    # 应用功能测试（配置/概览/远程对接/拓展页注入）
├── Views/Admin/                      # 后台视图（dashboard/settings/remotedesktop/panel/partials）
├── doc/                              # 应用文档（SOP、特性清单、使用指南、扩展指南）
├── Install.php                       # 安装/卸载/升级迁移执行
├── icon.svg                          # 应用图标
└── manifest.json                     # 应用元数据唯一声明源
```

## 3. 应用文档

| 文档 | 说明 |
|------|------|
| [CmsPro-TURN服务-SOP.md](doc/CmsPro-TURN服务-SOP.md) | 开发与实施 SOP（架构、配置下发流程、接口清单、Go 拓展、验收流程） |
| [CmsPro-TURN服务-特性清单.md](doc/CmsPro-TURN服务-特性清单.md) | 应用特性清单与对应实现 |
| [CmsPro-TURN服务-使用指南.md](doc/CmsPro-TURN服务-使用指南.md) | 安装、配置、远程对接与常见问题指南 |
| [CmsPro-TURN服务-扩展指南.md](doc/CmsPro-TURN服务-扩展指南.md) | 与本地服务、远程桌面、Go 拓展的集成边界与二次开发说明 |

## 4. 变更记录

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.2 | 2026-12-21 | 修复 Linux 下点击启动后进程未运行：概览「启动/重启」先确保启用状态与 `turn.json` 存在，并向本地服务下发 `autostart=true` 的拓展配置后再启停（此前仅切 `status=1`，`autostart=false` 时守护不会拉起进程）；下发配置固定 `user_session=false`，避免 Linux 桌面环境下被降权为桌面用户而读不到 `0600` 的 `turn.json` |
| 1.0.1 | 2026-12-21 | 验收整改：API 路由组强制 JSON 响应；页面统一 `$.ajaxSetup` 与 401/错误消息处理；配置表补充 `status` 字段；设置页迁移至 `/admin/cmspro/turn/settings`（保留 `/config` 重定向）；节点密钥按权限脱敏；远程同步使用事务；关键业务操作记录日志；面板/设置/远程对接页 UI 与交互规范化 |
| 1.0.0 | 2026-12-21 | 首个版本：独立菜单、配置下发闭环、本地服务拓展页入口注入、iframe 精简面板、远程桌面 TURN 节点同步 |