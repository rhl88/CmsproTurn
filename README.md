# CmsproTurn（TURN 服务）

CmsPro 的标准 WebRTC TURN 中继服务可视化管理应用。

- 通过「本地服务」拓展机制运行与守护 Go TURN 服务（`turnserver`），不修改本地服务源码；
- 提供独立后台菜单（服务概览 / 服务配置 / 远程对接）与 iframe 精简面板；
- 在本地服务「拓展管理」页注入「TURN 服务管理」入口（响应注入，不改本地服务文件）；
- 可与 `CmsproRemotedesktop` 一键同步本机 TURN 节点；独立部署时输出节点信息供主站手动填写。

## 目录结构

```
CmsproTurn/
├── manifest.json                应用清单（菜单、权限、依赖、运行时文件声明）
├── ServiceProvider.php          路由、视图、响应注入中间件注册
├── Install.php                  安装/卸载迁移兜底
├── Config/turn.php              默认配置
├── Controllers/Admin/           后台页面与接口控制器
├── Http/Middleware/             InjectExtensionsPage（本地服务拓展页响应注入）
├── Services/                    配置、本地服务桥、探测、远程同步、运行编排
├── Models/TurnSetting.php       配置模型（单行表）
├── Migrations/                  配置表迁移
├── Routes/                      admin.php / admin_api.php
├── Views/Admin/                 概览、配置、远程对接、面板、注入脚本片段
├── Tests/                       应用级测试
└── doc/                         SOP、特性清单、使用指南、扩展指南
```

> `turnserver` Go 拓展源码统一维护在 `app/Apps/CmsproLocalservice/ext-src/turn/`，发布包输出到其 `dist/` 目录。

## 快速开始

1. 应用市场安装并启用 `cmspro.turn`（自动依赖 `cmspro.localservice`）。
2. 后台「TURN 服务 → 服务概览」点击「安装/更新拓展」安装 `turnserver` 拓展。
3. 「服务配置」填写监听地址、端口、公网 IP/域名、中继端口区间并保存（自动写运行配置 → 下发本地服务 → 重启进程）。
4. 「远程对接」点击「同步到远程桌面」写入远程桌面 TURN 节点（同站部署）；独立部署复制节点信息到主站手动新增。

详细说明见 `doc/` 下文档。