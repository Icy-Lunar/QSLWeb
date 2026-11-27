# QSLWeb · Paper QSL Desk

[![License: AGPL-3.0](https://img.shields.io/badge/License-AGPL--3.0-2fca8c.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.5%2B-777bb4.svg)
![MySQL](https://img.shields.io/badge/MySQL-8.4%20LTS-4479a1.svg)

一个用于纸质业余无线电 QSL 卡片交换、寄送台账、二维码收妥确认和邮件提醒的自托管网站。

A self-hosted website for paper amateur-radio QSL exchange requests, delivery records, QR receipt confirmation and email notifications.

![QSLWeb system architecture](docs/images/system-architecture.svg)

> [!IMPORTANT]
> 当前语言支持仅为中文和英文双语。界面尚不支持其他语言，也没有可配置的多语言包。
>
> Current language support is limited to Chinese and English. No other UI languages or configurable language packs are provided yet.

## 功能 / Features

- 展示呼号、Grid Locator、QTH、DXCC/ITU/CQ、常用频段和纸质 QSL 政策。
- 站点邮箱可以公开；实体寄卡地址只有在申请人提交完整资料并确认附带回卡邮资后才显示。
- 区分“我方先寄”“对方先寄后回卡”和 Eyeball 当面交换三种流程。
- 为每张卡片生成唯一二维码；收件人必须扫描实体卡片上的二维码才能确认收妥。
- 已确认的二维码再次扫描时只显示原确认状态，不会重复提交、写台账或发送邮件。
- 管理后台在同一页展示我方寄出、对方来卡、超期提醒、邮件失败和审计记录。
- 国内和国际卡片可分别设置未收妥提醒期限，默认是 7 天和 30 天。
- SMTP 采用数据库队列，支持管理员通知、用户回执、失败重试和定时提醒。
- 支持跟随系统、浅色和深色主题，并适配手机、平板和桌面浏览器。
- 二维码凭证、姓名、邮箱、电话和地址使用 HMAC 与 AES-256-GCM 保护。
- 后台登录、交换申请、二维码查询和确认接口均包含服务端限速。

![QSL exchange workflow](docs/images/qsl-workflow.svg)

## 技术栈 / Stack

- PHP 8.5+，扩展：`pdo_mysql`、`mbstring`、`openssl`
- MySQL 8.4 LTS
- 原生 HTML、CSS、JavaScript
- Apache 或兼容的 HTTPS 反向代理
- Docker Compose（推荐部署方式）

二维码扫描和二维码生成依赖已经固定版本并存放在 `assets/vendor/`，运行时不加载第三方 CDN。

## 快速启动 / Quick start

### Docker Compose（推荐）

```bash
git clone https://github.com/Icy-Lunar/QSLWeb.git
cd QSLWeb
cp .env.example .env
```

编辑 `.env`，至少完成以下配置：

- `APP_URL`、`STATION_PUBLIC_URL`
- `APP_KEY`：64 位十六进制随机值
- `APP_ADMIN_PASSWORD_HASH`
- `STATION_CALLSIGN`、`STATION_OPERATOR`、`STATION_ADDRESS`
- `DB_PASSWORD`、`DB_ROOT_PASSWORD`
- SMTP 项（需要邮件提醒时）

生成应用密钥：

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

生成后台密码哈希：

```bash
docker run --rm -i php:8.5-cli php -r '$p=trim(fgets(STDIN)); echo password_hash($p, PASSWORD_ARGON2ID), PHP_EOL;'
```

把哈希用单引号写入 `.env`，避免其中的 `$` 被 Docker Compose 展开：

```dotenv
APP_ADMIN_PASSWORD=""
APP_ADMIN_PASSWORD_HASH='$argon2id$...'
```

启动服务：

```bash
docker compose up -d --build
```

Web 容器默认仅监听 `127.0.0.1:${APP_PORT:-8080}`。生产环境必须通过 HTTPS 反向代理访问。

### Windows 本地预览

本地预览需要 PHP、Node.js 和 MySQL 客户端/服务端位于 PATH；也可以通过 `PHP_BINARY` 和 `MYSQL_HOME` 指定位置。

```powershell
Copy-Item .env.example .env
Copy-Item database\mysql-local.ini.example database\mysql-local.ini
# 编辑以上两个文件后：
.\tools\start-preview.ps1
```

默认地址：

- 公开站点：<http://127.0.0.1:3000/>
- 扫码确认：<http://127.0.0.1:3000/scan.php>
- 管理后台：<http://127.0.0.1:3000/admin/>

## 文档 / Documentation

| 文档 | 内容 |
| --- | --- |
| [用户与管理员使用指南](docs/USER_GUIDE.md) | 访客申请、扫码确认、后台台账与日常操作 |
| [安装与运维说明](OPERATIONS.md) | 本地运行、账户配置、SMTP、定时任务和生产检查表 |
| [安全加固指南](SECURITY_HARDENING.md) | HTTPS、`.env` 防泄漏、MySQL、补丁与事件处置 |

## 项目结构 / Project layout

```text
admin/       管理后台
api/         扫码查询与确认接口
app/         应用、加密、邮件与业务逻辑
assets/      样式、前端脚本和固定版本第三方依赖
config/      环境变量映射与本地 PHP 示例配置
database/    数据库结构、迁移和本地 MySQL 示例配置
docker/      Apache 与 PHP 安全配置
docs/        使用文档与公开示意图
tools/       本地预览、通知任务和安全检查脚本
```

## 安全与隐私 / Security and privacy

- 不要提交 `.env`、`storage/`、数据库文件、备份、私钥或 SMTP 密码。
- `APP_KEY` 必须与数据库一起进行加密备份；丢失后无法解密已有二维码和联系资料。
- MySQL 不应暴露到公网，应用账户应只具备需要的表权限。
- 生产环境必须使用 HTTPS，否则浏览器通常会禁止摄像头扫码。
- 公共仓库仅包含虚构示例资料；部署者需要自行填写并保护真实电台资料。

发现安全问题时，请避免在公开 Issue 中提交密钥、地址、数据库转储或可利用细节。

## 许可证 / License

本项目依据 [GNU Affero General Public License v3.0](LICENSE) 发布，SPDX 标识为 `AGPL-3.0-only`。

如果你修改本项目并通过网络向用户提供服务，AGPL-3.0 要求向这些用户提供对应版本的完整源代码。请阅读许可证原文；本段不是法律意见。
