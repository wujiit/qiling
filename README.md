# 启灵 (QiLing)

[简体中文](README.md) | [English](README.en.md)

<p align="center">
  <strong>模块化、高性能、支持多语言与 AI 装修的 WordPress 企业级主题</strong>
</p>

<p align="center">
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/Version-3.0.0-brightgreen?style=flat-square" alt="Version" /></a>
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/WordPress-5.8%2B%20(Tested%207.2)-21759B?style=flat-square&logo=wordpress&logoColor=white" alt="WordPress" /></a>
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/PHP-8.2.35%2B%20%7C%208.3%2B%20%7C%208.4%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP" /></a>
  <a href="https://www.gnu.org/licenses/gpl-2.0.html"><img src="https://img.shields.io/badge/License-GPLv2%20or%20later-orange?style=flat-square" alt="License" /></a>
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/Author-Summer-blue?style=flat-square" alt="Author" /></a>
</p>

---

## 📖 项目简介 (Overview)

**启灵（`qiling`）** 是一款面向企业官网、产品展示、内容门户与跨境独立站的模块化 WordPress 主题，也是 **启灵生态（Qiling Ecosystem）** 的核心基座。

主题采用「模块注册 + 前台可视化搭建 + 后台 Trait 解耦配置」的架构设计，内置 **89 个功能模块**、**128 个页面模板** 与 **114 套官方行业 JSON 模板包**，同时原生整合了全景暗黑模式、SEO 与 Schema 引擎、国际化中心、用户认证与权限体系，以及针对 PHP 8.2+ 安全补丁矩阵的运行环境校验。

---

## ✨ 核心功能特性 (Key Features)

### 1. 🧩 模块化搭建与前台可视化装修
- **89 个可复用模块**（`inc/modules/modules/`）：覆盖首屏横幅、搜索 Hero、产品展示、解决方案与案例、定价表、FAQ、时间轴、对比评测、数据图表、资源下载、软件排行、视频门户、GitHub 动态及商城联动组件（`qiling-shop-*`）等。
- **前台可视化装修器（`Frontend_Builder`）**：支持所见即所得模块拖拽/配置，提供装修快照（`Snapshot`）与修订历史回滚（`Builder_Revision_Manager`）。
- **页面包（Page Package）机制**：支持整页模块化数据（`_developer_starter_modules`）的导出、导入、预览与结构诊断。
- **AI 装修编排（`AI Decorator`）**：支持配置 OpenAI 兼容模型连接与 Allowlist 校验，辅助生成页面模块包及单模块本地化改写。

### 2. 🎨 设计系统与全景暗黑模式
- **CSS Design Tokens**：统一管理品牌色、背景、文本、边框、圆角与页头/页脚局部视觉变量。
- **暗黑模式与自动切换**：支持手动切换、跟随浏览器系统偏好（`prefers-color-scheme`）以及按访客本地日出/日落时间自动切换，并支持切换过渡动画与正文图片暗色降亮保护。
- **超级菜单与多布局页头/页脚**：支持多种顶部导航布局、透明头部、移动端侧边抽屉菜单，以及页头/页脚独立可视化接管。
- **子主题友好（`qiling-child`）**：支持通过 `template-parts/` 进行最小粒度片段覆写（如局部 `header/branding.php`、`footer/`、`single/`），避免母主题升级覆盖定制代码。

### 3. 🔍 企业级 SEO、Schema 与性能体检
- **统一 SEO 管理器（`SEO_Manager`）**：集中管理 `<head>` Meta、Canonical、`hreflang`、`x-default` 与 Open Graph 输出，支持与多语言插件协作避免标签重复冲突。
- **行业 Schema 结构化数据引擎（`Industry_Schema_Engine`）**：支持站点级组织/币种配置与 JSON-LD `@graph` 预览，支持在文章/页面编辑器进行 `Product`、`Article`、`FAQ`、`Course`、`Event`、`Service`、`Review`、`HowTo`、`JobPosting` 等页面级 Schema 覆盖。
- **健康自检与优化工具**：内置主题健康自检（`Theme_Doctor_Service`）、SEO 健康扫描、页面性能与无障碍审计（`Page_Performance_A11y_Auditor`）、缩略图优化及 `llms.txt` 支持。

### 4. 🌐 国际化中心与多语言架构
- **9 种语言包与前台 RTL 支持**：在 `languages/` 目录内置 `zh_CN`、`zh_TW`、`en_US`、`ja_JP`、`ko_KR`、`fr_FR`、`de_DE`、`es_ES`、`ar` 翻译文件（text domain: `qiling`），并配备 `Typography_Engine` 支持前台 RTL 上下文样式切换。
- **Cookie 合规中心 2.0**：支持 `necessary`、`statistics`、`marketing`、`advertising`、`custom` 五类第三方代码授权管理与地区预设（中国/欧盟/英国/美国/跨境站），未授权前自动延迟统计与广告像素脚本执行，提供 `[qiling_cookie_settings]` 短代码重新唤起设置。
- **多语言 SEO 诊断与协同**：后台「国际化」面板支持对接 **启灵AI多语言（`qilingaitranslator`）**，提供单篇 SEO 状态矩阵、全站 SEO 缺口扫描、批量补齐缺失 Title/Description 及导出 CSV 诊断报告。

