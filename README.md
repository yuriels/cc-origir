# ORIGIR · CC（cc-origir）

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#环境要求)
[![SQLite](https://img.shields.io/badge/Database-SQLite-003B57?logo=sqlite&logoColor=white)](#技术栈)
[![No Build Step](https://img.shields.io/badge/build-none-2ea44f)](#技术栈)
[![Version](https://img.shields.io/badge/version-1.5.0-2ea44f)](#)

一个可自托管的 **GitHub Releases 更新中继站**：同步多个 GitHub 仓库的 Releases、更新说明与附件到本地镜像，逐个校验文件大小与 SHA-256，再对外提供国内可访问的版本检测 API、GitHub Releases 兼容接口、下载镜像与校验文件。

- 纯 PHP 8.2+ 与 SQLite，**零 Composer / Node 依赖，无需构建**
- 自带公开首页、API 文档与控制台，支持深色 / 浅色主题与移动端
- 不预置任何第三方站点地址或镜像域名，部署后填写你自己的站点地址即可使用

> 本项目为通用更新中继服务，不内置任何具体站点的域名或凭据。部署后的站点地址、GitHub Token 与管理员账号均由搭建者自行配置。

## 目录

- [功能特性](#功能特性)
- [技术栈](#技术栈)
- [环境要求](#环境要求)
- [快速开始](#快速开始)
  - [上传与目录权限](#上传与目录权限)
  - [Web 服务器配置](#web-服务器配置)
  - [安装向导](#安装向导)
  - [添加项目与同步](#添加项目与同步)
  - [配置定时同步](#配置定时同步)
- [GitHub Token 与限流](#github-token-与限流)
- [控制台说明](#控制台说明)
- [API 文档](#api-文档)
  - [规范化 API](#规范化-api)
  - [GitHub Releases 兼容端点](#github-releases-兼容端点)
  - [下载与校验](#下载与校验)
  - [响应与错误约定](#响应与错误约定)
- [客户端接入建议](#客户端接入建议)
- [安全说明](#安全说明)
- [备份与迁移](#备份与迁移)
- [本地开发](#本地开发)
- [目录结构](#目录结构)
- [版本边界与路线图](#版本边界与路线图)
- [参与贡献](#参与贡献)
- [许可证](#许可证)
- [第三方资源](#第三方资源)

## 功能特性

### 同步与校验

- 从 GitHub Releases 同步多个仓库的版本、更新说明、标签与附件到本地镜像。
- 支持 Releases 官方资产与源码 zip；Release 没有附件时可回退镜像 GitHub 自动生成的源码 zip。
- 每个附件下载后校验文件大小，并对照 GitHub 提供的 `digest`（SHA-256）与本地重新计算的哈希；未通过校验的文件不会标记为可下载。
- 使用 ETag 条件请求与 `304 Not Modified`，减少 GitHub API 额度消耗与重复下载。
- 支持同步全部项目、单个项目、定时同步、以及仅校验本地镜像文件的 CLI 命令。
- **手动上传更新包**：管理员可在项目详情页上传 ZIP 压缩包到指定版本，支持拖拽上传；保存前自动检查 ZIP 结构、计算并记录 SHA-256，可选填写预期 SHA-256 进行比对，失败时不会写入。
- **安装包分类**：每个项目可自定义分类（如 Windows / macOS / Linux、客户端 / 插件 / 资源包），安装包可指定或修改分类；公开页、更新站与 API 均返回并用分类展示/筛选。
- **更新站与本站更新源服务**：站点提供公开的 `/station` 更新站页面，按项目与分类展示最新安装包；`/api/v1/station` 与 `/api/v1/station/projects/{slug}` 提供更新站清单与项目详情，供其他 ORIGIR · CC 站点作为更新源接入。后台“本站更新源”可开启/关闭更新源服务、设置显示名称与描述、配置访问令牌（`Authorization: Bearer`），并查看接入地址。
- **更新源（站间联邦）**：后台可添加其他 ORIGIR · CC 更新站作为上游，浏览其公开项目并“导入并同步”；同步时下载安装包并核对大小与 SHA-256，分类映射到本地项目分类，支持随“同步全部”/定时同步一起更新。
- **外部项目（为其他项目提供更新源）**：不绑定 GitHub 的“外部项目”可通过后台“本站更新源”创建，安装包可手动上传，也可配置通用 JSON 在线检测清单自动发现新版本并下载到本地镜像（核对大小与 SHA-256）；外部项目与 GitHub 项目一样出现在公开页、`/station`、更新站清单与 `/api/v1/projects/...` 等接口，可供任意项目接入。
- **后台定时同步**：在系统设置中开启并设置间隔后，站点在有页面访问时自动执行到期同步；也可在 crontab 中用 `php bin/sync.php --due` 触发，CLI 与后台共用同一套开关和间隔。
- **系统在线更新与手动上传更新**：后台“系统更新”检查 cc-origir 自身新版本，下载更新包并核对大小与 SHA-256 后，备份程序文件并在线替换，保留 `config/` 与 `storage/`，写入异常时尝试回滚；也可拖拽上传 ZIP 发布包手动完成同样的校验、备份与替换流程。

### 对外服务

- **规范化 API**：项目列表、项目详情、最新版本、版本列表、指定 Tag 版本与健康检查。
- **GitHub Releases 兼容 API**：`/repos/{owner}/{repo}/releases/latest` 与 `/repos/{owner}/{repo}/releases`，字段与 GitHub 对齐，便于现有更新器直接切换 API 基址。
- **下载镜像**：支持 `GET` / `HEAD`、单段 `Range` 断点续传、ETag / `If-None-Match`、CORS 与强缓存响应头。
- **校验文件**：每个已校验资产提供 `.sha256` 文本文件与 `X-Checksum-Sha256` 响应头，可直接交给 `sha256sum -c`。
- **公开页面**：首页发布索引、项目详情页、完整 API 文档页；响应式布局，支持深浅色主题。

### 控制台

- 单管理员登录，登录失败限流、CSRF 校验、会话 Cookie 安全属性与严格 CSP。
- 项目管理：添加、编辑、启用/停用、手动同步、重新校验、手动上传更新包、删除项目。
- 同步全部 / 校验全部、同步日志、系统设置（站点信息、GitHub Token、版本数上限、单文件大小上限、定时同步开关与间隔）。
- 安装向导自动检测环境、写入配置、建库并锁定安装入口。

## 技术栈

| 类别 | 选型 |
|---|---|
| 语言 | PHP 8.2+（`declare(strict_types=1)`，原生路由与服务端渲染） |
| 数据库 | SQLite（PDO） |
| HTTP 客户端 | PHP cURL（推荐）或 `allow_url_fopen` 流式请求 |
| 前端 | 原生 HTML / CSS / JavaScript，无构建步骤、无外部 CDN |
| 依赖管理 | 无 Composer / npm 依赖 |
| 运行方式 | PHP-FPM / Apache mod_php / PHP 内置开发服务器 |

## 环境要求

| 项目 | 要求 |
|---|---|
| PHP | 8.2 或更高（推荐 8.3 / 8.4） |
| 必需扩展 | `pdo_sqlite`；HTTP 访问需要 `curl`（推荐）或开启 `allow_url_fopen` |
| 推荐扩展 | `mbstring`、`openssl` |
| Web 服务器 | Nginx 或 Apache（需 `mod_rewrite` 与 `.htaccess` 支持） |
| 数据库 | 无需单独安装，使用 SQLite |
| 磁盘空间 | 按要镜像的 Release 附件总大小预留；建议额外保留 2 倍空间用于临时下载与替换 |

网络要求：

- 同步时需要访问 `api.github.com`（Release 元数据）以及 GitHub 资产下载域名（`github.com`、`objects.githubusercontent.com`、`release-assets.githubusercontent.com`、`codeload.github.com` 等）。
- 公开访问者需要能访问你部署的站点域名；下载流量由你的站点直接提供。

## 快速开始

### 上传与目录权限

1. 下载或克隆本项目到服务器目录，例如 `/var/www/cc-origir`。
2. **把站点根目录指向 `public/`**，不要指向项目根目录。
3. 给 PHP 运行用户授予 `config/` 与 `storage/` 的写权限：

```bash
# 以 Debian / Ubuntu 的 www-data 为例，按实际 PHP 运行用户调整
sudo chown -R www-data:www-data config storage
sudo chmod -R 775 config storage
```

安装会生成 `config/config.php`（建议权限 `0640`）、`config/install.lock`、`storage/cc.sqlite`，镜像文件保存在 `storage/mirrors/`。

### Web 服务器配置

#### Nginx

```nginx
server {
    listen 443 ssl http2;
    server_name cc.example.com;

    root /var/www/cc-origir/public;
    index index.php;

    # 证书配置略
    # ssl_certificate     /path/to/fullchain.pem;
    # ssl_certificate_key /path/to/privkey.pem;

    client_max_body_size 8m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock; # 按实际 PHP-FPM 地址修改
    }

    # 静态资源缓存
    location ~* \.(css|js|woff2|svg)$ {
        expires 7d;
        access_log off;
        try_files $uri =404;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

`config/`、`storage/` 与 `app/` 均不在 `root` 下，不会被 Web 服务器直接访问。

#### Apache

- 将 `DocumentRoot` 指向 `public/`。
- 启用 `mod_rewrite`，并允许 `.htaccess`（`AllowOverride All`，或至少允许 `FileInfo` 与 `Limit`）。
- `public/.htaccess` 提供简洁链接重写；`storage/` 安装时会生成 `.htaccess` 拒绝直接访问。

#### 兼容链接

不想配置 URL 重写时，可在安装完成后将 `config/config.php` 中的 `pretty_urls` 改为 `false`，系统会自动回退到 `index.php?r=...` 形式；API 与下载链接会带查询参数，建议生产环境保持伪静态开启。

### 安装向导

浏览器访问 `https://你的域名/setup`：

1. 确认环境检查全部通过。
2. 填写站点名称、站点地址（例如 `https://cc.example.com`）、站点描述、管理员用户名与密码（至少 10 位）。
3. 完成后自动登录控制台；安装入口随即锁定。

### 添加项目与同步

进入控制台后：

1. 在“添加 GitHub 仓库”填写 `owner/repo` 或完整 GitHub 仓库链接，可按需设置 URL Slug、显示名称、描述、项目主页。
2. 根据项目需要选择是否包含预发布版本、是否在 Release 无附件时回退镜像源码 zip。
3. 点击“立即同步”，等待同步与校验完成。

默认行为：

- 每个项目同步最近 10 个版本（可在系统设置中调整 1–30）。
- 单个附件默认上限 256 MB（可在系统设置中调整 1–2048 MB）。
- 同步后可在项目页点击“校验文件”，重新计算全部本地镜像的 SHA-256 与大小。
- 仅项目启用、版本非草稿且资产 `verified=1` 时，公开页面、API 与下载入口才对外提供内容。

### 手动上传更新包

在 **控制台 → 项目详情 → 手动上传更新包** 中：

1. 填写版本标签（如 `v1.2.0`）：标签已存在时向该版本追加文件，不存在时自动新建版本记录；版本名称与更新说明仅在新建版本时使用。
2. 选择 `.zip` 压缩包，可按需填写预期 SHA-256。
3. 提交后服务端会自动检查：上传大小不超过站点“单文件大小上限”及 PHP `upload_max_filesize` / `post_max_size`、扩展名为 `.zip`、ZIP 文件头与压缩包结构完整（需要 `zip` 扩展；缺失时仅检查文件头）、计算 SHA-256；如果填写了预期 SHA-256，两者不一致会拒绝保存。
4. 通过后保存到 `storage/mirrors/{slug}/{tag}/{filename}` 并立即可下载。同一版本下同名文件会被替换，且下次从 GitHub 同步时可能被上游同名资产覆盖。

### 配置定时同步

推荐直接在 **控制台 → 系统设置 → 定时同步** 中开启自动定时同步并设置间隔（1–1440 分钟，默认 15）。开启后，站点在有页面访问时检查是否到期，并在页面响应返回后于后台执行一次全部项目的同步；执行记录会显示在设置页。

也可以在服务器 crontab（或面板计划任务）中运行 CLI 脚本，`--due` 会遵循后台的开关与间隔：

```bash
*/15 * * * * /usr/bin/php /var/www/cc-origir/bin/sync.php --due >> /var/www/cc-origir/storage/logs/cron.log 2>&1
```

完整 CLI 用法：

```bash
php bin/sync.php            # 立即同步全部启用项目
php bin/sync.php my-project # 只同步指定 slug
php bin/sync.php --verify   # 仅校验本地镜像文件
php bin/sync.php --verify my-project
php bin/sync.php --due      # 按后台定时设置执行，未开启或未到期则跳过
```

退出码：`0` 正常，`1` 用法错误或尚未安装，`2` 同步或校验出现异常。

## GitHub Token 与限流

匿名请求 GitHub API 每小时只有 60 次。正式使用建议在 **控制台 → 系统设置 → GitHub Token** 填写只读 Token：

- 经典 Token：勾选 `public_repo`（或按需选择更小权限）。
- Fine-grained Token：对目标仓库授予 `Contents: Read-only` 与 `Metadata: Read-only`。

Token 仅保存在本地 SQLite 数据库中，不会输出到页面、公开 API 或同步日志。同步使用 ETag 条件请求；未变化时 GitHub 返回 `304` 并跳过下载，可显著降低额度消耗。仓库或附件较多时，建议使用 Token 并适当延长同步周期。

## 控制台说明

控制台入口为 `/admin`，安装后使用管理员账号登录；登录失败限流为每 IP 15 分钟 8 次。

- **概览**：项目与版本统计、全部项目列表、添加仓库、同步全部、校验全部、最近同步日志。
- **项目详情**：编辑显示名称、描述、项目主页、启用状态、预发布版本开关、源码回退开关；管理项目内安装包分类；手动同步、校验该项目、手动/拖拽上传更新包（可指定分类）、查看版本与资产列表并调整每个安装包的分类。
- **更新源**：添加其他 ORIGIR · CC 更新站，查看上游公开项目与分类，导入并同步项目与安装包，查看导入项目状态；可为更新源配置上游访问令牌。
- **本站更新源**：管理本站作为更新源服务，包括开启/关闭服务、显示名称与描述、访问令牌（设置或清除）以及接入信息（本站地址、清单地址、项目详情地址模板、更新站页面地址与公开统计）；可创建与查看“外部项目”，为不依赖 GitHub 的其他项目提供更新源（手动上传或在线检测）。
- **系统更新**：检查并一键在线更新 cc-origir 自身版本到 `yuriels/cc-origir` 的 GitHub Releases；也可拖拽上传 ZIP 发布包手动更新。
- **系统设置**：站点名称、站点地址、站点描述、GitHub Token、每个项目同步的版本数、单文件大小上限、定时同步开关与间隔。
- **同步日志**：记录每次同步、校验与手动上传的状态、版本数、资产数、下载量与耗时。

### 更新站与更新源（站间同步）

- 本站作为更新站：
  - 公开页面：`/station`（按项目与分类浏览、筛选并下载最新安装包）。
  - 更新站清单：`GET /api/v1/station`（站点信息、项目列表、最新版本与分类）。
  - 项目详情：`GET /api/v1/station/projects/{slug}`（项目、分类、最近 30 个版本及安装包的 `download_url`、`size`、`sha256`、`category`）。
- 后台 **本站更新源** 控制更新源服务（设置键 `station_enabled`、`station_name`、`station_description`、`station_token`）：
  - 开启/关闭：关闭后 `/api/v1/station` 与 `/api/v1/station/projects/{slug}` 返回 404，`/station` 页面返回 404，公开导航隐藏“更新站”入口；已同步到本站的安装包下载链接不受影响。
  - 显示名称与描述：用于更新站清单的 `data.station.name` 与 `data.station.description`，留空时使用站点名称与描述。
  - 访问令牌：设置后，更新站两个 JSON 接口要求请求头 `Authorization: Bearer <令牌>`，缺失或错误返回 401；清单中 `data.station.requires_token` 为 `true`。令牌只保护这两个 JSON 接口，不保护安装包下载链接、`/download/…` 与公开更新站页面。启用令牌后，这两个接口的响应改为 `Cache-Control: private, no-store`、`Vary: Authorization`，且不再返回 `Access-Control-Allow-Origin: *`；同一 IP 15 分钟内连续 30 次令牌错误后，错误令牌请求返回 429（持有正确令牌的请求不受影响）。
  - 令牌发送范围：消费端只对与更新源地址同源（协议、主机、端口一致）的 JSON 接口与下载请求携带令牌；重定向到其他来源或上游给出的其他域名下载地址不会携带令牌。
  - 接入信息：页面展示本站地址、清单地址、项目详情地址模板与更新站页面地址，可一键复制。
- 后台 **更新源** 添加另一个 ORIGIR · CC 站点的地址后（如对方启用了访问令牌，在添加表单或更新源详情页填写相同令牌），可浏览其更新站清单并逐个“导入并同步”。上游项目会以 `source_type=station` 保存在本地，安装包从上游下载到本地镜像并核对大小与 SHA-256；访问令牌仅随请求发送到更新源同源地址（协议、主机、端口一致）。
- 上游安装包必须提供 SHA-256 才会被下载保存；首次同步与后续更新分别按上游清单与文件哈希比对。

### 外部项目（为其他项目提供更新源）

后台 **本站更新源** 页面底部的“为其他项目提供更新源”可创建**外部项目**（`source_type=external`），用于不由 GitHub 托管或需要手动分发的软件：

- 创建时填写项目名称、URL Slug（可选）、描述、项目主页（可选）、在线检测清单地址（可选）与是否包含预发布版本；项目无需填写 GitHub 仓库。
- 创建后进入项目详情页，可像其他项目一样管理安装包分类、手动拖拽上传 ZIP 安装包（版本、更新说明、分类、预期 SHA-256），或点击“检测更新”读取在线检测清单。
- 外部项目同样出现在公开首页、项目页、`/station` 更新站页面、更新站清单（`/api/v1/station`）与 `/api/v1/projects/{slug}/latest` 等接口中，任意客户端或项目都可以按规范化 API 或 GitHub 兼容接口（`/repos/external/{slug}/releases/latest`）检测更新与下载安装包，不限于 ORIGIR · CC 站点。
- 在线检测清单（JSON）由项目在设置中的 `manifest_url` 指定，可返回单个版本对象，或用 `releases` 数组返回多个版本（也支持顶层直接为版本对象数组）：
  ```json
  {
    "version": "1.2.0",
    "tag": "v1.2.0",
    "notes": "更新说明（选填）",
    "published_at": "2026-01-01T12:00:00+08:00",
    "prerelease": false,
    "assets": [
      {
        "name": "DemoApp-1.2.0.zip",
        "url": "https://example.com/downloads/DemoApp-1.2.0.zip",
        "sha256": "64 位十六进制 SHA-256",
        "size": 123456,
        "category": "Windows",
        "content_type": "application/zip"
      }
    ]
  }
  ```
  - `tag` 与 `version` 至少填写一个：只有 `version` 时会自动生成 `v{version}` 标签；标签需以字母或数字开头，只能包含字母、数字、点、下划线、加号或连字符。
  - 每个安装包必须提供 `sha256`（也接受 `sha256:` 前缀）；`size` 选填，填写后下载文件大小必须一致；下载后核对 SHA-256，不一致或下载失败的文件不会标记为可下载。
  - `category` 选填，可按名称自动创建/归类到项目分类；未提供 `category` 的安装包会保留后台手动设置的分类。
  - 读取清单或发现新版本通过项目的“检测更新”、“同步全部”或定时同步执行；未配置清单地址的外部项目仅使用手动上传的安装包，参与同步时会被跳过并记录为“仅手动上传”。
  - 在线检测清单与安装包地址由管理员填写；请只填写可信来源，并为安装包提供准确的 SHA-256。

### 系统在线更新与手动上传更新

后台 **系统更新** 页面会检查发布仓库 `yuriels/cc-origir`（可在设置键 `system_update_repo` 中调整 `owner/repo`）的 GitHub Releases 中选择版本号最高的发布，优先选用 `cc-origir-{version}.zip` 附件。点击“立即在线更新”后：

1. 下载 ZIP 更新包，核对大小与 GitHub `digest`（SHA-256）。
2. 检查压缩包结构、路径安全性与内部 `CC_VERSION`，要求高于当前版本。
3. 将当前 `app/`、`bin/`、`dev/`、`public/`、`README.md` 备份到 `storage/backups/system-v{旧版本}-{时间}.zip`。
4. 替换程序文件；`config/` 与 `storage/` 不会被覆盖。写入异常时尝试从备份回滚。
5. 在线更新依赖发布仓库已发布带 ZIP 附件的 Release；没有可用发布包时会给出提示且不会改动文件。

无法访问 GitHub Releases 时，可在同一页面“手动上传更新包”区域拖拽或选择 `cc-origir-{version}.zip` 发布包上传。手动更新使用与在线更新相同的检查与替换流程：校验 ZIP 完整性、路径安全性、必要文件（`app/bootstrap.php`、`app/Application.php`、`public/index.php`、`bin/sync.php`）与包内 `CC_VERSION`，要求版本高于当前版本；通过后同样先备份再替换，保留 `config/` 与 `storage/`，失败时回滚并给出提示。

## API 文档

公开 API 均为只读 `GET` / `HEAD` / `OPTIONS`，无需鉴权；响应带 `Access-Control-Allow-Origin: *`。除健康检查外默认返回 `Cache-Control: public, max-age=60`。部署后的完整文档页面位于 `/docs`。

以下示例中的 `https://cc.example.com` 仅作占位，请替换为你自己的站点地址。

### 规范化 API

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/health` | 节点状态与同步统计（不缓存） |
| GET | `/api/v1/projects` | 全部启用项目与最新版本摘要 |
| GET | `/api/v1/projects/{slug}` | 项目详情（含最近 20 个版本） |
| GET | `/api/v1/projects/{slug}/latest` | 最新版本（含更新说明与资产列表） |
| GET | `/api/v1/projects/{slug}/releases?limit=1..50` | 版本列表（默认 20） |
| GET | `/api/v1/projects/{slug}/releases/{tag}` | 指定 Tag 的版本详情 |

响应包裹格式：成功为 `{"ok": true, "data": ...}`，失败为 `{"ok": false, "error": "..."}`。

`latest` 响应中的资产字段示例：

```json
{
  "name": "example-app-1.2.0.zip",
  "size": 1394301,
  "sha256": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
  "content_type": "application/zip",
  "url": "https://cc.example.com/download/example-app/v1.2.0/example-app-1.2.0.zip",
  "checksum_url": "https://cc.example.com/download/example-app/v1.2.0/example-app-1.2.0.zip.sha256",
  "github_url": "https://github.com/owner/repo/releases/download/v1.2.0/example-app-1.2.0.zip",
  "source": false,
  "verified": true
}
```

### GitHub Releases 兼容端点

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/repos/{owner}/{repo}/releases/latest` | 单个 release 对象 |
| GET | `/repos/{owner}/{repo}/releases` | 最多 30 个 release 的数组 |

返回字段与 GitHub Releases API 对齐：

- 资产 `browser_download_url` 指向本站 `/download/...` 镜像地址。
- 资产附带 `digest`（`sha256:...`）与 `mirror_verified`。
- release 附带 `mirror` 元信息（`provider`、`project`、`verified` 等）。
- 未收录的仓库或尚未同步时返回 `{"message":"Not Found"}` 与 `404`。

示例：

```json
{
  "tag_name": "v1.2.0",
  "name": "Example App 1.2.0",
  "draft": false,
  "prerelease": false,
  "published_at": "2026-01-01T04:00:00Z",
  "assets": [
    {
      "name": "example-app-1.2.0.zip",
      "size": 1394301,
      "digest": "sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
      "browser_download_url": "https://cc.example.com/download/example-app/v1.2.0/example-app-1.2.0.zip",
      "mirror_verified": true
    }
  ],
  "mirror": {
    "provider": "origir-cc",
    "project": "example-app",
    "verified": true
  }
}
```

### 下载与校验

```text
GET /download/{slug}/{tag}/{filename}          # 镜像文件，支持 Range / HEAD / ETag
GET /download/{slug}/{tag}/{filename}.sha256   # 校验文件：<sha256>  <filename>\n
```

- 仅项目启用、版本非草稿且资产 `verified=1` 时可下载。
- 响应头：`X-Checksum-Sha256`、`ETag: "<sha256>"`、`Accept-Ranges: bytes`。
- 支持单段 `Range: bytes=start-end`（`206` / `416`）、`If-None-Match`（`304`）与 `HEAD` 预检。
- 同一 Tag 下的文件名视为不可变内容，返回 `Cache-Control: public, max-age=31536000, immutable`。
- 校验文件可直接交给 `sha256sum -c`：

```bash
curl -fSLO https://cc.example.com/download/example-app/v1.2.0/example-app-1.2.0.zip
curl -fSLO https://cc.example.com/download/example-app/v1.2.0/example-app-1.2.0.zip.sha256
sha256sum -c example-app-1.2.0.zip.sha256
```

### 响应与错误约定

| 状态码 | 场景 | 响应 |
|---|---|---|
| `200` | 请求成功 | 正常数据 |
| `304` | `If-None-Match` 命中 | 无响应体 |
| `404` | 项目未启用、版本/资产不存在或尚未同步 | `{"ok":false,"error":"…"}` 或 GitHub 风格 `{"message":"Not Found"}` |
| `405` | 使用了除 GET / HEAD / OPTIONS 以外的方法 | `{"ok":false,"error":"…"}` |
| `416` | Range 越界 | 无响应体 / 错误说明 |
| `500` | 服务器内部错误 | `{"ok":false,"error":"…"}` |
| `503` | 站点尚未完成安装 | `{"ok":false,"error":"…"}` |

## 客户端接入建议

自建本服务后，站点更新器（例如 Pixora 的“更新源设置”）可接入「GitHub 主源 + 你自己的中继站」双源检测：

1. 并行或顺序请求 GitHub `/repos/{owner}/{repo}/releases/latest` 与你的中继站同路径（或规范化 `/api/v1/projects/{slug}/latest`）。
2. 两端结果按语义化版本取高者；GitHub 超时/不可达时直接采用中继站结果。
3. 下载优先走你的中继站镜像（`browser_download_url` / `url`）。
4. 下载完成后用 `sha256` / `digest` / `X-Checksum-Sha256` 强制校验，失败则丢弃并回退另一源。

示例：

```js
const sources = [
  'https://api.github.com/repos/OWNER/REPO/releases/latest',
  'https://cc.example.com/repos/OWNER/REPO/releases/latest',
];

const results = await Promise.allSettled(sources.map(fetchJson));
const releases = results.filter(r => r.status === 'fulfilled').map(r => readRelease(r.value));
if (releases.length === 0) throw new Error('所有更新源均不可用');

const target = releases.sort(bySemverDesc)[0];
const asset = pickAsset(target, 'example-app.zip');
const expected = asset.sha256 ?? asset.digest?.replace('sha256:', '');
if (expected && sha256(file) !== expected) throw new Error('校验失败');
```

PHP 更新器也可以只把 GitHub API 基址替换为你的中继站地址，保持 `/repos/{owner}/{repo}/releases/latest` 路径不变即可复用原有解析逻辑；下载时优先使用兼容端点返回的 `browser_download_url`，并以 `digest`、`sha256` 或响应头 `X-Checksum-Sha256` 校验完整性。

> 请只填写你自行部署并信任的中继站地址；中继站属于更新信任链的一环，不应依赖不可信的第三方公共镜像。

## 安全说明

- **管理后台**：仅单管理员账号；登录失败限流（每 IP 15 分钟 8 次）；所有写操作校验 CSRF Token。
- **会话安全**：会话 Cookie 设置 `HttpOnly`、`SameSite=Lax`，HTTPS 下自动启用 `Secure`。
- **响应头**：严格 CSP（仅同源脚本与 nonce 内联脚本）、`X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy` 与 `Permissions-Policy`；输出统一转义。
- **下载路径安全**：文件名、Tag 与 Slug 均做安全化处理；下载路径经 `realpath` 校验且必须位于 `storage/mirrors/` 下。
- **敏感目录隔离**：`config/` 与 `storage/` 不在 Web 根目录内；安装时在 `storage/` 生成拒绝访问的 `.htaccess`。
- **凭据保护**：GitHub Token 仅保存在本地 SQLite，不写入日志或前端；`config/config.php` 含 `app_key`，请设置合适权限并妥善保管备份。
- **完整性校验**：对外发布前校验文件大小与 SHA-256（对照 GitHub `digest`）；校验失败的资产不可下载。
- **部署建议**：全站启用 HTTPS，使用强管理员密码，定期备份 `storage/cc.sqlite` 与 `config/config.php`；镜像文件可按需重新同步。
- **漏洞报告**：如发现安全问题，请通过 GitHub 仓库的 Security Advisories 私密报告，或在不公开利用细节的前提下联系维护者；修复发布前请勿公开披露。

## 备份与迁移

需要备份的核心内容：

| 路径 | 说明 |
|---|---|
| `storage/cc.sqlite` | 设置、项目、版本、资产记录、同步日志 |
| `config/config.php` | 站点与安装配置（`app_key` 等） |
| `storage/mirrors/` | 已校验的镜像文件 |
| `config/install.lock` | 安装锁（迁移时一并保留，避免重复进入安装） |

迁移到新服务器时整体复制以上内容，将站点根目录重新指向 `public/`，并更新站点地址：

- 如果只迁移 SQLite 数据库，可在新站重新同步以重建镜像文件。
- 迁移后请检查 `config/config.php` 中的 `base_path` 与 `pretty_urls` 是否与新部署方式一致。
- 备份归档与数据库包含 GitHub Token、`app_key` 等敏感信息，请勿公开分享。

## 本地开发

```bash
php -S 127.0.0.1:8177 dev/router.php
```

访问 `http://127.0.0.1:8177/setup` 完成本地安装。`dev/router.php` 会把 `public/` 下的静态文件交给内置服务器，其余请求转给 `public/index.php`。

本地测试时可使用 Mock GitHub API；在安装完成后于 `config/config.php` 中添加：

```php
'github_api_base' => 'http://127.0.0.1:PORT',
'github_extra_hosts' => ['127.0.0.1'],
```

> 以上配置仅用于本地测试。生产环境不要设置，避免将更新源指向非 GitHub 地址。

### 配置说明

`config/config.php` 由安装向导生成，主要配置项：

| 配置项 | 说明 |
|---|---|
| `app_key` | 应用密钥 |
| `debug` | 调试模式，生产环境保持 `false` |
| `timezone` | 站点时区，默认 `Asia/Shanghai` |
| `base_path` | 子目录部署时的路径前缀，根目录部署留空 |
| `pretty_urls` | 是否启用简洁链接；`false` 时回退到 `index.php?r=...` |
| `db_path` | SQLite 数据库路径，默认 `storage/cc.sqlite` |
| `github_api_base` | 仅本地测试用的 Mock GitHub API 基址 |
| `github_extra_hosts` | 仅本地测试用的额外 API 主机白名单 |

### 部署在子目录

可以将本服务部署在子目录（例如 `https://example.com/cc`）：把该路径映射到项目的 `public/` 目录，在安装向导或系统设置中填写完整站点地址（例如 `https://example.com/cc`）。如使用 Nginx `alias`，请同时按需调整 PHP 路由与 `base_path`。

## 目录结构

```text
cc-origir/
├─ app/                       # 应用代码（命名空间 Origir\CC）
│  ├─ Controllers/            # 公开页、API、下载、安装、认证、后台控制器
│  ├─ views/                  # 服务端渲染模板
│  ├─ bootstrap.php           # 常量、autoload、helper
│  ├─ helpers.php             # 通用函数
│  ├─ Schema.php              # SQLite 表结构
│  ├─ GitHubClient.php        # GitHub API 请求与流式下载
│  ├─ SyncService.php         # 同步、校验、统计
│  ├─ Installer.php           # 安装落盘逻辑
│  └─ Application.php         # 路由与请求分发
├─ bin/sync.php               # CLI 同步 / 校验脚本（cron 可用）
├─ config/                    # 安装后生成 config.php 与 install.lock（需可写）
├─ public/                    # Web 根目录（请把站点根指向这里）
│  ├─ index.php               # 唯一入口
│  ├─ .htaccess               # Apache 重写规则
│  └─ assets/                 # 本地 CSS / JS / 字体 / favicon
├─ storage/                   # SQLite、镜像文件、日志、临时目录（需可写）
│  ├─ cc.sqlite
│  ├─ mirrors/{slug}/{tag}/{filename}
│  ├─ logs/
│  └─ tmp/
├─ dev/router.php             # 本地 PHP 内置服务器路由
├─ .gitignore
└─ README.md
```

## 版本边界与路线图

- 单管理员 + 单节点 SQLite；暂不支持多管理员分级权限、多节点同步或分布式存储。
- 上游来源为 GitHub Releases 与其他 ORIGIR · CC 更新站；暂不支持 GitLab、Gitee 等其他上游。
- 公开页与 API 只读，不提供前台用户上传、评论或用户系统；仅管理员可在控制台手动上传更新包。
- 不提供对象存储 / 外部 CDN 自动刷新；镜像文件保存在本地磁盘。
- 同步与校验为同步执行，超大附件或大量项目建议使用 CLI / 定时任务，并预留足够磁盘与 PHP 执行时间。
- 后台定时同步为访问触发式（类似 WP-Cron），不是常驻定时守护进程；访问量很低时请配合系统 crontab 运行 `php bin/sync.php --due`。

## 参与贡献

欢迎通过 Issue 反馈问题、提出建议，或提交 Pull Request：

1. 先搜索已有 Issue，避免重复；反馈问题时请说明 PHP 版本、Web 服务器、部署方式、复现步骤与报错信息。
2. 提交代码前请在本地完成安装、添加项目、同步、校验、下载与 API 回归验证。
3. 遵循项目现有风格：PHP 8.2+、`declare(strict_types=1)`、原生依赖、无构建步骤，不引入不必要的外部依赖。
4. 不要提交 `config/config.php`、`config/install.lock`、`storage/` 下的数据库/镜像/日志、任何 Token 或私钥，也不要在代码、文档或示例中写入个人域名、私有地址或真实账号信息。
5. 涉及界面或 API 变更时，请同步更新 `README.md` 与站内 `/docs` 文档。

## 许可证

本仓库目前尚未包含 `LICENSE` 文件。在仓库所有者补充开源许可证之前，内容默认保留所有权利；如果计划作为标准开源项目接受外部贡献与再分发，建议先添加合适的许可证文件（例如 MIT 或 Apache-2.0）。

## 第三方资源

- `public/assets/fonts/space-grotesk-var-latin.woff2`：Space Grotesk，SIL Open Font License 1.1。
- `public/assets/fonts/jetbrains-mono-var-latin.woff2`：JetBrains Mono，SIL Open Font License 1.1。
- 图标与界面样式为项目内联 / 本地资源，不依赖外部 CDN 或第三方图标服务。
