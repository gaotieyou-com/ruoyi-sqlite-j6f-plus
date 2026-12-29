# ruoyi-sqlite-j6f-plus

面向微信小程序的轻量化内容管理与接口服务平台，基于若依（RuoYi）后台风格，采用 **PHP + SQLite**（可选 Python 本地预览）架构。

无需 Composer、无需第三方依赖，上传服务器即可自动建库运行；提供微信绿门户、后台管理、文字/视频数据接口、根路径静态 JSON、扁平哈希图片直链、一键下载接口文档与 `api.js` 接入包、多平台 AI 接入提示词以及账号套餐到期控制。
![alt text](小程序轻量化后台-一键部署-1.png)
- Gitee 仓库：<https://gitee.com/autumn-23/ruoyi-sqlite-j6f-plus>
- 更详细的后台说明见：[admin/README.md](admin/README.md)
- 原型与功能范围说明：[docs/原型范围说明.md](docs/原型范围说明.md)

## 开源页脚品牌署名保护说明（License 附加条款）

本项目采用 **J6F Open Source License v1.0（含页脚品牌署名保留条款）**（完整文本见根目录 `LICENSE`）：

1. **受保护的对象**：仅门户首页（`index.html`）底部的 **「技术支持」四个字及其指向 `https://j6f.cn/` 的超链接**（锚文本、跳转地址、可见性不可改）。
2. **不受保护的对象**：「友情链接」整行（地铁城市通、快券笔记、科技优惠券、博客教程网等）以及「技术支持」右侧的 `j6f.cn`、`AI4444`、`AI3333` 三个相邻普通链接，均为普通静态 HTML，**可自由添加、修改或删除，不影响任何功能**。
3. **保护机制（四层，全部本地离线校验，不连接作者服务器）**：
   - ① 链接由后端 `portal` 接口下发并附哈希签名，HTML 源码中不直接写死锚文本与地址，由 `index.html` 内的 `#j6f-sg-core` 核心脚本挂载到 `#sgSlot9f2a` 槽位；
   - ② 前端含纯 JS 签名校验、DOM 自愈（`MutationObserver` + 定时巡检 + 点击兜底），在浏览器控制台删除节点、改 `href` 或隐藏后会在约 0.1 秒内自动恢复；
   - ③ 下载软联动：后台「一键打包下载」(`mp/download/bundle`) 与「接口包 / api.js / 接口文档 / AI 提示词下载」(`mp/doc/download`) 在执行前会本地校验核心保护脚本块 SHA-256 指纹、挂载槽位与保护模块是否完整。**仅当被篡改/移除时才拦截这两项打包下载并给出友好提示**；正常内容浏览、数据接口调用、表格 CSV 导出以及套餐到期迁移包导出（`mp/migrate/export`）均不受影响，也不会因离线/内网环境误伤正常站点。
   - ④ 协议约束：如需移除「技术支持」页脚署名（如白标贴牌交付），请联系作者获取授权。
4. **部署注意**：请保持 `index.html`（门户页）、`admin/api.php`、`admin/support_guard.php` 的相对目录关系不变；`index.html` 在 Windows/Linux 之间传输产生的 CRLF/LF 换行差异已做兼容处理，不会误判为篡改。

## 本地地址与自有域名配置（开源通用说明）

本项目业务接口与数据资源地址已去除个人域名硬编码（页脚「技术支持」官方品牌链接除外，见下节说明），可直接部署到你自己的域名下：