> [!NOTE]
> **模板语言说明**：主题内置的 114 套官方行业 JSON 模板与初始化向导示例数据目前以**中文文案和中文示例内容**为主。搭建纯英文或多语言海外站点时，所有模块、区块、暗黑模式与国际化工具均可完整使用，示例文案需自行替换或配合 AI 工具翻译。

### 5. 🔐 用户认证、内容权限与后台设置中心
- **完整前台认证体系**：内置独立登录、注册、找回密码、个人中心与前台投稿页面模板，支持「仅允许弹窗登录」模式、滑动/图形算术/阿里云验证码 2.0、邮箱注册验证码、QQ/GitHub/Google/微信社交登录及实名认证/账号注销申请流程。
- **访问控制**：支持游客全站或指定分类访问控制、VIP 分类访问控制，以及文章局部隐藏短代码（`[login_to_view]`、`[reply_to_view]`、`[code]`）。
- **22 个解耦设置选项卡**：通过 `企业主题设置` 统一管理全局样式、模型中心、顶部/页脚、文章/页面、个人中心装修、内容、公告、投稿、邮件 SMTP、AI 装修、高级、语言、国际化、优化、认证、授权、主题说明、插件推荐、备份恢复与装修修订。

### 6. 🔗 启灵生态协同（35 款左右生态插件按需联动）
主题自身保持通用独立，同时作为 **启灵生态（Qiling Ecosystem）** 的核心基座，可按需搭配启灵官方生态插件矩阵运行：

