# turnserver 拓展（TURN 中继服务）

CmsPro TURN 服务的运行内核：基于 [pion/turn v4](https://github.com/pion/turn) 的标准 TURN 中继服务，作为「本地服务」拓展（`turnserver`）被安装、守护与启停。

## 配置

启动参数：`turnserver --config <turn.json>`（或环境变量 `CMSPRO_TURN_CONFIG`）。
配置文件由 CmsproTurn 应用生成于 `storage/app_cmspro_turn/config/turn.json`：

| 字段 | 说明 |
| --- | --- |
| listen_host | 监听地址，默认 `0.0.0.0` |
| listen_port | UDP/TCP 监听端口，默认 `3478` |
| public_ip | 对外公布 IP（中继宣告地址），为空时回退监听地址 |
| realm | TURN 认证域 |
| auth_secret | TURN REST 临时凭证共享密钥（与远程桌面节点 secret 一致） |
| relay_min_port / relay_max_port | 中继端口范围，默认 49160-49200 |
| allow_tcp | 是否同时监听 TCP |
| log_level | debug / info / warn / error |
| log_file | 日志文件路径 |
| status_listen | 本机状态接口监听地址，默认 `127.0.0.1:19478` |

认证方式：`turn.LongTermTURNRESTAuthHandler`，校验 `username = 过期时间戳:身份`，
`password = base64(HMAC-SHA1(secret, username))`，与 `CmsproRemotedesktop\Services\TurnService` 签发规则一致。

## 状态接口

- `GET http://127.0.0.1:19478/status`：返回运行状态 JSON（version、uptime_seconds、listen、active_allocations、auth_success_total、auth_failed_total 等）。
- `GET http://127.0.0.1:19478/healthz`：返回 `ok`。

## 构建与打包

```powershell
# Windows（本机）
cd app/Apps/CmsproTurn/ext-src/turn
go build -trimpath -ldflags "-s -w" -o turnserver.exe .
```

跨平台构建（在项目根或任意目录执行）：

```powershell
$env:GOOS='linux'; $env:GOARCH='amd64'; go build -trimpath -ldflags "-s -w" -o turnserver .
$env:GOOS='linux'; $env:GOARCH='arm64'; go build -trimpath -ldflags "-s -w" -o turnserver .
```

打包为本地服务「服务拓展」安装包（zip 根目录包含二进制与 `extension.json`）：

- 每个平台一份 zip：`turnserver-1.0.0-{platform}.zip`
- `extension.json` 的 `platform` 与 `entry` 按平台填写：
  - windows：`platform=windows`，`entry=turnserver.exe`
  - linux / linux-arm64：`platform=linux` / `platform=linux-arm64`，`entry=turnserver`
- 上传到版本服务器「服务拓展」，标识填写 `turnserver` 并发布对应平台版本。

## 防火墙

公网节点需放行：

- `3478/udp`、`3478/tcp`（或在 CmsproTurn 配置的监听端口）
- 中继端口区间 `49160-49200/udp`（或在 CmsproTurn 配置的中继端口区间）