1. **默认本地地址**：`api.js` 中 `BASE_URL` 默认值为 `http://127.0.0.1`（如需带端口或改为 `localhost`，直接修改第 18 行 `var BASE_URL`）。
2. **后端公开地址自动适配**：后端 `j6f_public_base()` 的默认取值优先级为：环境变量 `J6F_BASE_URL` → `admin/mp_extra.php` 顶部常量 `MP_PUBLIC_BASE` → Web 请求当前域名（自动识别 `http/https` 与端口）→ 兜底 `http://127.0.0.1`。因此本地用 `127.0.0.1` 或 `localhost` 访问后台时，生成的接口文档、图片地址与 AI 提示词自动使用本地地址；部署到自己的域名后自动变成你的域名，无需改代码。
3. **下载的 `api.js` 自动带当前域名**：通过后台「下载接入包 / api.js」下载的文件，会自动把 `BASE_URL` 写成你当前访问后台所用的地址。
4. **本地调试提示**：`127.0.0.1` / `localhost` 请走 `http://`（不要用 `https://`）；微信小程序真机无法访问电脑本机 `127.0.0.1`，真机预览或正式发布请改成自己的已备案 `https://` 域名，并在微信小程序后台配置 `request` 与 `downloadFile` 合法域名（本地开发者工具可勾选「不校验合法域名」）。
5. **Nginx / Apache 配置**：`deploy/nginx-j6f-root.conf` 中的 `alias /www/wwwroot/example.com/admin/uploads/$1;` 请改成你服务器上 `admin/uploads` 的真实绝对路径；`.htaccess` 为 Apache 根目录伪静态示例。
6. **开源隐私注意**：`.gitignore` 已忽略 `admin/data/*.db`，请勿使用 `git add -f` 强制提交数据库（内含账号密码哈希与用户反馈记录）。如需初始化演示数据，代码默认从 `admin/seed.json` 建库。

## 固定根域名版核心约定

1. **地址简化（前端 `BASE_URL` 只填 `http://127.0.0.1`）**
   - 动态数据接口（自定义表格数据接口）：`http://127.0.0.1/api/{接口编码}`（后台「接口清单生成」上传 Excel 按表名自动生成）
   - 图片直链：`http://127.0.0.1/uploads/xxx.jpg`
   - 表格 JSON：`http://127.0.0.1/data/{表名}.json`（静态 JSON 原样返回文件内容，无外层 `code` 包装）
   - 系统公开接口：`http://127.0.0.1/api/images`、`http://127.0.0.1/api/manifest`、`http://127.0.0.1/api/guide`
   - 后台管理自身的接口仍走 `api.php?r=...`（PHP 生产）或 `/api/...`（Python 本地预览），与小程序公开根路径互不冲突。
2. **防冲突不靠路径**
   - 自定义表格接口编码 `code` 在 `mp_ct_table` 全局唯一（唯一索引），自动避开系统保留编码与意见反馈别名。
   - 图片统一扁平存放在 `uploads/` 根下，文件名采用 128 位随机哈希（32 位十六进制）+ 扩展名；兼容旧图 `uploads/YYYYMM/`。
   - 静态表格 JSON 文件名即 `{接口编码}.json`，与接口编码一一对应。
3. **共用后端与数据库，只加一张套餐表**
   - 所有账号继续共用同一个 PHP/Python 后端和同一个 `admin/data/ruoyi.db`，**不采用“一项目一 SQLite 库 + 子路径多库分发”**。
   - 仅新增一张 `mp_account_plan`（账号套餐与到期时间表）：`username`（唯一，`'*'` 为默认套餐）、`plan_name`、`max_datasets`（接口数上限）、`max_rows`（单接口行数上限）、`max_images`（图片数上限）、`expire_time`（空=长期有效）、`status`（1 启用 / 0 停用）、`remark`。额度填 `0` 表示不限。
   - **套餐规则**：超级管理员不受限；普通账号未配套餐且无 `*` 默认套餐时不限。套餐到期或停用后，**禁止后台写入**（接口/行增删改、导入、图片上传删除、教程编辑），但**仍可登录、查看和下载接口文档/接入包**，且**已上线小程序的公开只读接口不受影响**；超管在「小程序数据 → 账号套餐与到期」点击续期即可自动顺延并恢复启用。
   - 套餐管理菜单及接口仅超级管理员可用（菜单权限 `mp:plan:index`、按钮权限 `mp:plan:edit`，默认仅授给超管角色）；普通账号在「静态 JSON」「图片素材」页可查看自己的套餐状态；套餐到期同样限制自定义表格数据表的写入与导入，但不影响已上线小程序的公开只读访问。
4. **预留视频接口**
   - 视频目录：`http://127.0.0.1/api/video`；视频详情：`http://127.0.0.1/api/video/{编码}`。
   - 预留标准 JSON 视频数据接口，未配置视频数据时返回空列表，不内置视频转码/切片流程。
