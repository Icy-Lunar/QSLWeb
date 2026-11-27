# Paper QSL Desk 操作说明

本文档涵盖本地启动、后台登录、交换申请、QSL 卡片登记、二维码打印、扫码确认、邮件提醒和生产部署。

## 1. 系统组成

| 组件 | 用途 | 本地地址或位置 |
| --- | --- | --- |
| PHP 网站 | 公开页面、后台和扫码接口 | `127.0.0.1:8080` |
| 实时预览代理 | 自动刷新与敏感路径拦截 | `http://127.0.0.1:3000` |
| MySQL 8.4 LTS | 卡片、状态和限速记录 | `127.0.0.1:3306` |
| 配置文件 | 账号、电台资料和数据库连接 | `.env` |

当前界面仅支持中文和英文双语，并针对以下设备进行响应式适配：

- 手机：360–720 px，单列资料卡、卡片式后台记录、全宽操作按钮。
- Pad：768–1100 px，双列电台资料、压缩间距和触控友好的导航。
- 电脑：1100 px 以上，完整双列布局和宽屏管理表格。

公开页面页眉提供“跟随系统 / 浅色 / 深色”主题选项。选择保存在当前浏览器中；“跟随系统”会在操作系统主题变化时自动同步。

## 2. 启动与停止

在 PowerShell 中进入项目目录：

```powershell
Set-Location <QSLWeb 项目目录>
```

首次运行先复制公开示例配置；这两个本地文件均已被 Git 忽略：

```powershell
Copy-Item .env.example .env
Copy-Item database\mysql-local.ini.example database\mysql-local.ini
```

编辑 `.env` 中的后台账号、电台资料、应用密钥和数据库密码，并按实际 MySQL 安装位置修改 `database/mysql-local.ini`。PHP、Node.js 和 MySQL 工具可放入 `PATH`，也可分别通过 `PHP_BINARY` 与 `MYSQL_HOME` 指定。

一键启动 MySQL、PHP 和实时预览：

```powershell
.\tools\start-preview.ps1
```

访问地址：

- 公开网站：<http://127.0.0.1:3000/>
- 扫码确认：<http://127.0.0.1:3000/scan.php>
- 管理后台：<http://127.0.0.1:3000/admin/>

停止前端预览但保持数据库运行：

```powershell
.\tools\stop-preview.ps1
```

单独启动或停止 MySQL：

```powershell
.\tools\start-mysql.ps1
.\tools\stop-mysql.ps1
```

## 3. 后台账号与密码

本地登录信息保存在 `.env`：

```dotenv
APP_ENV="local"
APP_ADMIN_USER="admin"
APP_ADMIN_PASSWORD="本地强密码"
APP_ADMIN_PASSWORD_HASH=''
```

1. 打开 `/admin/`。
2. 使用 `APP_ADMIN_USER` 和 `APP_ADMIN_PASSWORD` 登录。
3. 不要截图、复制或提交 `.env`。

正式部署必须使用密码哈希：

```dotenv
APP_ENV="production"
APP_ADMIN_PASSWORD=""
APP_ADMIN_PASSWORD_HASH='$2y$...'
```

修改 `.env` 后需要重启预览或生产 PHP 进程。

## 4. 配置公开电台资料

编辑 `.env` 中的以下项目：

| 配置项 | 含义 |
| --- | --- |
| `STATION_CALLSIGN` | 电台呼号 |
| `STATION_OPERATOR` | 操作员中文名和英文名 |
| `STATION_ADDRESS` | 交换申请成功后显示的寄卡地址，使用 `\n` 换行 |
| `STATION_GRID` | Grid Locator |
| `STATION_QTH` | 台址，建议中英双语 |
| `STATION_POSTAL_CODE` | 邮政编码 |
| `STATION_DXCC` | DXCC、ITU、CQ 信息 |
| `STATION_BANDS` | 常用频段 |
| `STATION_MODES` | 常用模式 |
| `STATION_COUNTRY` | 国家中英文名称 |
| `STATION_EMAIL` | 可选的 QSL 专用邮箱 |
| `STATION_PUBLIC_URL` | 打印标签“访问电台主页”二维码使用的网址 |

地址示例：

```dotenv
STATION_ADDRESS="中国 xx省 xx市 xx路 88 号\nNo. 88, Example Road, City, Province, P.R. China\nPostal Code: 000000"
```

