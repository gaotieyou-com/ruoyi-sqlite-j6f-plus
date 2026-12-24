# ruoyi-sqlite 版 · 若依 HTML + SQLite 后台

对照 `http://b5laravelcmf.j6f.cn` 演示系统（`ceshi / 123456`）复刻的若依（RuoYi）风格后台：
**推荐 PHP 版部署——无需 Python、无需安装依赖，把整个文件夹上传到支持 PHP 5.6+ 的服务器即可运行**，数据存于 SQLite 文件 `data/ruoyi.db`。

## 一、上传到服务器直接运行（推荐）

1. 宝塔面板 → 网站 → 添加站点，PHP 版本选择 **5.6 ~ 8.x** 均可（需开启 `sqlite3` 或 `pdo_sqlite` 扩展，宝塔默认已开）。
2. 两种部署结构都支持，页面与接口会**自动识别所在目录**：
   - **整站部署**：把本目录全部文件传到站点根目录，访问 `http://你的域名/`。
   - **后台放子目录（推荐）**：把站点根的 `index.html` 作为前台首页，本目录全部文件传到 `admin/`，访问 `http://你的域名/admin/` 进后台。
3. 首次访问会自动读取 `seed.json` 生成 `data/ruoyi.db`，确保 `data/` 对 PHP 进程**可写**（建议权限 `755`）。
4. 若验证码位置显示「验证码接口不可用，请检查 api.php」，说明接口地址或 PHP 扩展有问题：直接访问 `http://你的域名/admin/api.php?r=session` 应返回 `{"logged":false,...}` JSON。

> **路径自适应修复（2026-12-24）**：早期版本在 `/admin/` 部署时会把接口前缀算成站点根，导致验证码请求打到 `/api.php` 而 404。现已改为「`api.php` 与 `index.html` 同目录」，兼容站点根、`/admin/`、`/ruoyi/` 等任意子目录。覆盖升级时只需替换 `admin/static/` 与 `admin/api.php`。

- 用户名：`ceshi`　密码：`123456`
- **登录需输入 SVG 验证码**（点击图片刷新，4 位大小写字母/数字，校验与 PHP Session 绑定、一次性有效）
- 解锁屏幕、修改密码的密码同为 `123456`

> `api.php` 按 PHP 5.6 语法编写（无 PHP 7+ 语法），自动兼容 `SQLite3` 与 `PDO_SQLITE`；已在 PHP 8.1 上完成全流程实测。
> 已附带 `.htaccess`：Apache 下自动保护 `data/` 数据库文件并兼容 `/api/xxx` 路径。
> Nginx 请在站点配置中加入：`location ^~ /data/ { deny all; }`（根入口由 `index.php` 处理，无需其它重写规则）。
> 如需恢复初始演示数据，删除 `data/ruoyi.db` 后刷新页面即可自动重建。

## 二、前台内容门户首页（调用公开接口）

站点根目录的 `index.html` 是一个**独立的前台门户页**（单文件、零依赖），通过调用后台 `admin/api.php` 的公开只读接口渲染，后台改数据后刷新首页即生效：

| 接口 | 用途 |
| --- | --- |
| `?r=portal` | 站点信息、系统名称、栏目树、通知公告列表、字典标签、统计数 |
| `?r=portal/list&catid=&keyword=&page=&limit=` | 内容分页列表（栏目含子栏目、关键词搜索、分页） |
| `?r=portal/article&kind=content\|notice&id=` | 内容/公告详情（公告返回富文本正文） |

页面包含：动态栏目导航、Hero 统计卡片、内容卡片网格、栏目筛选、关键词搜索、分页、通知公告侧栏、站点信息、详情弹窗与后台管理入口。**公开接口只在鉴权之前暴露白名单字段的只读数据**，不返回密码、权限、登录日志等后台数据，也不提供任何写操作。

- 访问 `http://你的域名/` 看前台，`http://你的域名/admin/` 进后台，两者共用同一个 `admin/data/ruoyi.db`。
- 内容缩略图为原演示站 `/uploads/...` 外链，服务器上没有这些文件会自动回退为渐变占位块，不影响功能。

## 三、本地 Python 预览（可选）

仅用于没有 PHP 环境时本地预览，双击 `start.bat` 或执行：

```bash
python server.py 8891
```

打开 <http://127.0.0.1:8891>。前端会自动识别后端：PHP 环境走 `api.php?r=...`，Python 环境走 `/api/...`。如需用 Python 版重置数据库，执行 `python db.py`。

## 已复刻内容

