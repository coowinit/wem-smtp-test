# WEM SMTP Test

![Version](https://img.shields.io/badge/version-1.0.0-blue) ![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759b) ![PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4) ![License](https://img.shields.io/badge/license-GPL--2.0--or--later-green)

**轻量级 WordPress 邮件发送测试与 SMTP 环境诊断工具。**

在新建网站、配置 SMTP、排查邮件故障或开发询盘插件时，独立验证 WordPress 的 `wp_mail()` 邮件传输能力。无需创建数据库表，无第三方依赖，不保存 SMTP 凭据。

> 本插件是测试工具，不是 SMTP 配置插件。它复用网站已有的邮件传输配置，不负责建立新的 SMTP 通道，也不保证邮件最终送达。

## 核心功能

| 模块 | 功能 |
| --- | --- |
| Environment | 检测 WordPress、PHP 版本、PHP SAPI 和 OpenSSL 扩展 |
| SMTP Configuration | 读取 `WEM_SMTP_*` 常量，显示服务器、端口、加密、认证及发件信息 |
| Hook Detection | 检测 WEM 主题的 `phpmailer_init` 回调是否注册 |
| Send Test Email | 自定义单个收件地址、标题和正文，调用 `wp_mail()` 发送中英文纯文本邮件 |
| Test Result | 显示发送调用结果、观察到的传输方式及耗时 |
| Error Diagnosis | 捕获异常并提供脱敏错误分类和排查方向 |
| Security | 管理员权限、Nonce、输入校验、输出转义、密码隐藏 |

## 适用场景

- Windows + XAMPP 本地 WordPress 开发环境。
- SiteGround 等 WordPress 主机的新站邮件配置检查。
- 联系表单、企业询盘及邮件通知插件开发前的传输层验证。
- 网站迁移、更换 SMTP 服务商、更新 PHP 后的邮件回归测试。
- 排查 SMTP 连接、加密、身份认证及发件地址问题。

## 安装与使用

1. 下载完整 ZIP 安装包，或将 `wem-smtp-test` 目录复制至 `wp-content/plugins/`。
2. 在 WordPress 后台「插件」中安装并启用 **WEM SMTP Test**。
3. 打开 **工具 → SMTP Test**。
4. 检查 `SMTP Configuration & Environment` 表格。
5. 填写自己控制的测试邮箱、邮件标题与正文，点击 `Send Test Email` 一次。
6. 查看发送结果，并检查目标邮箱的收件箱及垃圾邮件文件夹。
7. 测试结束后可停用或删除插件，不需要迁移或清理自定义数据表。

> 点击发送会实际发送邮件。当前版本使用普通 POST 表单，刷新结果页面可能重复发送，请勿重复点击或刷新提交结果。

## 架构与职责

```mermaid
flowchart TD
    A[WordPress 管理员] --> B[WEM SMTP Test]
    B --> C[权限与 Nonce 检查]
    C --> D[wp_mail]
    D --> E[wp_mail_from / wp_mail_from_name]
    E --> F[PHPMailer 发件地址校验]
    F --> G[phpmailer_init]
    G --> H[网站现有 SMTP 配置]
    H --> I[邮件服务器]
    I --> J[目标邮箱]
    D --> K[发送结果与脱敏诊断]
```

插件只负责检测和主动测试，不修改 SMTP 常量、不重复配置 PHPMailer、不注册持久 SMTP 配置回调。邮件发送期间临时观察 `phpmailer_init` 和 `wp_mail_failed`，结束后移除观察回调。

与 WEM Inquiry、WEM Inquiry Cart 及 Inquiry Manager WP 均无强制依赖关系。

## SMTP 配置参考

如果网站已通过主题或其他插件配置 SMTP，通常无需再次配置。

对于 WEM Classic Blueprint 主题，SMTP 模块可读取 `wp-config.php` 中的以下常量。示例使用 163 邮箱，请替换为自己的配置；此处不包含真实账号或授权码。

```php
/* SMTP Configuration — in wp-config.php */
define( 'WEM_SMTP_ENABLED', true );
define( 'WEM_SMTP_HOST', 'smtp.163.com' );
define( 'WEM_SMTP_PORT', 465 );
define( 'WEM_SMTP_SECURE', 'ssl' );
define( 'WEM_SMTP_AUTH', true );
define( 'WEM_SMTP_USERNAME', 'your-account@163.com' );
define( 'WEM_SMTP_PASSWORD', 'YOUR_SMTP_AUTHORIZATION_CODE' );
define( 'WEM_SMTP_FROM', 'your-account@163.com' );
define( 'WEM_SMTP_FROM_NAME', 'Website' );
```

**仅定义常量不会启用 SMTP**，还需要网站加载相应的 SMTP 配置模块。本仓库不包含主题 SMTP 模块。若启用了 WEM SMTP 常量，测试工具会检查 `wem_blueprint_smtp_settings()` 和 `wem_blueprint_smtp_init()`；缺失或配置无效时拒绝发送，避免误走默认邮件通道。

使用其他 SMTP 插件时，可关闭 WEM SMTP 配置后测试。环境表格不会读取其他 SMTP 插件的内部配置；WEM Hook 未注册也不必然代表其他邮件通道不可用。

| 端口 | PHPMailer 加密标识 | 连接方式 |
| --- | --- | --- |
| 465 | `ssl` | 隐式 TLS（建立连接即加密） |
| 587 | `tls` | STARTTLS |
| 1025 | 空字符串 | 例如本地 Mailpit 测试服务，按实际配置使用 |

163 邮箱需启用 SMTP 服务并使用客户端授权码。其他服务商的参数以其实际要求为准。本地网站使用 HTTP 不妨碍 PHP 与 SMTP 服务器建立 TLS 加密连接，不需要为 localhost 安装 HTTPS 证书。不要关闭 SMTP 服务器证书验证。

## 真实测试记录

**测试日期：2026-12-11 · 本地 WordPress 环境**

| 项目 | 实测结果 |
| --- | --- |
| WordPress | 7.2（后台环境检测） |
| PHP | 8.5.13 |
| PHP SAPI | apache2handler |
| OpenSSL | Enabled |
| SMTP | smtp.163.com:465 / ssl |
| Theme SMTP Hook | Registered |
| wp_mail() | true |
| Observed transport | smtp |
| 发送耗时 | 0.94 s（单次测试） |
| 目标邮箱 | Gmail，实际收到邮件 |
| 邮件内容 | 英文与中文正常显示 |

验证依据：测试人员提供的 PowerShell、WordPress 后台发送结果和 Gmail 收件截图。未将真实邮箱地址、授权码或含个人信息的截图纳入仓库。

这次测试验证了该本地环境的真实邮件发送链路，不代表全部 WordPress/PHP 版本、其他主机、所有邮箱服务商或并发与失败重试场景均通过。

## 故障排查指南

### 1. 检查网络与 OpenSSL（Windows PowerShell）

```powershell
Test-NetConnection smtp.163.com -Port 465
php -m | Select-String openssl
```

`TcpTestSucceeded : True` 表示 TCP 连接可建立，不代表 SMTP 认证成功。CLI 的 OpenSSL 检测也不等同于 Apache 的 PHP 环境，需结合插件后台的 `PHP SAPI` 与 `OpenSSL` 行确认。

### 2. 实际案例：本地发送失败，未观察到 phpmailer_init

首次测试出现地址或邮件策略相关的分类提示，耗时 0.00 s，且 `Observed transport` 显示未观察到 `phpmailer_init`。当时网络、OpenSSL、端口及主题 Hook 注册检查均正常。

排查发现：WordPress 在 `phpmailer_init` 之前会设置并验证发件地址。本地默认发件地址可能类似 `wordpress@localhost`，如果地址校验提前失败，仅在 `phpmailer_init` 中设置有效 From 就可能太晚。

在配套 WEM 主题的 `inc/smtp.php` 中补充以下两个过滤器（依赖主题已有的 `wem_blueprint_smtp_settings()`，不是本测试插件的代码）：

```php
function wem_blueprint_smtp_from( $from ) {
    $settings = wem_blueprint_smtp_settings();
    return null !== $settings ? $settings['from'] : $from;
}
add_filter( 'wp_mail_from', 'wem_blueprint_smtp_from', 99 );

function wem_blueprint_smtp_from_name( $name ) {
    $settings = wem_blueprint_smtp_settings();
    return null !== $settings ? $settings['from_name'] : $name;
}
add_filter( 'wp_mail_from_name', 'wem_blueprint_smtp_from_name', 99 );
```

补充后保持原有 SMTP 参数不变，重新测试成功，Gmail 实际收到邮件。由于修复前未保留原始异常，默认 From 校验失败是高度吻合的解释，而非已经取得原始错误证据的唯一结论。

### 3. 常见问题速查

| 现象 | 排查方向 |
| --- | --- |
| Theme SMTP Hook 未检测到 | 使用 WEM SMTP 时检查主题 `functions.php` 与 `inc/smtp.php` 加载情况 |
| 未观察到 phpmailer_init | 检查发件地址、`pre_wp_mail` 短路及其他插件；不直接认定为 SMTP 拒绝 |
| SMTP 身份验证失败 | 检查邮箱服务开关、账号及授权码 |
| 加密或证书错误 | 核对端口与加密组合、OpenSSL、CA 证书 |
| 连接失败或超时 | 检查网络、防火墙、SMTP 地址和端口 |
| 地址或邮件策略拒绝 | 检查 From、收件地址及服务商限制；分类提示不是原始错误证据 |
| wp_mail() 返回 true，但没有收到 | 检查垃圾邮件、退信及服务商投递策略 |

### 4. 如何判断测试通过？

- `wp_mail()` 返回 true：邮件发送调用成功。
- `Observed transport: smtp`：观察回调执行时 PHPMailer 的传输方式为 SMTP。
- 目标邮箱实际收到且内容正确：本次端到端测试通过。

前两项不能单独证明最终投递。其他插件可能短路或改变邮件调用，观察结果不是完整 SMTP 会话审计。

## 安全与限制

- 仅具备 `manage_options` 权限的用户可以操作，使用 POST 与 WordPress Nonce。
- 单个收件地址；拒绝邮件头换行；输入长度受限；后台输出转义。
- 不持久化测试邮件内容或 SMTP 密码；账号与 From 掩码显示。
- 不显示原始异常、SMTP 会话或 `WP_Error` 数据，错误分类不能覆盖全部故障。
- 无自动发送、定时任务、邮件队列、自动重试或投递跟踪功能。
- 凭据应保存在受控的站点配置中，不提交至 Git，不上传含授权码的截图。
- 避免多个 SMTP 配置模块同时接管邮件传输。

## 目录结构

```text
wem-smtp-test/
├── wem-smtp-test.php   # 完整插件源码
└── README.md           # 安装、配置、实测与故障排查
```

采用单文件插件架构和 WordPress 原生 API，无 Composer、Node.js 或前端构建依赖。

## 兼容性与版本

| 项目 | 说明 |
| --- | --- |
| WordPress | 6.0+（插件声明的兼容目标） |
| PHP | 8.0+（插件声明的兼容目标） |
| 当前版本 | 1.0.0 |
| 已验证环境 | 本地 WordPress 7.2 / PHP 8.5.13 / Apache |

### v1.0.0 — 2026-12-11

- 初始版本：环境检测、WEM SMTP 配置读取、邮件测试、传输观察及脱敏诊断。
- 完成本地 163 SMTP 至 Gmail 的端到端测试。
- 补充 SMTP 配置说明及本地发件人初始化故障案例。

本次 README 完善不改变已实测的 PHP 插件代码，仍保留 v1.0.0。最低版本兼容性尚未完成完整测试矩阵。

## 许可证

GPL-2.0-or-later。与插件头部 License 声明一致。
