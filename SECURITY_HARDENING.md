# Paper QSL Desk 安全加固与公网部署指南

本文档基于 2026-11-23 的官方安全信息，适用于本项目的 PHP、Apache、MySQL 和 Docker 部署。安全更新会持续变化，上线后仍需定期检查供应商公告。

## 1. 当前已经落实的加固

| 项目 | 当前状态 |
| --- | --- |
| 本地 PHP | PHP 8.6.0，已包含 2026 年 10 月关键安全修复 |
| 生产 PHP 镜像 | 固定为 `php:8.5.13-apache-bookworm`，不再使用浮动的 PHP 8.3 标签 |
| MySQL | MySQL 8.4.13 LTS，固定补丁版本 |
| Web 根目录 | 生产镜像只复制公开入口、前端资源和 `favicon.ico`；`app/`、`config/`、`.env`、数据库脚本不在 Apache 根目录中 |
| `.env` | 被 Git 和 Docker 构建上下文排除；Docker 不再把整个项目挂载到 Apache 根目录 |
| 容器密钥隔离 | Web 容器使用环境变量白名单，不会获得 `DB_ROOT_PASSWORD` |
| 数据库网络 | 本机仅监听 `127.0.0.1:3306`；Docker Compose 不发布 3306 端口 |
| 数据库权限 | 应用账户只有 `SELECT`、`INSERT`、`UPDATE`，没有 `DELETE`、`DROP`、`ALTER`、`FILE` 或授权权限 |
| PHP 运行时 | 关闭版本暴露、远程文件打开、文件上传和危险进程函数；限制请求大小、执行时间与内存 |
| 会话 | 严格模式、仅 Cookie、HttpOnly、SameSite、登录后换 ID、每 15 分钟轮换、30 分钟闲置失效、8 小时绝对失效 |
| 代理头 | 只有 `APP_TRUSTED_PROXIES` 中的来源才能提供 `X-Forwarded-For` 和 `X-Forwarded-Proto` |
| Host 头 | 生产环境只接受与 `APP_URL` 一致的主机名，HTTPS 跳转不再信任用户提交的 Host |
| 容器 | Web 文件系统只读、`no-new-privileges`、PID 限制、临时目录使用 tmpfs |
| 敏感路径 | Apache、本地实时预览代理和 PHP 预览服务器三层阻止 `.env`、`.git`、配置、日志、SQL 和备份文件 |
| 申请人资料 | 姓名、邮箱、电话和邮寄地址以 AES-256-GCM 加密；邮箱仅另存不可逆 HMAC 用于比对 |
| SMTP | 生产环境只允许 TLS/SMTPS、校验证书，邮件先进入可审计队列并限制重试次数 |

## 2. 上线前必须完成

### 2.1 使用正式安全配置

生产环境至少配置：

```dotenv
APP_ENV="production"
APP_URL="https://qsl.example.com"
APP_REQUIRE_HTTPS="true"
APP_ADMIN_PASSWORD=""
APP_ADMIN_PASSWORD_HASH='$argon2id$...'
APP_KEY="64位随机十六进制值"
DB_USER="qsl_user"
DB_PASSWORD="至少32位、与其他系统不同的随机密码"
DB_ROOT_PASSWORD="另一条不同的随机密码"
SMTP_ENCRYPTION="tls"
SMTP_ADMIN_EMAIL="仅用于本站管理提醒的邮箱"
```

生成应用密钥：

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

生成 Argon2id 管理密码哈希。执行后输入密码并回车，不要把明文密码写进命令行历史：

```powershell
php -r '$p=trim(fgets(STDIN)); echo password_hash($p, PASSWORD_ARGON2ID), PHP_EOL;'
```

程序会在生产模式下拒绝以下危险配置：HTTP `APP_URL`、空 `APP_KEY`、无效密码哈希、明文后台密码、root 数据库账户、短数据库密码，以及没有可信地址清单的代理信任。

### 2.2 限制 `.env` 文件权限

Linux：

```bash
chown root:www-data .env
chmod 640 .env
```

Windows 单用户部署：

```powershell
icacls .env /inheritance:r /grant:r "${env:USERNAME}:(F)" "*S-1-5-18:(F)" "*S-1-5-32-544:(F)"
icacls storage\app.key /inheritance:r /grant:r "${env:USERNAME}:(F)" "*S-1-5-18:(F)" "*S-1-5-32-544:(F)"
```

不要把 `.env` 放进可公开下载的目录，不要提交到 Git，不要发送到聊天、工单或公开日志。SMTP 应使用应用专用密码。更高安全需求应改用 Docker Secrets、云密钥管理服务或主机的 systemd credentials。程序支持 `APP_KEY_FILE`、`APP_ADMIN_PASSWORD_HASH_FILE`、`DB_PASSWORD_FILE` 和 `SMTP_PASSWORD_FILE`。

### 2.3 重新构建，而不是继续运行旧镜像

```powershell
docker compose down
docker compose build --pull --no-cache
docker compose up -d
```

当前 Compose 默认只把 Web 端口绑定到 `127.0.0.1:8080`。应让 Nginx、Caddy 或其他 HTTPS 反向代理连接该端口，不要直接把 8080 暴露到公网。

## 3. 反向代理与 HTTPS

Nginx 最小示例：

```nginx
server {
    listen 443 ssl http2;
    server_name qsl.example.com;

    client_max_body_size 2m;
    server_tokens off;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Real-IP $remote_addr;
    }

    location ~ /\. {
        return 404;
    }
}
```