| 项目 | 说明 |
| --- | --- |
| 菜单与页签 | 6 个一级菜单（首页 / 系统管理 / 权限管理 / 网站管理 / 微信应用 / 官方网站）、可关闭多页签、左侧树形导航、锁屏、清缓存、修改密码 |
| 登录与验证码 | 若依风格登录页 + 原站登录背景、账号密码校验、SVG 验证码会话校验、登录日志记录（含成功/验证码错误） |
| 首页仪表盘 | 欢迎横幅、二维码、人员/角色/菜单/公告/内容/站点/登录日志/系统参数统计卡片、最近登录日志、系统公告 |
| 通用 CRUD | 17 个业务模块列表、条件搜索（模糊/精确/时间范围）、分页、新增/修改弹窗、删除、导出 CSV、刷新、缓存标记 |
| 树形结构 | 组织架构、菜单管理、栏目管理支持树形展开/折叠、层级展示与树形下拉选择 |
| 角色授权 | 角色菜单树勾选与保存（`sys_role_menu` 持久化） |
| 网站设置 | 分组页签（基本设置 / 微信设置 / 短信配置 / 邮箱配置 / 地图相关）按 `sys_config` 分组字段动态渲染并保存 |
| 字典驱动 | 通知公告类型等下拉与列标签由 `sys_dict_data` 驱动，字典管理页可维护字典及字典数据 |

### 模块清单（23 张 SQLite 表）

- 系统管理：`config` 参数配置、`dict` 字典管理、`dict_data` 字典数据、`redtype` 跳转管理、`adposition` 广告位、`notice` 通知公告、`adlist` 广告列表、`loginlog` 登录日志
- 权限管理：`admin` 人员管理、`role` 角色管理、`struct` 组织架构、`menu` 菜单管理（以及 `admin_struct`、`admin_role`、`role_menu` 关联表）
- 网站管理：`weblist` 内容信息、`webad` 网站广告、`website` 站点管理、`webcat` 栏目管理、`webpos` 推荐位置
- 微信应用 / 官方网站：`wall` 上墙设置、`wallprize` 上墙奖品、`wallusers` 上墙用户

> 数据来自原演示系统抓取的真实种子数据（如人员 2、角色 2、菜单 112、栏目 7、内容 11 等），本地所有增删改均写入 `data/ruoyi.db`，重启不丢失。

## 目录结构

```
站点根目录/
├── index.html           # 前台内容门户首页（调用 admin/api.php?r=portal*）
└── admin/               # 后台：整目录上传到 admin/ 即可
    ├── index.php        # 后台根入口（输出前端单页，无需重写规则）
    ├── api.php          # PHP 5.6+ 单文件后端（服务器部署直接使用）
    ├── .htaccess        # Apache 保护 data/ 与 /api/ 兼容
    ├── seed.json        # 从原系统抓取的种子数据（首次访问自动导入）
    ├── data/ruoyi.db    # SQLite 数据库（首次访问自动生成）
    ├── start.bat        # 本地 Python 预览一键启动（可选）
    ├── server.py        # 本地 Python 预览服务（可选）
    ├── db.py            # Python 版建库与重置（可选）
    └── static/
        ├── index.html   # 登录页 + 主框架
        ├── css/style.css# 若依风格样式
        ├── js/config.js # 模块列/搜索/表单元数据与选项缓存
        ├── js/app.js    # 登录、菜单、页签、用户菜单
        ├── js/crud.js   # 通用列表、弹窗、树表、角色授权、配置页
        ├── images/      # 登录背景、头像、二维码
        └── fonts/       # FontAwesome 图标字体
```

## 主要接口

PHP 版统一入口为 `api.php?r=<路由>`（Apache 也兼容 `/api/<路由>`）；Python 版为 `/api/<路由>`。

| 方法 | 路由 | 说明 |
| --- | --- | --- |
| GET | `portal` / `portal/list` / `portal/article` | **前台公开只读接口**（无需登录，字段白名单） |
| GET | `captcha` | 生成 SVG 验证码并写入 PHP Session |
| POST | `login` | 登录（用户名、密码、验证码） |
| GET | `logout` / `session` | 退出登录 / 查询会话状态 |
| GET | `menu` | 当前用户菜单与信息 |
| GET | `dashboard` | 首页统计数据与公告 |
| GET | `options?source=&extra=` | 下拉选项（表选项、字典、`config_groups`） |
| POST | `list` | 模块分页列表（`module/page/limit/filters`） |
| GET/POST | `tree?module=` | 树形数据 |
| POST | `save` / `delete` | 新增修改 / 批量删除 |
| GET/POST | `role/menu` | 角色菜单授权读取/保存 |
| POST | `unlock` / `password` | 屏幕解锁 / 修改密码 |
| POST | `loginlog/clear` / `cache/clear` | 清空登录日志 / 清缓存 |
| GET | `export?module=` | 导出模块 CSV |

会话基于 `PHP Session`（Python 版为内存 token + Cookie），验证码一次性且忽略大小写；密码使用 `salt + SHA-256` 存储。

## 说明

- 纯本地演示版，不含真实第三方短信/微信/邮箱发送能力，相关设置项仅持久化配置。
- 登录验证码为自绘 SVG，不依赖外部字体或图像库；如需重新初始化数据，删除 `data/ruoyi.db` 后刷新页面即可（Python 版也可运行 `python db.py`）。