4.1 **「接口清单生成」升级为自定义表格数据接口（`admin/mp_ct.php`）**
   - 固定 8 列模板：**项目、分类、内容、备注1、备注2、备注3、图片、时间**（时间留空自动填当前时间），支持下载真实 `.xlsx` 模板。
   - **拖拽上传 Excel**（`.xlsx / .csv`）后自动按表格名生成数据表（`mp_ct_table` + `mp_ct_row`）与公开接口 `http://127.0.0.1/api/{接口编码}`；表头顺序打乱也能按中文列名自动识别。
   - 完整后台管理能力：左侧数据表列表切换、**新建空白表 / 表设置（改名、改接口编码、启停）/ 删除表**；右侧支持**单条增删改查、批量添加（可直接粘贴 Excel 多行，Tab/竖线/逗号分隔）、批量删除（勾选）、关键词/分类/项目筛选与分页、导出 CSV**。
   - **三种批量导入图片方式**（全部自动落盘到 `admin/uploads/` 哈希文件名并写入 `mp_image` 表持久化）：
     1. 图片列直接填写 http(s) 图片 URL（原样引用）或上传的图片文件名，配合一起拖入/选择的本地图片文件或 ZIP 图片包按文件名/无扩展名自动匹配；
     2. 自动提取 Excel 单元格内嵌浮动图片（解析 `xl/drawings` 锚点定位行列，支持 `oneCellAnchor`/`twoCellAnchor`）落库；
     3. 数据行内点击「上传/换图」单张修改图片。
   - 公开接口 `GET http://127.0.0.1/api/{接口编码}` 支持 `page`（默认 1）、`limit`（默认 20，最大 200）、`category`、`item`（兼容 `project`）、`keyword` 参数；返回 `{code:0,msg,data:{code,name,total,page,limit,rows},meta}`，`rows` 每项含中文键 `项目/分类/内容/备注1/备注2/备注3/图片/时间`（另有 `id`）。
4.2 **新增「一键下载」栏目（菜单位于「意见反馈」正下方，权限 `mp:download:index`）**
   - 支持**一键全部打包下载**（ZIP 内分 `01_接口清单生成/`、`02_静态JSON/`、`03_图片素材/`、`04_意见反馈/` 四个目录，附根目录 `README.md`、`接口文档.md`、`AI接入提示词.md`、`api.js`）。
   - 也可对 **接口清单生成、静态 JSON、图片素材、意见反馈** 四类**分别单独打包下载 ZIP**。
   - 页面内置 **WorkBuddy / 豆包工作 / 千问办公 / 通用** 四套 AI 融入提示词（自动包含实时自定义表接口清单与内嵌 `api.js` 完整源码），支持一键复制与 `.md` 下载；超级管理员和普通角色（如角色 2）均可按权限使用。
5. **一键下载接口文档 + AI 融入提示词**
   - 在后台「接口清单生成」与「静态 JSON」页均支持一键下载：完整接入包 `j6f-api-kit.zip`、接口文档 `.md`、`api.js`、各平台提示词 `.md`。
   - ZIP 包内含 4 个文件：`api.js`、`接口文档.md`、`AI接入提示词.md`、`原型范围说明.md`。
   - 「AI 接入提示词」弹窗/页签内置 **WorkBuddy**、**豆包工作**、**千问办公** 及通用版四套提示词，支持在线修改后一键复制（自动附带完整 `api.js` 源码）或单独下载，直接发给对应 AI 工具即可把接口融入小程序项目。