只有代理和 PHP 位于同一台主机时，才使用：

```dotenv
APP_TRUST_PROXY="true"
APP_TRUSTED_PROXIES="127.0.0.1,::1"
```

如果代理位于其他主机或容器，请填写其实际固定源地址。不要填写 `0.0.0.0/0`，也不要为了“让它能工作”而信任任意代理头。

公网只开放 80/443。3306、8080、管理面板调试端口和 Docker API 均不得对公网开放。可从另一台网络主机运行端口扫描验证，而不是只在服务器本机检查。

## 4. MySQL 安全

- MySQL 与网站同机或同一私有 Docker 网络时，不发布 3306。
- 应用只使用 `qsl_user`，绝不使用 root。
- `database/init-security.sh` 会在新数据卷首次初始化时撤销多余权限，只授予 `SELECT`、`INSERT`、`UPDATE`。
- 初始化脚本不会自动修改已经存在的数据卷。旧部署需要手动执行并替换实际数据库名、用户名和来源主机：

```sql
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'qsl_user'@'%';
GRANT SELECT, INSERT, UPDATE ON qsl_station.* TO 'qsl_user'@'%';
FLUSH PRIVILEGES;
```

- 数据库位于另一台主机时必须使用 TLS，设置 `DB_SSL_CA` 并保持 `DB_SSL_VERIFY_SERVER_CERT=true`。服务器端可启用 `require_secure_transport=ON`，并为应用账户设置 `REQUIRE SSL`。
- 禁止 `local_infile`、X Plugin 和不需要的外部监听；这些选项已写入本机及 Docker 配置。
- 数据库备份应加密，备份介质不能通过 Web 服务器访问。
- `APP_KEY` 泄露会同时影响二维码凭证和交换申请中的个人资料；必须与数据库同步备份并严格限制读取权限。
- 管理后台会显示解密后的收件资料，应只允许可信管理员使用，并通过 HTTPS、强密码和网络访问控制保护后台。

## 5. 自动安全检查

本地预览启动后执行：

```powershell
.\tools\security-check.ps1
```

脚本会检查：

- PHP 和 MySQL 安全基线版本；
- `.env`、`.git`、配置、数据库脚本和密钥路径是否返回 403/404；
- HTTP 安全响应头；
- 3306 是否仅监听回环地址；
- 应用数据库账户是否保持最小权限；
- Docker Compose 配置能否解析。

还应从公网执行：

```bash
curl -i https://qsl.example.com/.env
curl -i https://qsl.example.com/.env.bak
curl -i https://qsl.example.com/.git/config
curl -i https://qsl.example.com/config/config.php
```

这些地址必须返回 404 或 403，绝不能返回 200、重定向到文件内容或泄露 PHP 错误。

## 6. 更新与 CVE 处理

截至 2026-11-22，PHP 官方已发布 8.5.13 安全更新，PHP 8.5.12 之前存在可导致未认证远程代码执行的关键问题。规避配置不能替代版本升级。本项目生产镜像固定为 8.5.13；本机预览为 PHP 8.6.0。MySQL 使用当前 8.4.13 LTS 补丁版本。

建议每月至少检查一次，并在安全版本发布后尽快完成：

1. 查看 PHP、MySQL 和基础镜像的官方安全公告。
2. 修改 Dockerfile 中的完整补丁版本，而不是只写 `8.5`、`8.4` 或 `latest`。
3. 执行 `docker compose build --pull --no-cache`。
4. 在测试环境运行登录、登记、打印、扫码和 `security-check.ps1`。
5. 备份数据库与 `APP_KEY` 后再滚动更新生产服务。

## 7. 入侵或泄露处置

如果 `.env`、容器环境、数据库备份或日志曾经被公开访问：

1. 立即下线受影响入口并保存访问日志证据。
2. 更换后台密码、数据库应用密码和数据库 root 密码。
3. 撤销未知数据库账户、SSH 密钥、访问令牌和容器凭证。
4. 检查数据库记录、管理员会话、Web 文件和计划任务是否被篡改。
5. 若 `APP_KEY` 泄露，必须视为二维码密文已泄露并轮换密钥；旧卡片二维码将无法重新解密打印，需要重新签发。轮换前先保留取证备份。
6. 从可信镜像和干净备份重建，不要只删除可疑文件后继续运行。

## 8. 官方参考

- [PHP 8.5.13 安全版本公告](https://www.php.net/releases/8_5_13.php)
- [PHP 8 ChangeLog](https://www.php.net/ChangeLog-8.php)
- [PHP 支持版本周期](https://www.php.net/supported-versions.php)
- [PHP Session Security](https://www.php.net/manual/en/session.security.php)
- [PHP Security Manual](https://www.php.net/manual/en/security.php)
- [MySQL 8.4.13 Release Notes](https://dev.mysql.com/doc/relnotes/mysql/8.4/en/news-8-4-13.html)
- [MySQL Security Guidelines](https://dev.mysql.com/doc/refman/8.4/en/security-guidelines.html)
- [MySQL TLS 配置](https://dev.mysql.com/doc/refman/8.4/en/using-encrypted-connections.html)
- [Apache HTTP Server Security Tips](https://httpd.apache.org/docs/current/en/misc/security_tips.html)
- [Docker Compose Secrets](https://docs.docker.com/compose/how-tos/use-secrets/)