只填写愿意提供给有效申请人的寄卡资料。建议使用 QSL 专用邮箱和邮寄地址，不展示私人电话或其他敏感资料。

## 5. 先判断是哪一种交换流程

系统把纸质 QSL 分为三种流程，避免把“谁先寄卡”混在同一张表里：

| 场景 | 正确入口 | 处理过程 |
| --- | --- | --- |
| 对方先寄给我 | 公开页“申请交换” | 对方提交资料并确认附带回卡邮资 → 看到本站地址 → 管理员收到来卡后生成回卡 → 对方扫码确认 |
| 我先寄给对方 | 后台“登记 QSL” | 管理员直接填写对方收件资料 → 寄出 → 国内 7 天或国际 30 天仍未扫码时提醒双方 |
| 当面交换 | 后台“登记 QSL”选择 Eyeball | 只保留通联与交付记录，不要求邮寄地址、电话，也不产生超时邮件 |

对方不需要拥有自己的确认网站。所有申请、通知和扫码确认均在本站完成。

## 6. 对方先寄：处理交换申请

1. 对方打开 `/exchange.php`，填写呼号、收件人、邮箱、电话、完整地址、国家或地区和邮寄范围。
2. 对方必须勾选“附带回卡邮资”和隐私同意；只有申请保存成功后，本站寄卡地址才会显示。
3. 管理员登录后台，在总看板的“对方寄给我的卡片”区域查看资料。收到对方纸质卡片后进入对应记录，点击“确认已收到对方来卡”。
4. 准备好本站回卡后点击“生成并登记回卡”，系统会自动带入对方地址并跳转到双二维码打印页。
5. 对方收到回卡后扫描“确认收妥”二维码，申请自动进入“交换完成”。

姓名、邮箱、电话和地址在数据库中均使用 AES-256-GCM 加密；公开申请页、首页源码以及申请失败页面都不会包含本站地址。

## 7. 我先寄或当面交换：登记并打印 QSL

1. 登录后台，点击“登记 QSL”。
2. 我方先寄时选择“邮寄 / Direct Mail”，填写对方姓名、邮箱、电话、完整地址、国家或地区，并准确选择国内或国际。
3. 当面交换时选择“当面交换 / Eyeball QSL”；邮寄资料会隐藏且不保存。
4. 点击“保存并生成二维码”。
5. 在二维码页面选择“打印标签”。标签只显示两个二维码：左侧用于收妥确认，右侧链接到 `STATION_PUBLIC_URL`。
6. 分别检查两个二维码清晰可扫后，将标签贴到对应 QSL 卡片上。

二维码凭证由系统自动生成，不需要人工配置编号。数据库只保存二维码的 HMAC 摘要和 AES-256-GCM 密文。

新部署直接使用 `database/schema.sql`。升级旧部署时，先同时备份数据库和 `APP_KEY`，再执行完整迁移：

```powershell
Get-Content .\database\migration-2026-11-22-qsl-workflow.sql -Raw |
  mysql --host=127.0.0.1 --user=root --password qsl_station
```

## 8. 收件人扫码确认

1. 收件人打开 `/scan.php`。
2. 允许浏览器使用摄像头。
3. 将标签左侧“确认收妥 / Confirm receipt”二维码放入取景框；右侧二维码只用于访问电台主页。
4. 核对呼号、频段和寄出日期。
5. 点击“确认收到 / Confirm receipt”。

若该二维码此前已经确认，扫码页会显示原确认时间并提示可能由本人、同一收件人或其他拿到卡片的人完成；系统不会再次提交确认或重复发送管理员邮件。

摄像头画面只在浏览器本地处理，不上传或保存照片。公网环境必须启用 HTTPS，否则浏览器通常会禁用摄像头。

## 9. SMTP 邮件和未收妥提醒

在 `.env` 中配置专用发信账户：

```dotenv
SMTP_HOST="smtp.example.com"
SMTP_PORT="587"
SMTP_ENCRYPTION="tls"
SMTP_USERNAME="qsl@example.com"
SMTP_PASSWORD="应用专用密码"
SMTP_FROM_EMAIL="qsl@example.com"
SMTP_FROM_NAME="Paper QSL Desk"
SMTP_ADMIN_EMAIL="admin@example.com"
QSL_DOMESTIC_REMINDER_DAYS="7"
QSL_INTERNATIONAL_REMINDER_DAYS="30"
```