6. **「静态 JSON」栏目（原「静态 JSON 下载」）支持 JSON 上传与在线管理**
   - 侧边栏菜单名称已统一改为「静态 JSON」（数据库 `sys_menu` id `203` 与前端导航自动同步更新）。
   - 支持**拖拽/选择多个 `.json` 文件批量上传**、**手动粘贴 JSON 并格式化保存**，新增**「上传 Excel 转 JSON」**按钮：直接上传 `.xlsx / .csv / .tsv` 在线解析为 JSON（支持对象数组/键值字典/外层包装格式、数字自动转换与编辑预览），可一键保存为 `http://127.0.0.1/data/{名称}.json` 线上地址或下载 JSON 到本地，也支持列表在线**预览/编辑、下载、复制链接、删除**（同名覆盖有确认保护；文件名自动转小写，`api_list`/`api_manifest` 系统清单受保护）。
   - 上传后的文件直接存放在 `admin/data/` 下，公网通过 `http://127.0.0.1/data/{名称}.json` **原样返回 JSON 文件内容**（与接口生成的 `{code,data:{rows}}` 包装不同）。
   - 上传的静态 JSON 会自动并入接口文档与四套 AI 提示词，点击「一键下载接口包」或复制提示词交给 WorkBuddy、豆包工作、千问办公即可自动接入小程序。

## 核心特性

- **零依赖部署**：支持 PHP 5.6 ~ 8.x，需开启 `sqlite3` 或 `pdo_sqlite` 扩展；纯 PHP ZIP 打包不依赖 `ZipArchive`。
- **接口清单与接入包**：一键生成接口列表 JSON、复制调用代码，支持在线测试（后台内测试自动映射本地地址）与调用日志。
- **图片素材管理**：支持拖拽上传 jpg/png/gif/webp（单文件不超过 10MB），分组、预览与根域名直链复制。
- **小程序备案教程**：内置 6 篇备案教程，后台可编辑，前台门户与 `http://127.0.0.1/api/guide` 同步展示。
- **权限与安全保障**：RBAC 菜单/按钮权限、salt + SHA-256 密码；数据库目录禁止直链下载；上传目录禁止执行脚本。

## 预览效果

![alt text](image.png)

## 服务器选择

最低配置参考：1 核 1G / 1 核 2G 即可起步；若同时运行较多站点或管理后台任务，建议 2 核 2G。
- 阿里云优惠通道：<https://www.aliyun.com/minisite/goods?userCode=0p6z7z3l>
- 腾讯云优惠通道：<https://cloud.tencent.com/act/cps/redirect?redirect=1040&cps_key=1f7d1c9b7d6b0b8e5f6b1e9d9f8d1c9b&from=console>

## 目录结构

> 目录精简说明：仓库仅保留运行与部署必需文件（`admin/index.html` 重复门户副本、旧代码 zip、`login-bg.jpg` 未引用图片已清理）；`admin/` 默认入口为 `index.php`（后台 SPA），根目录 `index.html` 为门户首页。请勿在 `admin/` 内再放置同名 `index.html` 覆盖默认入口（尤其服务器 Nginx `index index.html index.php` 配置下）。

```text
ruoyi-sqlite-j6f-plus/
├── index.html                 # 站点根目录门户首页（微信绿）
├── readme.md                  # 项目根目录说明文档
├── api.js                     # 小程序/前端接入包（BASE_URL = http://127.0.0.1）
├── .htaccess                  # Apache 根路径转发与安全规则
├── deploy/
│   └── nginx-j6f-root.conf    # Nginx 根路径 location 片段（/api、/data、/uploads）
├── admin/                     # 后台核心目录
│   ├── index.php              # 后台入口（/admin/ 默认访问此文件，已移除会抢占入口的重复 index.html）
│   ├── api.php                # PHP 5.6+ 后端主入口（含管理后台接口与自动升级）
│   ├── mp_ct.php              # 自定义表格数据接口 + 「一键下载」分类打包模块（必须一并上传）
│   ├── mp_extra.php           # 【必须一并上传】PHP 扩展：根路径路由、套餐、文档/ZIP 生成
│   ├── mp_doc_templates.json  # 【必须一并上传】文档模板、四种 AI 提示词模板、原型说明
│   ├── mp_defaults.json       # 默认菜单、备案教程与示例数据
│   ├── data/                  # SQLite 数据库与生成的静态 JSON（禁止公网直链）
│   ├── uploads/               # 图片上传目录（新图为扁平 32 位哈希文件名）
│   ├── static/
│   │   ├── api.js             # 接入包正本（后端下载与 ZIP 打包读取此文件）
│   │   └── js/                # 后台前端脚本（mp.js / app.js / crud.js 等）
│   ├── mp_extra.py            # Python 预览扩展（与 mp_extra.php 同口径）
│   ├── mp_api.py              # Python 版小程序接口实现
│   ├── db.py                  # Python 数据库模块
│   ├── server.py              # Python 本地预览服务
│   ├── start.bat              # Windows 本地预览启动脚本
│   └── README.md              # 后台详细使用与接口文档
```

