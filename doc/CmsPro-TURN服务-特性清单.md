# CmsPro TURN 服务 · 特性清单

> 应用 ID：`cmspro.turn` ｜ 当前版本：1.0.5

| 编号 | 特性 | 说明 |
| --- | --- | --- |
| 1 | 独立后台菜单 | 「TURN 服务」下含服务概览、服务配置、远程对接三个菜单页面 |
| 2 | 服务概览 | 展示拓展安装/版本/进程状态、状态接口探测、监听与公网地址、认证统计、运行时长；支持安装/更新拓展、启动、停止、重启（「启动/重启」先确保启用状态与 `turn.json` 存在，并下发 `autostart=true`、`user_session=false` 的拓展配置后再启停） |
| 3 | 服务配置 | 设置页路径 `/admin/cmspro/turn/settings`（旧 `/config` 302 重定向）；基本配置（启用服务、监听地址、监听端口、公网地址、认证域）与中继配置（认证密钥、中继端口区间、允许 TCP、日志级别）分 Tab；底部固定保存栏（`lay-submit` 提交）；字段说明由问号图标悬停提示承载 |
| 4 | 配置下发闭环 | 保存配置 → 写 MySQL（密钥 encrypted 加密存储、`status` 随 `enabled` 同步；配置读取接口仅管理权限明文回显密钥，查看权限不返回、概览接口不回显）→ 生成 `storage/app_cmspro_turn/config/turn.json` → 写本地服务拓展 config（autostart/user_session/args，不含密钥）→ 显式重启/停止进程 |
| 5 | 本地服务协作桥 | 只调用本地服务公开 Service（`ExtensionPackageService`、`LocalServiceClient`），不修改本地服务源码；本地服务未安装/未启用时返回明确提示 |
| 6 | 拓展管理页入口注入 | 通过全局中间件向本地服务「拓展管理」页 HTML 响应注入脚本，仅在 `turnserver` 行操作列追加「TURN 管理」按钮（页面顶部/标题栏不注入入口）；仅对拥有管理权限且 `turnserver` 拓展已安装时生效，卸载后不再注入；异常静默降级 |
| 7 | iframe 精简面板 | `/admin/cmspro/turn/panel?embed=1` 供 layer iframe 嵌入（本地服务拓展页入口与独立使用），显示状态、快捷启停（layer 确认/提示）、节点摘要，支持 postMessage 关闭弹层 |
| 8 | 远程桌面对接 | 同站：调用远程桌面 `TurnService` 创建/更新本机 TURN 节点（地址由公网地址与端口生成，密钥保持一致，事务内写入）；独立部署：展示节点信息（管理权限含明文密钥）供主站手动填写 |
| 9 | 权限控制 | `cmspro.turn.view`（查看）/ `cmspro.turn.manage`（管理），页面与全部接口均校验；超管默认全权；密钥仅管理权限接口返回明文 |
| 10 | Go TURN 拓展 `turnserver` | Go + pion/turn：TURN REST 临时凭证认证（`static-auth-secret`）、UDP/TCP 监听、中继端口区间、日志文件、本机状态接口 `127.0.0.1:19478/status` |
| 11 | 应用级测试 | 配置读写/校验/下发、接口强制 JSON 响应、概览与权限、拓展启停、远程桌面同步与密钥脱敏、拓展页注入（含已卸载不注入）共 35 个用例 |
| 12 | 安全与运行时文件声明 | 密钥加密存储；配置读取接口仅管理权限明文回显，status 接口仅返回掩码，node-info 接口（manage）返回明文；`runtime_files` 声明配置目录（protected）与日志目录（ttl 30 天） |
| 13 | 接口与交互规范 | API 路由组挂 `ForceJsonResponse` 强制 JSON 响应（未登录/异常不 302 重定向）；页面统一 `$.ajaxSetup`（CSRF + 401 过期跳转）、解析后端错误 message、关键操作防重复点击；关键业务操作写入日志（不含密钥） |
| 14 | 通用运行时依赖 | 通过本地服务 `ExtensionRuntimeService` 操作 `turnserver` 拓展（配置模板 `{{config_file}}`、日志与诊断由本地服务统一提供），不再自行拼接调用细节；本地服务版本要求 1.8.56+（Go 1.5.19+）以获得完整诊断能力，旧版本保持兼容 |