- **🌐 已提供国际化支持的 3 款核心开源插件（推荐出海与多语言站点搭配）**：
  - **[wujiit/qilingaitranslator](https://github.com/wujiit/qilingaitranslator)**：WordPress AI 多语言翻译与后端路由插件，提供多语言译文替换、模块字段解析与原生 Sitemap 协同；
  - **[wujiit/qilingshop](https://github.com/wujiit/qilingshop)**：WordPress 商城 / 实物 / 虚拟资源 / 发卡插件，提供主题专属商城装修模块接入、Web 端多语言商品叠加与 PayPal / Stripe 等全渠道支付；
  - **[wujiit/qilingsecurity](https://github.com/wujiit/qilingsecurity)**：WordPress 安全防护插件，提供主动 WAF、恶意代码查杀、GeoIP 地域封控、REST 路由隔离与 Redis 对象缓存。
- **🇨🇳 其他启灵生态插件（仅限中文用户）**：
  - 启灵生态还包含 **启灵社区 (`qibbs-community`)**、**启灵 GEO**、**启灵日志审计 (`qiling-audit-log`)**、**启灵统计 (`qiling-stat`)**、**启灵微信小程序 (`qilingminiapp`)**、**启灵内容安全 (`qilingcontentsecurity`)**、**启灵软件库**、**启灵播放器**、**启灵消息推送** 等 30 余款衍生与场景插件。**除上述 3 款插件外，其余生态插件当前均仅面向中文用户提供支持。**

---

## 🛠️ 运行环境要求 (Requirements)

主题在 `functions.php` 中内置了严格的 PHP 安全基线检测（防范 PHP < 8.2 高危安全漏洞），低于基线版本的运行环境将被兼容守护程序拦截：

| 环境项 | 最低要求 | 说明 |
| :--- | :--- | :--- |
| **WordPress** | `5.8+` | 已测试兼容至 `7.2` |
| **PHP 8.2** | `8.2.35+` | `style.css` 声明最低版本为 `8.2.35` |
| **PHP 8.3** | `8.3.36+` | 需满足对应安全补丁版本 |
| **PHP 8.4** | `8.4.27+` | 需满足对应安全补丁版本 |
| **PHP 8.5** | `8.5.12+` | 需满足对应安全补丁版本 |

---

## 📦 安装与使用 (Installation)

1. **安装主题**：
   将 `qiling` 目录上传至 WordPress 站点的 `/wp-content/themes/` 目录（或在 WordPress 后台 `外观 -> 主题 -> 添加` 上传主题压缩包）。
2. **启用主题**：
   在 `外观 -> 主题` 中启用 **启灵**。首次启用时会自动执行数据表迁移、刷新伪静态规则，并自动创建登录、注册、找回密码、个人中心页面。
3. **初始化配置**：
   - 可通过后台 **安装向导** 或 **模板中心** 快速导入行业布局；
   - 进入 **企业主题设置** 调整品牌主色、页头页脚、SEO、认证与国际化选项；
   - 如需深度二开定制，建议启用配套子主题 `qiling-child`，仅覆写最小粒度的 `template-parts/` 片段。

---

## 📂 目录结构 (Directory Structure)

```text
qiling/
├── style.css                   # 主题元信息与版本声明 (Version: 3.0.0, Requires PHP: 8.2.35)
├── functions.php               # 安全基线检查、常量定义与核心引导入口
├── header.php / footer.php     # 通用页头与页脚框架（内部拆分为 template-parts）
├── index.php / home.php / page.php / single.php / category.php / archive.php / search.php / author.php / 404.php
├── llms.txt                    # 面向 AI 检索的结构化站点说明
├── assets/                     # 前端与后台 CSS / JS 资源及图标资源
├── inc/
│   ├── admin/                  # 后台设置框架（Trait 解耦）、Meta Boxes、安装向导、模板中心、体检服务
│   ├── china/                  # 国内网络与本土合规优化特性
│   ├── core/                   # 认证服务、前端装修器、AI 编排、设计令牌、页面包、访问控制与核心 Helpers
│   ├── customizer/             # WordPress 外观自定义器扩展
│   ├── international/          # Cookie 合规 2.0、第三方代码管理与 RTL/多语言排版引擎
│   ├── modules/                # 模块注册表与 89 个前端功能模块实现
│   ├── seo/                    # SEO_Manager、Industry_Schema_Engine、SEO 健康检查
│   ├── template-center/        # 114 套官方行业 JSON 模板包
│   └── widgets/                # 侧边栏小工具
├── languages/                  # 9 种语言 .po / .mo 编译包及 qiling.pot 模板
├── sms/                        # 短信验证集成 SDK
├── template-parts/             # 可被子主题局部覆写的页面片段（header/footer/blog/single/search 等）
└── templates/                  # 128 个独立页面模板（认证、个人中心、行业落地页等）
```

---

## 📜 开源与授权协议说明

启灵全量开源代码供学习、体验与技术研究。实际建站与部署上线请遵循以下授权准则：

### 1. 👤 个人非营利自用（有限免费）
* **适用场景**：个人非营利技术博客、学习记录、个人作品集/在线简历、学生作业展示等纯自用且无商业盈利行为的场景。
* **使用要求**：必须完整保留前台页脚原作者版权标识与官网链接（例如：`Powered by 启灵` / `Theme by QiLing`），不得擅自修改、隐藏或删除。

### 2. 🎓 教育机构与公益组织（免费授权）
* **适用对象**：公立/非营利性学校、教育机构、非营利组织（NPO / NGO）、公益慈善基金会。
* **政策说明**：上述机构可免费使用，但仍需联系作者进行登记并获取正式的免费授权许可（授权过程完全免费）。

### 3. 💼 商业使用与营利行为（商业授权）
* **适用对象**：
  - 企业官网、个体工商户、商业品牌站；
  - 自由职业者/建站公司为客户提供外包建站与交付；
  - 具备任何营利性行为的个人站点（如：知识付费、个人卖课、带货商城、商业付费咨询等）；
  - 任何需要去除或修改前台页脚“启灵”版权标识的使用场景。
* **授权说明**：商业用途需购买商业授权，但是否购买**全凭自觉**。程序本身不做任何技术限制，不买也能正常使用；仅是不提供任何官方技术支持与售后服务。
* **商业权益**：尊享合法商用许可、去除版权、35 款左右专属生态插件库及官方 VIP 技术支持服务。

### 4. 🚫 严禁与限制行为
* **严禁转售/倒卖**：严禁将本项目（包含源码、修改版、打包衍生版）在任何平台进行二次倒卖、破解转售、捆绑销售或收费分发。
* **保护知识产权**：未经书面许可，不得擅自抹除或伪造作者与版权归属信息。

---

## ⚖️ 免责与法律声明

* **合法合规承诺**：启灵程序及生态插件仅供合法合规的技术研究、学习交流及正规企业与个人商业展示建站使用。
* **严禁非法用途**：严禁任何个人、组织或机构利用本项目及相关衍生程序从事任何违反中华人民共和国法律法规及服务器所在地法律政策的活动，包括但不限于：黄赌毒、电信诈骗、传销、非法集资、发布侵权盗版内容、网络黑灰产等任何违法违规站点。
* **责任独立自负**：使用者在使用本程序过程中所发布、传播、运营的全部内容与业务行为，均由使用者本人或实体承担全部法律后果与经济赔偿责任，与本项目作者、开发团队及贡献者无关。
* **无连带保证**：本项目作者不对任何因使用者违反法律法规或非合规运营导致的任何直接或间接行政处罚、法律诉讼、经济损失承担任何连带责任。若发现利用本程序从事违法违规活动，作者有权终止其授权并配合相关执法部门调查。

---

## 📞 商业授权与联系交流

* **作者**：Summer
* **邮箱**：`iticu@qq.com`
* **官网**：[https://www.jingxialai.com](https://www.jingxialai.com)