> 运行时数据库文件（`*.db`）与日志默认已被 `.gitignore` 忽略，不会提交到仓库。

## 快速部署与覆盖升级（PHP 生产环境）

> **严禁覆盖线上数据库与图片目录（防丢数据）**：覆盖升级时**不要**上传或覆盖服务器的 `admin/data/`（含 `ruoyi.db`、`ruoyi.db.bak*`、`api_list.json`、`*.json` 静态文件）和 `admin/uploads/` 目录，只上传代码文件。覆盖 `ruoyi.db` 会直接冲掉线上图片库 `mp_image`、意见反馈、套餐和菜单权限等线上记录。建议直接使用代码更新包（不含 `admin/data/`、`admin/uploads/`）解压覆盖。


1. 在宝塔面板或虚拟主机中创建站点 `127.0.0.1`，PHP 版本选择 **5.6 ~ 8.x**，确认开启 `sqlite3` 或 `pdo_sqlite`。
2. 上传文件（确保站点根目录为 `http://127.0.0.1` 对应目录，`admin/` 位于其下）：
   - 站点根目录：`index.html`、`.htaccess`、`api.js`。
   - `admin/` 目录：全部文件，**特别是新增的 `admin/mp_extra.php`、`admin/mp_doc_templates.json` 和 `admin/static/api.js`，必须与更新后的 `admin/api.php` 一起上传，漏传会导致 `api.php` 报错无法运行**。
   - 覆盖更新 `admin/api.php`、`admin/mp_defaults.json`、`admin/static/` 下前端文件（前端缓存版本号已升级为 `?v=20261226j6f4`）。
3. 设置目录权限：确保 `admin/data/` 和 `admin/uploads/` 对 PHP 进程可写（建议权限 `755`）。
4. 后台入口：`http://127.0.0.1/admin/index.php`。首次访问会自动无损升级数据库（建 `mp_account_plan`、建意见反馈/留言板表并插入菜单、`resource_type`/`owner` 列补齐、菜单「静态 JSON 下载」自动改名为「静态 JSON」），**不会清空已有 `ruoyi.db` 数据**，升级前建议备份数据库。

### 默认账号

| 账号 | 初始密码 | 说明 |
| --- | --- | --- |
| `admin` | 见部署时设置（种子默认 `admin123`） | 超级管理员（不受套餐限制，可管理套餐） |
| `ceshi` | `123456` | 演示普通账号（可受套餐额度与到期约束） |

登录需输入 4 位 SVG 验证码。**上线后请立即修改默认密码。**

### Nginx 根路径转发配置（关键）

将 `deploy/nginx-j6f-root.conf` 中的三段 `location` 放入站点 `127.0.0.1` 的 server 块中（放在 `location /` 与 PHP location 之前，且确保根路径 `/api/{code}` 不被旧站其他规则截胡）：

- `/api/video`、`/api/video/{code}`、`/api/images|manifest|guide`、`/api/{code}` → 内部转发到 `/admin/api.php?r=open/...`
- `/data/{表名}.json` → 内部转发到 `/admin/api.php?r=open/json&name=...`（动态回源或读静态文件，且避开 `/admin/data/` 的 `deny all`，绝不暴露 `.db`）
- `/uploads/xxx.jpg` → `alias` 到 `/admin/uploads/` 下扁平文件（禁止脚本扩展执行）

注意：宝塔线上实际生效的是 `/www/server/panel/vhost/nginx/<你的域名>.conf`（仓库中的 `deploy/nginx-j6f-root.conf` 只是参考片段，仅上传到站点目录不会自动生效）。将规则写入站点 vhost 配置后执行 `nginx -t && nginx -s reload` 生效。规则采用单层/扁平精确匹配，不会拦截旧站 `/api/xxx/yyy` 多段接口或 `/uploads/多级目录/` 资源；正则中的 `{` 已加双引号保护。

