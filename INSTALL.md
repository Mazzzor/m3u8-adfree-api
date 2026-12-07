# 安装指南

本文档对应 **v1.0** 一键安装包。源码与后续更新见
[GitHub 仓库](https://github.com/Mazzzor/m3u8-adfree-api)。

---

## 1. 下载

| 方式 | 地址 |
|---|---|
| 一键安装包（推荐） | [m3u8-adfree-api-v1.0-install.zip](https://github.com/Mazzzor/m3u8-adfree-api/releases/download/v1.0.0/m3u8-adfree-api-v1.0-install.zip) |
| 源码仓库 | https://github.com/Mazzzor/m3u8-adfree-api |

下载后**先校验完整性**：

```bash
sha256sum m3u8-adfree-api-v1.0-install.zip
# 期望输出：
# 6734bd05d5f0228248e6ab871a104fde8d776a8622243616203cf20f2d5c0e8f  m3u8-adfree-api-v1.0-install.zip
```

Windows 可用 `certutil -hashfile m3u8-adfree-api-v1.0-install.zip SHA256`。

压缩包解压后是单个顶层目录 `m3u8api/`，里面是全部程序文件与 `INSTALL.txt`。

---

## 2. 环境要求

| 项目 | 要求 |
|---|---|
| PHP | **7.4+**（线上实测 8.2.31） |
| 扩展 | `curl` 必需；`pdo` + `pdo_sqlite` 或 `pdo_mysql` 用于数据库（可选） |
| Web 服务器 | nginx / Apache 均可， nginx 保护规则见第 4 步 |
| 目录写权限 | PHP 运行用户（`www` / `nginx`）需对站点目录可写 |
| 数据库 | 可选。默认 SQLite 零配置；也可填自己的 MySQL |

程序是纯 PHP + curl，无 Composer 依赖、无框架。

---

## 3. 上传与目录权限

1. 解压压缩包，把整个 `m3u8api/` 目录上传到站点根目录，例如：

   ```
   /www/wwwroot/your-domain/m3u8api/
   ```

2. 最终应能通过 `http://你的域名/m3u8api/` 访问。

3. 把 `m3u8api/` 的属主改成 PHP 运行用户（向导要在此创建
   `m3u8api-data/` 与 `DADCache/` 并写配置）：

   ```bash
   chown -R www:www /www/wwwroot/your-domain/m3u8api
   chmod -R 755 /www/wwwroot/your-domain/m3u8api
   ```

   若用宝塔面板，在「文件」里把目录权限设为 `www` 属主、755 即可。

4. 需要更强的隔离时，可复制 `config.local.php.example` 为
   `config.local.php`，把 `data_dir` 指到**站点根目录之外**（例如
   `/www/m3u8api-data`），并确保 `open_basedir` 放行该路径。

---

## 4. nginx 保护（强烈建议）

把压缩包内 `nginx.conf.example` 的 location 规则加进站点配置并重载：

```nginx
location ~* /\.cache(/|$) { return 404; }
location ~* \.(log|sql|sqlite|db|bak|old|swp)$ { return 404; }
location ~* /(config\.local\.php|admin/secrets\.php|admin/db\.config\.php)$ { return 404; }
autoindex off;
```

**不加的后果**：含密码的 PHP 文件因代码里的常量保护仍返回 404，
但 `logs/*.log`、`learned.json` 等纯数据文件会暴露在 Web 上。
Apache 用户可用对应的 `.htaccess` 规则实现同样效果。

---

## 5. 安装向导

浏览器打开：

```
http://你的域名/m3u8api/admin/install.php
```

四步走完：

| 步骤 | 内容 |
|---|---|
| 1 环境自检 | 检查 curl、目录可写、PHP 版本等；异常项按提示修好再继续 |
| 2 数据库 | 推荐 SQLite（零配置）；也可填 MySQL 主机/端口/库名/账号/密码，向导先测连接再建表 |
| 3 管理员账号 | 设置后台用户名与密码（密码用 `password_hash` 存储） |
| 4 完成 | 写入 `install.lock`，此后不再显示全新向导 |

向导会把账号写入 `<data_dir>/.cache/secrets.php`，数据库配置写入
`<data_dir>/.cache/db.config.php`，两者均受常量保护且被 nginx 规则挡住。
安装完成后如需重装，删除 `install.lock` 即可，或用仓库里的
`deploy/reset_install.py` 一次清空（新旧路径都清）。

---

## 6. 使用

```text
API   http://你的域名/m3u8api/index.php?url=<源m3u8地址>
后台  http://你的域名/m3u8api/admin/login.php
```

API 返回 JSON，包含去广告后的本站缓存播放地址、处理引擎、命中来源等信息。
后台可看总览、环境自检、缓存管理、在线解析测试、支持站点清单与访问日志。

---

## 7. 支持的平台（影视资源站）

已收录 **34 家**影视资源站，其中 16 家已拿真实 m3u8 样本实测通过。
识别**不依赖写死的域名**——资源站 CDN 域名频繁更换，系统靠 m3u8 结构嗅探
（`sniff_source`）+ 学习表自动识别，新域名通常也能正确处理。完整清单见
README 的「支持的平台」章节与 `sites.php`。

---

## 8. 安全须知

- 分享包里**不要带上**运行期生成的 `db.config.php`、`secrets.php`、
  `install.lock`、`m3u8.db*` —— 这些是每台服务器各自生成的，
  带上会泄露密码或覆盖别人的账号。
- 安装包本身不含任何敏感文件，可安全分发。
- 若怀疑数据泄露，第一时间改后台密码与数据库密码。

---

## 9. 常见问题

**Q：自检显示"配置目录不可写"？**
A：把站点目录属主改成 PHP 运行用户（`www` / `nginx`），或按第 3 步把
`data_dir` 指到可写目录。线上 `admin/` 常见属主是 root、PHP 不可写，
所以配置统一写到 `<data_dir>/.cache/`，不写 `admin/`。

**Q：访问 API 返回 404 / 空结果？**
A：先看后台「在线测试」能否解析；再确认 `curl` 扩展开启、源站地址未失效、
缓存目录可写。资源站域名常换，靠结构嗅探自动识别，无需手动改规则。

**Q：数据库是必需的吗？**
A：不是。API 主链路完全不碰数据库；数据库只用于账号与访问日志，
且都有文件回退。不装数据库也能正常用 API。

**Q：如何升级？**
A：备份 `<data_dir>/.cache/`（账号与数据库配置），覆盖程序文件，
保留 `data_dir` 与 `DADCache` 即可。