推荐使用服务商提供的应用专用密码，不要使用邮箱网页登录密码。生产环境只能使用 `tls`（STARTTLS）或 `ssl`，程序会校验证书，不允许降级为明文 SMTP。

邮件先写入数据库队列，因此 SMTP 暂时故障不会丢失申请。管理员可在后台“邮件通知”查看状态、重试失败邮件或立即处理。正常运行时必须每 5 分钟执行一次通知任务。

Windows 本地手动执行：

```powershell
.\tools\process-notifications.ps1
```

Windows 任务计划程序可创建每 5 分钟运行的任务，程序为 `powershell.exe`，参数为：

```text
-NoProfile -ExecutionPolicy Bypass -File "C:\path\to\QSLWeb\tools\process-notifications.ps1"
```

Docker/Linux 的 cron 示例：

```cron
*/5 * * * * cd /opt/paper-qsl && docker compose exec -T web php /opt/qsl/app/console-notifications.php >> /var/log/paper-qsl-mail.log 2>&1
```

通知规则：新申请通知管理员并向申请人发回执；扫码确认通知管理员；邮寄卡国内超过 7 天、国际超过 30 天仍未确认时通知管理员和已登记邮箱的收件人。每个事件使用唯一键防止重复发信。

## 10. 管理员台账

后台首页是统一总看板：上方分开说明“我方寄出”和“对方先寄给我”两条流程，下方在同一页显示我方卡片台账、对方来卡申请、待办提醒和最近操作。两张列表分别筛选，筛选其中一张不会丢失另一张的当前筛选状态。每张卡片及每项申请都有操作留痕；“邮件通知”保留发送、失败、重试次数和错误摘要。

这些留痕不替代数据库备份。建议按实际法规制定个人资料保留期限，完成交换且超过保留期后由维护人员进行受控清理，不要直接通过公网数据库工具操作。

## 11. 数据与安全

公网部署前必须同时阅读 [`SECURITY_HARDENING.md`](SECURITY_HARDENING.md)，并执行 `.\tools\security-check.ps1`。

- `.env`、`storage/app.key` 和数据库备份必须保密。
- `storage/app.key` 必须与数据库同步备份，否则无法重新打印已有二维码。
- 本地 MySQL 仅监听 `127.0.0.1`，网站账户只有 `SELECT`、`INSERT`、`UPDATE` 权限。
- 后台登录每个来源 15 分钟最多尝试 5 次。
- 扫码查询和确认接口有独立限速。
- 后台会话闲置 30 分钟后失效。
- 生产模式启用 CSP、安全 Cookie、点击劫持防护、跨源隔离和 HTTPS 强制跳转。

## 12. 生产部署检查表

部署到公网前确认：

- `APP_ENV=production`
- `APP_REQUIRE_HTTPS=true`
- 配置真实 HTTPS 域名和 `APP_URL`
- 清空 `APP_ADMIN_PASSWORD`，设置 `APP_ADMIN_PASSWORD_HASH`
- 显式设置随机的 64 位十六进制 `APP_KEY`
- MySQL 不开放公网端口
- Web 服务器禁止访问 `.env`、`app/`、`config/`、`database/`、`docker/`、`storage/` 和 `tools/`
- 定期加密备份数据库和 `APP_KEY`
- 定期更新 PHP、MySQL 和二维码依赖
- 配置 SMTP 并确认 5 分钟通知任务持续运行
- 从站外验证首页和申请表源码不包含 `STATION_ADDRESS`

## 13. 常见问题

### 页面配置修改后没有变化

`.env` 只在 PHP 进程启动时读取。执行：

```powershell
.\tools\stop-preview.ps1
.\tools\start-preview.ps1
```

### 无法登录后台

检查 MySQL 是否运行，并确认 `.env` 中的用户名和密码。连续失败过多时等待 15 分钟再试。

### 手机无法打开摄像头

正式网站必须使用 HTTPS。检查浏览器摄像头权限，并使用最新版 Chrome、Edge 或 Safari。

### MySQL 无法连接

执行：

```powershell
.\tools\start-mysql.ps1
```

MySQL 日志位置由 `database/mysql-local.ini` 的 `log-error` 配置决定。

### 邮件一直停留在等待中

确认 `SMTP_HOST` 等配置有效，并执行 `tools\process-notifications.ps1`。若后台显示失败，先修正 SMTP 主机、端口、加密方式或应用专用密码，再在“邮件通知”中重试。