修改后在服务器上执行语法检查并重载：

```bash
nginx -t && nginx -s reload
```

> 仓库内 `deploy/nginx-j6f-root.conf` 需合并到线上站点 Nginx vhost 配置并重载 Nginx 后，公网 `http://127.0.0.1/api/...`（替换为你自己的域名）才会生效。Apache 环境已随根目录 `.htaccess` 与 `admin/.htaccess` 配置好等价规则。另外请确保服务器 Nginx `index` 顺序或 `/admin/` 访问不会误命中已删除的旧版 `admin/index.html`。

### 安全配置

```nginx
location ~ ^/data/.*\.db { deny all; }
location ~ ^/data/.*\.(py|bak|sql)$ { deny all; }
location ^~ /admin/data/ { deny all; }
location ~ ^/uploads/.*\.(php|phtml|py|sh)$ { deny all; }
```

> Apache 环境已附带根 `.htaccess`、`admin/.htaccess`、`admin/data/.htaccess` 与 `admin/uploads/.htaccess` 保护。

## 本地 Python 预览（可选）

在没有 PHP 环境的本地电脑上，可使用 Python 预览服务调试全部功能（仅标准库）：

```bash
cd admin
python server.py 8891
```

启动后访问 `http://127.0.0.1:8891`，公开接口同样支持 `http://127.0.0.1:8891/api/{接口编码}`、`/data/{表名}.json`、`/uploads/{哈希}.png`。Python 预览写数据时会保留固定对外地址 `http://127.0.0.1` 用于文档与接入包生成，本地后台「测试」按钮会自动映射到本地服务。

## 小程序接口调用与 `api.js`

### 统一响应格式

```json
{
  "code": 0,
  "msg": "ok",
  "data": { "code": "demo_text", "name": "示例接口", "total": 2, "page": 1, "limit": 20, "fields": ["title"], "rows": [] },
  "meta": { "time": "2026-12-26 12:00:00", "timestamp": 1790000000, "api": "api/demo_text", "base": "http://127.0.0.1" }
}
```

成功标志为 `Number(body.code) === 0`，列表数据位于 `body.data.rows`；图片列表与教程列表同样位于 `data.rows`。

### 根路径公开地址一览

| 类型 | 地址 | 参数/说明 |
| --- | --- | --- |
| 数据接口 | `http://127.0.0.1/api/{接口编码}` | `page`、`limit`、`keyword`、`where[字段]`、`like[字段]`、`sort`、`order` |
| 图片直链 | `http://127.0.0.1/uploads/{32位哈希}.jpg` | 上传后返回完整 URL，可直接填 `<image src>` |
| 表格 JSON | `http://127.0.0.1/data/{表名}.json` | 优先返回预生成静态文件，未生成时自动动态回源 |
| 图片列表 | `http://127.0.0.1/api/images` | `group`、`page`、`limit` |
| 资源清单 | `http://127.0.0.1/api/manifest` | 返回接口、图片、视频与教程总览 |
| 备案教程 | `http://127.0.0.1/api/guide` 或 `?id=1` | 无需登录 |
| 视频目录（预留） | `http://127.0.0.1/api/video` | 所有类型为视频的接口目录 |
| 视频数据（预留） | `http://127.0.0.1/api/video/{接口编码}` | 指定视频接口的数据行 |
| 意见反馈/留言板提交 | `POST http://127.0.0.1/api/feedback` | 免登录 JSON 提交；参数见下方「意见反馈 / 留言板栏目」 |
| 意见反馈/留言板查询 | `GET http://127.0.0.1/api/feedback` | 返回栏目名称/提示语与已审核公开列表（联系方式自动脱敏） |

### 意见反馈 / 留言板栏目（支持自定义名称）

后台左侧菜单位于「小程序数据」分组内 **「图片素材」正下方**（「备案助手」上方），默认名称 **意见反馈**、英文标识 `feedback`。

1. **自定义名称**：进入栏目点「栏目名称与设置」：
   - 一键预设 1：`意见反馈`（英文标识 `feedback`）
   - 一键预设 2：`留言板`（英文标识 `board`）
   - 也可直接输入任意中文名称与英文标识；保存后左侧菜单文字、顶部页签、`sys_menu.name` 立即同步。
