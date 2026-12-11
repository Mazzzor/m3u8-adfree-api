# m3u8 去广告 API

把资源站的 m3u8 播放列表抓下来、删掉广告分片、缓存成本站地址，返回 JSON。
纯 PHP + curl，无框架；数据库（SQLite/MySQL）为可选增强，非必需。

---

## 下载与安装

| 方式 | 地址 |
|---|---|
| 一键安装包（推荐） | [v1.2 install.zip](https://github.com/Mazzzor/m3u8-adfree-api/releases/download/v1.2.0/m3u8-adfree-api-v1.2-install.zip) |
| 源码仓库 | https://github.com/Mazzzor/m3u8-adfree-api |

安装包 SHA256：`da1a54925528f0feea910ad4265de0534abbf641b9c53a32e2bfbeda95b3d39f`

> v1.2.0（2026-12-11）新增奶香资源加密分界判据；v1.1.0（西瓜资源 Xg 规则）与 v1.0.0 仍可下载。

三步走：解压后把 `m3u8api/` 整个目录上传到站点根 → 目录属主设为 PHP 运行用户（`www` / `nginx`）
→ 浏览器打开 `http://你的域名/m3u8api/admin/install.php` 走四步向导
（环境自检 → 数据库 → 管理员账号 → 完成）。

环境要求：PHP **7.4+**、需 `curl` 扩展；数据库可选（默认 SQLite，零配置）。

**完整安装步骤、nginx 保护规则、安全须知与常见问题见 [INSTALL.md](INSTALL.md)。**

---

## 支持的平台（影视资源站）

已收录 **36 家**影视资源站。识别**不依赖写死的域名**——资源站 CDN 域名频繁更换，
系统靠 m3u8 结构嗅探（`sniff_source`）+ 学习表自动识别，故新域名通常也能正确处理。

| 状态 | 含义 |
|---|---|
| ✅ 实测通过 | 已拿到真实 m3u8 并完成去广告校验 |
| ⏱ 链接时效 | 采集接口可用，样本链接有时效 |
| ⏳ 待复核 | 本轮未取到样本，拿到真实播放地址后靠嗅探自动识别 |

### ✅ 实测通过（18 家）

| 资源站 | 官网 | 分片 | 备注 |
|---|---|---|---|
| 量子资源 | lzizy.net | ts | 多线路 |
| 暴风资源 | bfzy.tv | ts | |
| 索尼资源 | suonizy.net | jpeg | 分片为 .jpeg 伪装后缀，已加白名单 |
| 光速资源 | guangsuzy.com | ts | |
| 金鹰资源 | jinyingzy.com | ts | |
| 天涯资源 | tyyszy.com | ts | |
| 猫眼资源 | maoyanzy.com | ts | |
| 樱花资源 | m3u8.apiyhzy.com | ts | |
| 魔都资源 | moduzy.vip | ts | |
| 360 资源 | 360zy.vip | ts | |
| OK 资源 | okzyw.cc | ts | |
| 闪电资源 | shandianzy.com | ts | |
| 牛牛资源 | niuniuzy.cc | ts | 异目录广告段已删净 |
| 百度云资源 | bdzy.tv | jpeg | 无广告整齐流，零删除 |
| 鸭鸭资源 | yayazy.com | ts | 异目录广告段已删净 |
| 最大资源 | zuidazy.co | ts | 异目录广告段已删净 |
| 西瓜资源 | xgplay13.com | ts | 正片为大量 5 片/20 秒小段，专用 Xg 规则精准删连续短段广告 |
| 奶香资源 | aim3u8.vip | ts | 正片 AES-128 加密、广告段明文异目录短段，加密分界判据精准删除 |

> 2026-12-04 复核新增 4 家（牛牛/百度云/鸭鸭/最大），均取到真实 m3u8 并跑引擎验证：
> 前 3 家命中异目录广告判据、广告段删净；百度云为单目录 .jpeg 无广告流、零删除。
>
> 2026-12-11 新增西瓜资源（xgplay13.com）：正片被切成大量 5 片/20 秒的 DISCONTINUITY 小段，
> 通用判据会误删 209/359 片；专用 `XgTXT` 只删连续短段合并的广告（实测 359 → 354，
> 广告片 149–153 全删、354 片正片零丢失）。引擎对外仍统一显示为「统一引擎」。
>
> 同日新增奶香资源（aim3u8.vip）：正片整段 AES-128 加密、广告段却是 `METHOD=NONE` 明文且来自
> 另一目录、只有 4 片 / 14~15 秒。全站通用判据 `plain_key_ad` 以「加密分界 + 异目录短段」识别，
> 并覆盖此前被漏掉的片头第一段（实测 40 → 32，广告 8 片全删、正片零丢失）。

### ⏱ 链接时效（2 家）

| 资源站 | 官网 | 备注 |
|---|---|---|
| U酷资源 | ukuzy.com | 历史上实测成功 |
| 无尽资源 | wujinzy.com | 历史上实测成功 |

### ⏳ 待复核（16 家）

非凡资源(ffzy5.tv)、新浪资源(xinlangzy.com)、极速资源(jisuzy.com)、茅台资源(mtzy.tv)、
豪华资源(haohuazy.com)、电影天堂(dyttzy.tv)、淘片资源(taopianzy.com)、速播资源(suboziyuan.net)、
红牛资源(hongniuzy.net)、爱坤 iKun(ikunzy.com)、如意资源(ryzy.tv)、魔爪资源(mzzy.me)、
豆瓣资源(dbzy.tv)、卧龙资源(wolongzyw.com)、旺旺短剧(wwzy.tv)、优质资源(yzzy.tv)。

> 2026-12-04 复核结果：20 家中 4 家取到样本升级为实测；其余 16 家采集接口失效
> （404 / 空列表 / 连接超时 / HTML 拦截页），非引擎问题。拿到真实播放地址后靠嗅探即可自动识别。

> 清单来源：`www.ldddh.com`「影视资源站」分类 + 公开采集接口整理，详见 `sites.php`。
> "待复核"不代表不支持——引擎靠结构嗅探工作，拿到真实播放地址即可自动处理。

---

## 1. 目录结构

```
m3u8api/
├── index.php                  API 入口（唯一对外端点）
├── config.php                 配置默认值 + 全部函数
├── config.local.php           后台生成的覆盖层（删掉即恢复默认）
├── db.php                     数据库层（PDO，sqlite/mysql；可选增强，故障不影响 API）
├── DADCache/                  去广告后的 m3u8（Web 必须可访问，播放器要读）
│   ├── all/                   统一缓存目录，文件名 = md5(源 URL)
│   │                          （旧 LZ/ Ff/ Bf/ 目录不再写入，仅兼容读取/清理）
│   └── .cache/                私有数据（nginx 已挡）
│       ├── meta/              md5 → 源 URL 映射，后台搜索用
│       ├── proxy_ip           代理池当前 IP
│       └── learned.json       嗅探学习表：host → 资源站代号
├── m3u8api-data/              运行时数据（PHP 用户可写，nginx 已挡）
│   ├── logs/access-YYYY-MM-DD.log
│   └── .cache/
│       ├── meta/              md5 → 源 URL 映射
│       ├── learned.json       嗅探学习表
│       ├── proxy_ip           代理池当前 IP
│       ├── secrets.php        后台账号散列（password_hash，DB 故障时的文件回退）
│       ├── db.config.php      数据库连接配置（安装向导生成，含密码，直连 404）
│       ├── m3u8.db            SQLite 库文件（可选）
│       └── install.lock       安装锁
└── admin/
    ├── lib.php                后台公共库（会话/鉴权/配置读写/缓存扫描/统计）
    ├── login.php  logout.php  登录 / 退出
    ├── index.php              总览（缓存规模、命中率、环境自检）
    ├── cache.php              缓存管理（搜索/删除/刷新/清理）
    ├── config.php             配置管理（全部开关）
    ├── test.php               在线解析测试（不落盘，可预览）
    ├── logs.php               访问日志 / 错误日志
    ├── api.php                接口（下载、AJAX 删除、统计 JSON）
    ├── install.php            首次使用安装向导（环境自检/数据库/账号/完成）
    └── assets/style.css
```

> 本站私有数据放 `m3u8api-data/`，是因为 `.user.ini` 设了
> `open_basedir=/www/wwwroot/your-domain/:/tmp/`，PHP 访问不到站点根以外。
>
> **安全分两层，分享到新服务器时务必看清：**
> 1. 含密码的 PHP 文件（`db.config.php` / `secrets.php` / `config.local.php`）自身有
>    `M3U8_API` 常量保护，被 Web 直连只会返回 404 —— 这一层**程序自带、不依赖 nginx**。
> 2. 纯数据文件（`logs/*.log`、`meta/*.json`、`learned.json`、`proxy_ip`）**没有内容级保护**，
>    必须在 nginx 里挡掉 `.cache/` 与 `*.log`。面板**不一定**自带这些规则，
>    请按 `nginx.conf.example` 配置；或把 `data_dir` 指到站点根之外。

---

## 2. 部署

1. 上传整个目录到站点根下，例如 `/www/wwwroot/your-domain/m3u8api/`
2. 确保 `DADCache/`、`m3u8api-data/` 可写（属主 `www`）
3. 配置覆盖层 `config.local.php`（模板见 `config.local.php.example`，缺省日志会落到 Web 可访问位置）：

```php
<?php
if (!defined('M3U8_API')) { http_response_code(404); exit; }
return [
    'data_dir'  => __DIR__ . '/m3u8api-data',
    'cache_ttl' => 600,   // 源站分片带 ?hash= 时效参数，别设太大
];
```

4. 确认 PHP 扩展：`curl` 必需，`redis` 可选（限流用）
5. 打开 `http://<域名>/m3u8api/admin/login.php` 登录后台

### 部署检查清单

| 检查项 | 命令 / 位置 |
|---|---|
| curl 可用 | 后台「总览 → 环境自检」 |
| DADCache 可写 | 同上 |
| 私有不泄露 | 直接访问 `m3u8api-data/logs/` 应 403/404 |
| API 通 | `curl "http://域名/m3u8api/index.php?url=<源>"` |

### 分享给别人 / 部署到新服务器

程序内的路径全部用 `__DIR__` 相对定位，解压到任意目录都能跑；**数据库也是通用的**：

- **SQLite（默认）**：安装向导第 2 步选 SQLite 即可，零配置，库文件自动建在 `<data_dir>/.cache/m3u8.db`。
- **MySQL**：第 2 步选 MySQL，填自己的主机/端口/库名/账号/密码，向导会先测连接再自动建表
  `admins` / `access_log`。账号密码只写在 `<data_dir>/.cache/db.config.php`，
  该文件有常量保护且**不进部署白名单**，不会随源码传播。

但别人环境必须满足两个前提，否则会出安全问题或装不上：

1. **配置 nginx**（强烈建议）：把 `nginx.conf.example` 里的 location 块加进站点配置并重载。
   不加的话，含密码的 PHP 文件因常量保护仍是 404，但 `logs/*.log`、嗅探学习表等纯数据文件会暴露。
2. **安装目录 PHP 用户可写**：向导要创建 `<data_dir>` 并写 `db.config.php` / `secrets.php` / `install.lock`；
   自检第 9-11 项若显示"异常"，先把目录属主改成 PHP 运行用户（`www` / `nginx` 等）再装。

分享包里**不要带上**运行期生成的 `db.config.php`、`secrets.php`、`install.lock`、`m3u8.db*` ——
这些是每台服务器各自生成的，带上会泄露密码或覆盖别人的账号。
需要重置时用 `py deploy/reset_install.py`（新/旧路径都清）。

---

## 3. API

```
GET /m3u8api/index.php?url=<源 m3u8 地址>
```

成功：

```json
{"code":200,"msg":"成功解析","domain":"去广告","type":"m3u8",
 "url":"http://域名/m3u8api/DADCache/all/<md5>.m3u8","ip":"1.2.3.4"}
```

> 缓存统一放在 `DADCache/all/`，不再按资源站分目录；对外只有一个引擎入口，
> 认不出资源站也照常返回播放地址，不会因为识别失败报 404。

| code | msg | 含义 |
|---|---|---|
| 200 | 成功解析 / 缓存 | 正常，`url` 可直接给播放器 |
| 400 | 请输入… / 链接格式不合法 | 参数缺失或非法 |
| 404 | 视频数据 404 错误！ | 仅代表源站 404（不再用于"无法识别资源站"） |
| 500 | 视频数据 500 错误！ | 源站不可达 |
| 201 | 请求太频繁… | 触发 Redis 限流 |

---

## 4. 资源站识别（三层）

资源站经常换域名，所以识别不能只靠域名列表。

| 层 | 机制 | 说明 |
|---|---|---|
| ① 特征码 | `sources` 里的字符串/正则 | 命中最快。支持 `re:` 前缀写正则，如 `re:fengbao\d+\.com` |
| ② 学习表 | `learned.json` | 嗅探成功过的 host 自动记住，下次直接命中 |
| ③ 结构嗅探 | `sniff_source()` | 只看 playlist 形态，不看域名 |

### 嗅探判据（按顺序，命中即返回）

| 条件 | 判定 |
|---|---|
| 有广告路径（`adjump` 等）且主目录占比 ≥50% | **Bf** |
| ≥90% 分片是纯数字序号 | **Bf** |
| 存在 4–6 分片的小段（≥2 个 DISCONTINUITY） | **Ff** |
| 主目录 ≥90% + 「共同前缀 + 连续递增数字」 | **Bf** |
| 无分段 + 主目录占比 ≥90% | **Bf** |
| 其他 / 分片 <10 | `null` → 404 |

> 拿不准就返回 null，宁可报错也不乱删。

### 分片扩展名白名单

部分资源站（实测索尼资源）用 `.jpeg/.jpg/.png` 当分片后缀，本质是 ts 数据，
用来绕过 CDN 缓存/防盗链。引擎不再只认 `.ts`，统一走 `segment_exts()` 判断
（`config.php` 顶层 `'segment_exts' => ['ts','jpeg','jpg','png']`）。
新增扩展名只扩大识别范围，原有 `.ts` 行为完全不变。

---

## 5. 去广告引擎（四道，逐级回退）

### ① 整齐簇 `tidy`（最通用，优先）

**原理**：正片天然「整齐」，广告插进来必然破坏整齐性。

**整齐的数学定义**：同一目录 + 同一命名骨架 + 编号严格 +1 递增

| 判据 | 默认阈值 | 作用 |
|---|---|---|
| 主簇占比 | ≥85% | 骨架太杂（随机 hex）不判定 |
| 编号连续率 | ≥90% | 编号跳跃说明不成序列 |
| 主簇最小编号 | ≤ max(10, 簇大小) | 防「广告多于正片」时反向误判 |
| 编号长度 | ≤12 位 | 排除时间戳编号（广告常用 20 位） |

### ② 数字序号 `numeric`

正片是 `0000000.ts` 这类纯数字文件名时，按「目录投票 + 正则」筛。
主目录没有纯数字分片时自动跳过。

### ③ 旧前缀 `legacy`（样本原版）

取第一个分片「去掉末 N 位」作前缀，之后「含该前缀且等长」的算正片。

**已加安全护栏**：前缀匹配率 <50% 时判定这套逻辑不适用，**全部保留**
（宁可漏删广告，也不乱删正片）。原版无此护栏，遇到随机 hex 命名会误删 99%。

### ④ 非凡分段 `FfTXT`

专属非凡站点，按 `#EXT-X-DISCONTINUITY` 分段，用「分片数 + 段总时长」识别广告段。
两道可单独开关，默认都开：

| 开关 | 作用 |
|---|---|
| `legacy_regex` | 样本原有 6 条固定/通用时长正则 |
| `segment` | 按段识别随机时长广告（真实站点已把时长随机化） |

---

## 6. 影视资源站覆盖清单（ldddh 导航站收录）

> 数据来源：`https://www.ldddh.com/`「影视资源站」分类 + 公开采集接口整理。
> 这些是**资源站官网名**，m3u8 播放走的是各自的 CDN 域名（频繁更换），
> 所以识别靠**结构嗅探**而非域名列表。下表「实测」列为 2026-11-16 用各站采集 API
> 取一条普通影视记录的真实 m3u8，跑 `m3u8_prepare()` 的结果。

| 资源站 | 官网 | 采集 API | 实测 |
|---|---|---|---|
| 量子资源 | lzizy.net | cj.lziapi.com/.../lzm3u8 | ✅ LZ/Bf |
| 暴风资源 | bfzy.tv | bfzyapi.com/api.php/provide/vod | ✅ Bf |
| 索尼资源 | suonizy.net | suoniapi.com/.../snm3u8 | ✅ Bf（jpeg 分片）|
| 光速资源 | guangsuzy.com | api.guangsuapi.com/.../gsm3u8 | ✅ Bf |
| 金鹰资源 | jinyingzy.com | jyzyapi.com/.../jinyingm3u8 | ✅ Bf |
| 天涯资源 | tyyszy.com | tyyszyapi.com/.../tym3u8 | ✅ Bf |
| 猫眼资源 | maoyanzy.com | api.maoyanapi.top/api.php/provide/vod | ✅ Bf |
| 樱花资源 | m3u8.apiyhzy.com | apiyhzy.com/api.php/provide/vod | ✅ Bf |
| 魔都资源 | moduzy.vip | www.mdzyapi.com/api.php/provide/vod | ✅ Ff |
| 360 资源 | 360zy.vip | 360zyzz.com/api.php/provide/vod | ✅ Ff |
| OK 资源 | okzyw.cc | api.okzyw.net/.../okm3u8 | ✅ Ff |
| 闪电资源 | shandianzy.com | sdzyapi.com/.../sdm3u8 | ✅ Ff |
| U酷资源 | ukuzy.com | api.ukuapi88.com/api.php/provide/vod | ⚠️ 链接时效 |
| 无尽资源 | wujinzy.com | api.wujinapi.me/.../wjm3u8 | ⚠️ 链接时效 |
| 非凡资源 | ffzy5.tv | cj.ffzyapi.com/api.php/provide/vod | ⚠️ 样本失效 |
| 新浪资源 | xinlangzy.com | api.xinlangapi.com/... | ⚠️ 样本失效 |
| 极速资源 | jisuzy.com | jszyapi.com/api.php/provide/vod | ⚠️ 样本失效 |
| 茅台资源 | mtzy.tv | caiji.maotaizy.cc/.../mtm3u8 | ⚠️ 样本失效 |
| 牛牛资源 | niuniuzy.cc | api.niuniuzy.me/.../nnm3u8 | ⚠️ 样本失效 |
| 豪华资源 | haohuazy.com | hhzyapi.com/api.php/provide/vod | ⚠️ 样本失效 |
| 电影天堂 | dyttzy.tv | caiji.dyttzyapi.com/api.php/provide/vod | ⚠️ 样本失效 |
| 百度云资源 | bdzy.tv | api.apibdzy.com/api.php/provide/vod | ⚠️ 样本失效 |
| 鸭鸭资源 | yayazy.com | cj.yayazy.net/.../yym3u8 | ⚠️ 样本失效 |
| 最大资源 | zuidazy.co | api.zuidapi.com/.../zuidam3u8 | ⚠️ 样本失效 |
| 淘片资源 | taopianzy.com | taopianapi.com/cjapi/mc10/vod/json.html | ⚠️ 采集格式异 |
| 速播资源 | suboziyuan.net | subocj.com/api.php/provide/vod | ⚠️ 样本失效 |
| 红牛资源 | hongniuzy.net | hongniuzy2.com/.../hnm3u8 | ⚠️ 采集接口空 |
| 爱坤 iKun | ikunzy.com | ikunzyapi.com/api.php/provide/vod | ⚠️ 采集接口空 |
| 如意资源 | ryzy.tv | cj.rycjapi.com/api.php/provide/vod | ⚠️ 采集接口空 |
| 魔爪资源 | mzzy.me | mozhuazy.com/api.php/provide/vod | ⚠️ 采集接口空 |
| 豆瓣资源 | dbzy.tv | caiji.dbzy5.com/.../dbm3u8 | ⚠️ 采集接口空 |
| 卧龙资源 | wolongzyw.com | collect.wolongzyw.com/api.php/provide/vod | ⚠️ 采集接口空 |
| 旺旺短剧 | wwzy.tv | wwzy.tv/api.php/provide/vod | ⚠️ 采集接口空 |
| 优质资源 | yzzy.tv | api.yzzy-api.com/inc/apijson.php | ⚠️ 采集接口空 |

**图例**：
- ✅ 实测拿到真实 m3u8 并通过嗅探 + 去广告校验。
- ⚠️ 链接时效：采集 API 返回的 m3u8 有时效，本轮取到的样本恰好过期（同类站点历史上成功过，引擎可处理）。
- ⚠️ 样本失效 / 采集接口空：本轮取不到可用 m3u8，**不代表引擎不支持**——播放地址仍是标准 m3u8，
  真拿到播放地址后靠结构嗅探自动识别。需要时从各站详情页取一条真实播放地址复核。

> 体检脚本：`survey_sites.php`（项目根），逐站取样本并调用 `m3u8_prepare()`；
> 结果存 `survey_full.json`。采集接口会变、链接有时效，重跑结果可能波动。

---

## 7. 实测基准（回归用）

改动引擎后拿这些链接跑一遍，分片数必须对上：

| 资源 | 链接特征 | 源站分片 | 广告 | 应输出 |
|---|---|---|---|---|
| 量子 | `v.lzcdn28.com/20251208/5624_dba20385/` | 1278 | 21 | **1257** |
| 暴风 | `fengbao13.com/...51cb11feea08/` | 2427 | 27 | **2400** |
| 暴风 | `s3.bfllvip.com/...e151b433d18a/` | 2086 | 18 | **2068** |
| 暴风 | `v.fengbao14.com/...2440121de0d0/` | 1862 | 18 | **1844** |
| 暴风 | `c1.ddbbffcdn.com/...第05集/` | 370 | 9 | **361** |
| 暴风 | `c1.rrcdnbf6.com/...第01集/` | 375 | 9 | **366** |
| 暴风 | `s3.bfllvip.com/...b027fc65c532/` | 3325 | 27 | **3298** |
| 非凡 | `vip.ffzy-plays.com/...540ce18c/` | 376 | 180 | **196** |

判定标准：广告残留 0、删除数 = 广告数、绝对路径 100%、`#EXTM3U` 与 `#EXT-X-ENDLIST` 保留。

---

## 8. 后台

`/admin/login.php` → 账号密码由安装向导设置，散列存数据库并同步落一份到 `m3u8api-data/.cache/secrets.php`（兼容旧 `admin/secrets.php`）。
连续 5 次失败锁 IP 15 分钟；会话 30 分钟无操作自动退出。

| 页面 | 用途 |
|---|---|
| 总览 | 缓存条数/占用/过期数、今日请求、7 天命中率、环境自检、错误日志 |
| 缓存管理 | 按源链接/md5/资源站搜索，单条删除或刷新，清理过期，清空全部 |
| 配置管理 | 全部开关（含去广告四道引擎），保存写入 `config.local.php` |
| 在线解析 | 输入源 URL 现场跑，对比前后分片数、预览结果、可一键写入缓存 |
| 支持站点 | 列出 36 家影视资源站的官网/采集接口/识别引擎/分片格式/实测状态，可按状态筛选 |
| 日志统计 | 按天查看访问明细（IP/资源站/结果码/命中/耗时）、下载日志、错误日志 |
| 安装向导 | 首次使用引导；已安装则锁定为只读，用于查看环境自检与数据库状态 |

配置改动**立即生效**（每次请求重新读 `config.local.php`），无需重启 PHP。

### 首次安装向导

全新部署访问 `/admin/login.php` 会自动跳转到 `/admin/install.php`，四步完成：

1. **环境自检**：PHP 版本、PDO/SQLITE/MySQL/curl/json/mbstring 扩展、目录权限。
2. **数据库**：默认 SQLite（文件落在 `m3u8api-data/.cache/`，nginx 已挡，零运维）；可选 MySQL（需已有库和账号）。向导会测试连接并自动建表 `admins` / `access_log`。
3. **管理员账号**：写入数据库，bcrypt 散列；已有账号会提示覆盖。
4. **完成**：写 `install.lock`，之后向导锁定（防重置账号）。

> **数据库是增强，不是依赖**：API 主链路（解析/去广告/返回播放地址）完全不碰数据库；
> 后台账号、访问日志优先读数据库，读不到自动回退到 `secrets.php` / 文件日志。
> 数据库故障不会导致播放地址返回失败，也不会把管理员锁在门外（文件账号回退）。
>
> 老实例（已有 `secrets.php`、无 `install.lock`）视为已安装，不会被强制引导重装，账号仍走文件回退。
> 需要重新配置数据库时，在后台「安装向导」页操作；彻底重装需先删除 `m3u8api-data/.cache/secrets.php`（旧实例还可能有 `admin/secrets.php`）与 `install.lock`、
> `db.config.php`、`m3u8.db*`，可用 `py deploy/reset_install.py` 一键完成（新/旧路径都会清）。
>
> 安全：`db.config.php`（含密码）与 `m3u8.db` 直连均 404；数据库密码文件不进入任何部署白名单。

---

## 9. 排障手册

| 症状 | 可能原因 | 处理 |
|---|---|---|
| 404「无法识别资源站类型」 | 新域名，特征码和嗅探都没命中 | 后台把新域名加到特征码；或告诉我 playlist 形态，我补嗅探规则 |
| 广告没删干净 | 引擎选错 / 广告形态特殊 | 后台「在线解析」看 `mode` 字段，判断走了哪道引擎 |
| 广告删干净了但**正片少了** | 簇阈值太松 | 调大「主簇占比下限」到 90、或调大「编号连续率下限」 |
| 播放器 403 | 缓存里分片地址过期（`?hash=` 有时效） | 降低 `cache_ttl`（建议 300–600） |
| 缓存一直不更新 | 文件 mtime 未到 TTL | 后台「缓存管理 → 刷新」，或清空 |
| API 返回 500「未安装 redis」 | `redis_on=true` 但没装扩展 | 关掉开关，或装 php-redis |
| 后台改完配置不生效 | nginx/PHP 有 opcache | 一般不需要，配置是每次重读；若异常可 reload php-fpm |
| 私有目录能直接下载 | `config.local.php` 丢了 | 重新上传（见第 2 节） |

### 快速定位：看走了哪道引擎

后台「在线解析」结果里的 `mode`：

| mode | 说明 |
|---|---|
| `tidy` | 整齐簇（理想状态） |
| `numeric` | 数字序号 |
| `legacy` | 旧前缀逻辑 |
| `legacy_skip` | 旧前缀不适用，全部保留（只有路径补全） |
| `FfTXT` | 非凡分段 |

---

## 10. 配置项速查

```php
'sources'   => ['LZ' => [...], 'Ff' => [...], 'Bf' => [...]],  // 特征码，支持 re: 正则
'segment_exts' => ['ts','jpeg','jpg','png'],  // 分片后缀白名单（含伪装后缀）
'cache_dir' => __DIR__ . '/DADCache',
'cache_ttl' => 600,          // 缓存有效期（秒），0 = 永不过期
'cache_gc_chance' => 50,     // 1/N 概率清理超过 2×TTL 的文件

'bg_ad' => [
    'tidy' => true,              // 整齐簇
    'tidy_min_segs'  => 10,      // 少于这么多分片不判定
    'tidy_min_ratio' => 0.85,    // 主簇占比下限
    'tidy_min_cont'  => 0.90,    // 编号连续率下限
    'numeric'   => true,         // 数字序号
    'auto_sniff'=> true,         // 未知域名嗅探
    'ad_paths'  => ['adjump', '/ad/', '/ads/', '/adv/'],
],

'ff_ad' => [
    'legacy_regex' => true,      // 非凡旧正则
    'segment'      => true,      // 非凡分段识别
    'min_segments' => 4, 'max_segments' => 6,
    'min_duration' => 15.0, 'max_duration' => 25.0,
],

'redis_on' => false,             // 限流开关（需 php-redis）
'block_private_hosts' => true,   // 拦截内网地址（防 SSRF）
'data_dir' => __DIR__ . '/m3u8api-data',  // 私有数据根
```

---

## 11. 开发者备注（踩过的坑）

1. **`$var（` 会被 PHP 当成变量名**：全角括号在 UTF-8 里首字节 ≥0x80，属于合法变量名字符。
   拼接字符串时写 `{$var}` 或加空格，否则会出现"变量未定义"的诡异警告。
2. **`http_proxy` 环境变量会劫持本机 curl**：测试本地 fixture 服务时需
   `NO_PROXY=127.0.0.1,localhost`，否则 libcurl 会把请求发给代理。
3. **Windows 下跨进程删文件后 `is_file()` 仍返回 true**：PHP stat 缓存所致，
   检查前要 `clearstatcache(true)`。
4. **宝塔 `files?action=DeleteFile` 的 `path` 是被删对象本身**，不是"目录+文件名列表"，
   误用会把整个站点目录移进回收站。
5. **`open_basedir` 会静默拦住站点根外的路径**：`is_writable()` 返回 false 但不报错。