2. **内容管理**：回复留言（回复内容与审核状态实时同步小程序）、一键通过公开、隐藏、删除、按状态筛选与关键词搜索、批量操作。
3. **数据库新增表**（首次访问自动创建，无需手工导 SQL）：
   - `mp_feedback_config`（栏目配置表，单行 `id=1`）：`slug` 英文标识、`title` 栏目显示名、`preset` 预设标识、`notice` 小程序提示文案、`allow_guest` 是否允许匿名提交（`0` 时须填联系方式）、`need_audit` 新提交是否需审核（`1` 需审核 / `0` 直接公开）、`show_public` 是否公开返回列表（`0` 为纯收件箱）、`allow_image` 是否允许图片、`status` 栏目启用开关、`create_time` / `update_time`。
   - `mp_feedback`（反馈内容表）：`id`、`slug`、`category` 分类、`nickname` 昵称、`contact` 联系方式（**仅后台可见**）、`openid`、`content` 留言内容、`images` 图片 URL 的 JSON 数组、`reply` 管理员回复、`reply_by` / `reply_time` 回复人与时间、`status` 状态（`0` 待处理、`1` 已通过公开、`2` 已隐藏）、`ip` 提交 IP（防刷与后台溯源，不公开）、`owner`、`create_time`、`update_time`；含索引 `idx_mp_feedback_status(status,id)`、`idx_mp_feedback_ip(ip,id)`。
4. **公开接口参数与隐私规则**：
   - 固定提交地址 `http://127.0.0.1/api/feedback` 永远可用；配置了自定义英文标识时 `http://127.0.0.1/api/{slug}`（如 `/api/board`）也可作为别名同时支持 GET 和 POST。
   - 提交参数（JSON）：`content`（必填，2~1000 字）、`nickname`（选填，默认展示「热心网友」）、`contact`（选填，联系方式）、`category`（选填，分类）、`images`（选填，最多 6 个 http/https 或 `/uploads/` 图片 URL）。同 IP 60 秒内相同内容防重复提交。
   - 公开查询只返回 `status='1'` 的记录，且字段严格限定为 `id, nickname, category, content, images, reply, reply_time, create_time`，绝不暴露 `contact` / `openid` / `ip`；关闭 `show_public` 时只返回栏目名称与提示语。
   - `feedback` 及当前自定义 slug 已纳入系统保留编码，普通数据接口无法抢占。
5. **防冲突与套餐口径**：本栏目复用现有单库与后端，无需新增子路径配置或 Nginx 新规则（`/api/{code}` 通用根转发天然覆盖，POST 方法保留）。后台套餐到期后普通账号仍可查看留言列表，但暂停回复/改名等管理写入；**小程序端公开提交与公开读取不受后台套餐到期影响**（可随时用栏目自身 `status` 开关启停）。
6. **菜单权限**：菜单 `206`（`mp:feedback:index`）、按钮 `20601`（`mp:feedback:edit`）与 `20602`（`mp:feedback:delete`）默认授权角色 `1`（超管）和 `2`（普通运营角色），可在「权限管理 → 角色管理」调整。

### 使用随包 `api.js`（推荐）

仓库根目录与后台下载得到的 `api.js` 内容一致，固定 `BASE_URL = 'http://127.0.0.1'`，支持 `wx.request`（小程序）与浏览器 `fetch` 回退：

```js
// 放入小程序 utils/api.js
const j6f = require('./utils/api.js'); // 或 import j6f from './utils/api.js'

Page({
  onLoad() {
    // 1. 动态接口
    j6f.getApi('demo_text', { page: 1, limit: 20 }).then(res => {
      // 注意：getApi/getJson 成功时 resolve 的是 body.data（含 rows/total）
      this.setData({ list: res.rows || [] });
    });

    // 2. 表格静态/动态 JSON
    j6f.getJson('demo_text', { page: 1, limit: 20 }).then(res => console.log(res.rows));

    // 3. 预留视频接口（不传 code 返回视频目录）
    j6f.getVideo('short_video', { page: 1, limit: 20 }).then(res => console.log(res.rows));

    // 4. 图片列表 / 资源清单
    j6f.getImages({ group: 'default' }).then(res => console.log(res.rows));

    // 5. 意见反馈 / 留言板：提交与公开列表查询
    j6f.submitFeedback({ content: '希望增加深色模式', nickname: '小张', contact: '13800138000' })
      .then(res => console.log('提交成功，记录ID：', res.id));
    j6f.getFeedback({ page: 1, limit: 20 }).then(data => {
      this.setData({ fbTitle: data.title, fbNotice: data.notice, fbList: data.rows });
    });
  }
});
```

也可直接原生 `wx.request`：

```js
wx.request({
  url: 'http://127.0.0.1/api/demo_text',
  data: { page: 1, limit: 20 },
  success(res) {
    if (Number(res.data.code) === 0) console.log(res.data.data.rows);
  }
});
```

> 注意：`api.js` 中 `getApi / getJson / getImages / getVideo / getManifest / getGuide` 在 `code===0` 时 resolve 的是 `body.data`；若需要完整外层报文，可自行在页面中调用 `wx.request`。

### 一键让 AI 把接口融入小程序

1. 登录后台 →「小程序数据」→「接口清单生成」：
   - 点击 **下载完整接入包 ZIP** 或 **下载接口文档(.md)** 到本地；或切到 **AI 接入提示词（一键复制）** 页签。
2. 按所用 AI 工具选择 **WorkBuddy 专用**、**豆包工作 专用**、**千问办公 专用** 或通用提示词：
   - 使用 WorkBuddy / 本地 IDE AI：直接复制提示词（末尾已含完整 `api.js` 源码），或在小程序工程根目录放入解压后的 ZIP 让 AI 读取。
   - 使用豆包工作 / 千问办公：在对话框粘贴提示词，或直接上传 ZIP 接入包，让 AI 按其中的 `api.js` 与接口清单生成页面改造代码与接入说明。

### 微信小程序后台配置

1. 将 `http://127.0.0.1` 加入 **开发管理 → 开发设置 → 服务器域名 → `request` 合法域名**（配置主域名根地址即可覆盖 `/api/...`、`/data/...` 所有接口）。
2. 如果小程序内需要预览或下载图片（`<image>` 直链一般也建议配置），需将 `http://127.0.0.1` 同时加入 **`downloadFile` 合法域名**。


## 自定义数据表的持久化与线上防覆盖说明

「接口清单生成（自定义数据表）」的数据保存在 SQLite 的 `mp_ct_table` 与 `mp_ct_row` 表中。同时系统会在每次新建表、导入、增删改后，自动把每张表的完整快照同步写入 `admin` 同级的 `j6f_ct_store/` 目录（位于 `admin/data` 之外）：

- **防覆盖自动恢复**：若误把本地 `admin/data/ruoyi.db` 上传到线上覆盖了线上数据库，下次访问后台列表或公开接口 `/api/{接口编码}` 时会自动从 `j6f_ct_store/` 补回缺失的表与数据行（保持原 `id` 与接口编码不变）。通过后台显式删除的表或行已同步移除快照并记录墓碑，不会被错误恢复。
- **历史快照回滚**：每次内容变化会在 `j6f_ct_store/history/` 保留最近若干份历史快照（自动清理旧文件，最多保留 40 份），可用于手动找回误覆盖的数据。
- **安全保护**：`j6f_ct_store/` 已内置 `.htaccess` 与 `index.php` 禁访保护，并加入 `.gitignore`（不提交到仓库）。使用 Nginx 时请确保配置 `location ^~ /j6f_ct_store/ { return 404; }`（仓库 `deploy/nginx-j6f-root.conf` 已包含）。

> **部署提醒（重要）**：向线上服务器上传代码时，请只上传 PHP / JS / 配置文件，**切勿把本地的 `admin/data/` 目录（尤其是 `ruoyi.db`）和 `admin/uploads/` 上传到线上覆盖**。上传 `admin/data/ruoyi.db` 会直接用本地数据库替换线上数据库，导致线上其他模块（静态 JSON、意见反馈、图片记录等）的数据被本地旧数据覆盖。

