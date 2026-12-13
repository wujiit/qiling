# QiLing Theme (`qiling`)

[简体中文](README.md) | [English](README.en.md)

<p align="center">
  <strong>A Modular, High-Performance Enterprise WordPress Theme with Frontend Visual Building, AI Decoration, and Built-In Internationalization</strong>
</p>

<p align="center">
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/Version-3.0.0-brightgreen?style=flat-square" alt="Version" /></a>
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/WordPress-5.8%2B%20(Tested%207.2)-21759B?style=flat-square&logo=wordpress&logoColor=white" alt="WordPress" /></a>
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/PHP-8.2.35%2B%20%7C%208.3%2B%20%7C%208.4%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP" /></a>
  <a href="https://www.gnu.org/licenses/gpl-2.0.html"><img src="https://img.shields.io/badge/License-GPLv2%20or%20later-orange?style=flat-square" alt="License" /></a>
  <a href="https://www.jingxialai.com"><img src="https://img.shields.io/badge/Author-Summer-blue?style=flat-square" alt="Author" /></a>
</p>

---

## 📖 Overview

**QiLing (`qiling`)** is a modular enterprise WordPress theme designed for corporate websites, product showcases, content portals, and cross-border sites. It also serves as the core foundation of the **QiLing Ecosystem**.

Built around a clean architecture combining modular section registration, a live frontend visual builder, and Trait-decoupled admin settings, QiLing ships with **89 reusable functional modules**, **128 page templates**, and **114 official JSON industry templates**, alongside a native dark mode system, unified SEO & Schema engine, an Internationalization Center, authentication/access-control workflows, and strict PHP 8.2+ security baseline enforcement.

---

## ✨ Key Features

### 1. 🧩 Modular Site Building & Frontend Visual Builder
- **89 Reusable Section Modules** (`inc/modules/modules/`): Covers hero banners, hero search, product showcases, case studies, pricing tables, FAQs, timelines, comparisons, charts, downloads, software rankings, video portals, GitHub activity feeds, and QiLingShop storefront blocks (`qiling-shop-*`).
- **Live Frontend Builder (`Frontend_Builder`)**: Visual page assembly with snapshot saving and revision rollback (`Builder_Revision_Manager`).
- **Page Packages**: Export, import, preview, and diagnose structured page module data (`_developer_starter_modules`).
- **AI Page Decoration (`AI Decorator`)**: Supports OpenAI-compatible AI connections with endpoint allowlist validation for generating page module layouts and localizing individual modules.

### 2. 🎨 Design System & Full Dark Mode
- **CSS Design Tokens**: Centralized tokens for brand colors, surfaces, text, borders, radii, and header/footer visual variables.
- **Dark Mode & Auto Scheduling**: Supports manual toggle, OS preference tracking (`prefers-color-scheme`), and visitor local sunrise/sunset scheduling, with smooth transitions and optional image dimming.
- **Mega Menu & Flexible Header/Footer**: Multiple header navigation layouts, transparent header mode, mobile slide-out drawer, and optional builder takeover for headers and footers.
- **Child-Theme Friendly (`qiling-child`)**: Supports granular partial overrides via `template-parts/` (e.g., `header/branding.php`, `footer/`, `single/`) so parent theme updates never overwrite site-specific customizations.

### 3. 🔍 Built-In SEO, Schema & Site Diagnostics
- **Unified `SEO_Manager`**: Centralizes `<head>` meta tags, `canonical`, `hreflang`, `x-default`, and Open Graph output, cooperating cleanly with multilingual plugins to avoid duplicate tags.
- **Industry Schema Engine (`Industry_Schema_Engine`)**: Outputs a unified `@graph` JSON-LD structure with site-wide organization/currency settings and page-level overrides (`Product`, `Article`, `FAQ`, `Course`, `Event`, `Service`, `Review`, `HowTo`, `JobPosting`).
- **Diagnostics & Performance**: Includes `Theme_Doctor_Service`, SEO health scanning, `Page_Performance_A11y_Auditor`, thumbnail optimization, and `llms.txt` support.

### 4. 🌐 Internationalization Center & Multilingual Support
- **9 Language Catalogs & Frontend RTL**: Includes `.po`/`.mo` files in `languages/` for `zh_CN`, `zh_TW`, `en_US`, `ja_JP`, `ko_KR`, `fr_FR`, `de_DE`, `es_ES`, and Arabic (`ar`) (text domain: `qiling`), plus `Typography_Engine` for frontend RTL styling without affecting `wp-admin`.
- **Cookie Compliance Center 2.0**: Classifies third-party scripts into 5 consent categories (`necessary`, `statistics`, `marketing`, `advertising`, `custom`) with regional presets (EU, UK, US, China, Cross-border), defers non-essential scripts until consent is granted, and provides `[qiling_cookie_settings]` to reopen consent preferences.
- **Multilingual SEO Diagnostics**: Integrates with **QiLing AI Translator (`qilingaitranslator`)** to display per-post SEO status matrices, scan site-wide SEO gaps, batch-fill missing SEO titles/descriptions, and export CSV diagnostic reports.

> [!NOTE]
> **Template Language Notice**: The 114 built-in industry JSON templates and setup wizard starter presets are currently authored in **Chinese** (demo copy and sample articles). For English-first or international websites, all 89 modules, blocks, dark mode, and internationalization tools work out of the box, while starter demo copy should be replaced or translated to match your target language.

### 5. 🔐 Authentication, Access Control & Theme Settings
- **Complete Auth Workflows**: Built-in templates for login, registration, password recovery, account center, and frontend post submission; supports modal-only login mode, slider/math/Aliyun 2.0 captcha, email registration codes, social login (QQ, GitHub, Google, WeChat), real-name verification, and account deletion requests.
- **Content & Role Gating**: Guest access restrictions (sitewide or per-category), VIP category gating, and content restriction shortcodes (`[login_to_view]`, `[reply_to_view]`, `[code]`).
- **22 Decoupled Settings Tabs**: Organized under `企业主题设置` (`qiling-settings`) covering design tokens, content models, header, footer, article, pages, account styling, content, announcements, submissions, SMTP, AI decoration, advanced, languages, internationalization, optimization, auth, license, documentation, recommended plugins, backup/restore, and builder revisions.

### 6. 🔗 QiLing Ecosystem Integration (~35 Companion Plugins)
QiLing Theme works cleanly on its own and serves as the foundation of the broader **QiLing Ecosystem**:

- **🌐 3 Internationalized Official Plugins (Recommended for Multilingual & Global Sites)**:
  - **[wujiit/qilingaitranslator](https://github.com/wujiit/qilingaitranslator)**: WordPress AI multilingual translation & backend routing plugin, providing content/module translation, glossary rules, and native sitemap integration;
  - **[wujiit/qilingshop](https://github.com/wujiit/qilingshop)**: WordPress e-commerce, physical/digital goods & license-key delivery plugin, featuring theme storefront modules, Web multilingual catalog overlay, and PayPal / Stripe support;
  - **[wujiit/qilingsecurity](https://github.com/wujiit/qilingsecurity)**: WordPress security & caching plugin, providing active WAF, malware scanning, GeoIP blocking, REST route isolation, and Redis object caching.
- **🇨🇳 Other Ecosystem Plugins (Chinese Users Only)**:
  - The wider QiLing Ecosystem also includes 30+ specialized plugins such as **QiBBS Community (`qibbs-community`)**, **QiLing GEO**, **QiLing Audit Log (`qiling-audit-log`)**, **QiLing Statistics (`qiling-stat`)**, **WeChat Mini Program (`qilingminiapp`)**, **Content Security (`qilingcontentsecurity`)**, software directory, media player, and notification push plugins. **Aside from the 3 internationalized plugins listed above, all other ecosystem plugins are currently intended for Chinese-language users only.**

---

## 🛠️ Requirements

`functions.php` enforces a strict PHP security baseline check (blocking PHP `< 8.2` via `developer_starter_is_php_secure()`):

| Requirement | Minimum Version | Notes |
| :--- | :--- | :--- |
| **WordPress** | `5.8+` | Tested up to `7.2` |
| **PHP 8.2** | `8.2.35+` | Minimum `Requires PHP` declared in `style.css` |
| **PHP 8.3** | `8.3.36+` | Patch baseline enforced |
| **PHP 8.4** | `8.4.27+` | Patch baseline enforced |
| **PHP 8.5** | `8.5.12+` | Patch baseline enforced |

---

## 📦 Installation & Quick Start

1. **Install the Theme**:
   Upload the `qiling` directory to `/wp-content/themes/` (or upload the `.zip` package via **Appearance -> Themes -> Add New** in `wp-admin`).
2. **Activate**:
   Activate **QiLing (`启灵`)** under **Appearance -> Themes**. On activation, the theme runs locked database migrations, queues rewrite rule flushing, and creates the default auth/account pages if missing.
3. **Configure**:
   - Use the **Setup Wizard** or **Template Center** to import starter layouts;
   - Configure design tokens, headers/footers, SEO, auth, and internationalization under **Theme Settings (`qiling-settings`)**;
   - For custom client modifications, activate the `qiling-child` child theme and override only minimal `template-parts/` fragments.

---

## 📂 Directory Structure

```text
qiling/
├── style.css                   # Theme header & metadata (Version: 3.0.0, Requires PHP: 8.2.35)
├── functions.php               # Security baseline check, constants & core bootstrap
├── header.php / footer.php     # Core header/footer wrappers delegating to template-parts/
├── index.php / home.php / page.php / single.php / category.php / archive.php / search.php / author.php / 404.php
├── llms.txt                    # Machine-readable site guidance for LLMs
├── assets/                     # Frontend & admin CSS/JS assets and icons
├── inc/
│   ├── admin/                  # Settings framework (Trait-based), Meta Boxes, Setup Wizard, Template Center, Theme Doctor
│   ├── china/                  # China-specific network & compliance optimizations
│   ├── core/                   # Auth services, Frontend Builder, AI orchestrator, Design Tokens, Page Packages, Access Control
│   ├── customizer/             # WordPress Customizer extensions
│   ├── international/          # Cookie Consent 2.0, Third-Party Code Manager & Typography/RTL Engine
│   ├── modules/                # Module registry & 89 modular section implementations
│   ├── seo/                    # SEO_Manager, Industry_Schema_Engine & SEO_Health_Check
│   ├── template-center/        # 114 official JSON industry template packages
│   └── widgets/                # Sidebar widgets
├── languages/                  # 9 locale .po/.mo catalogs & qiling.pot template
├── sms/                        # SMS verification SDK
├── template-parts/             # Granular template partials for child-theme overrides
└── templates/                  # 128 dedicated page templates (auth, account center, industry landing pages, etc.)
```

---

## 📜 Open-Source & Licensing Policy

The QiLing full source code is open for learning, evaluation, and technical research. For actual website deployment and production launch, please comply with the following licensing terms:

### 1. 👤 Personal Non-Profit Use (Limited Free)
* **Eligible Scenarios**: Personal non-profit technical blogs, study notes, personal portfolios/online resumes, student coursework showcases, and other strictly personal, non-commercial use cases.
* **Requirement**: You must keep the original author attribution and official website link intact in the frontend footer (e.g., `Powered by 启灵` / `Theme by QiLing`), and must not modify, hide, or remove it without authorization.

### 2. 🎓 Educational Institutions & Non-Profits (Free License)
* **Eligible Organizations**: Public or non-profit schools, educational institutions, non-profit organizations (NPO / NGO), and charitable foundations.
* **Policy**: Eligible institutions may use the software free of charge, provided they contact the author to register and obtain an official free license (the authorization process is completely free).

### 3. 💼 Commercial Use & For-Profit Operations (Commercial License)
* **Applicable Scenarios**:
  - Corporate websites, sole proprietorships, and commercial brand sites;
  - Freelancers or agencies building and delivering websites for clients;
  - Personal websites with any revenue-generating activity (e.g., paid content, online courses, e-commerce, paid consulting, etc.);
  - Any scenario requiring the removal or modification of the "QiLing / 启灵" footer attribution.
* **Licensing Note**: Commercial use requires a commercial license, though purchasing is **strictly on the honor system**. There are no technical restrictions—you can use it normally without buying one, just without any official technical support or after-sales service.
* **Commercial Benefits**: Legal commercial usage rights, footer attribution removal, access to the ~35 exclusive ecosystem plugin library, and official VIP technical support.

### 4. 🚫 Prohibited Actions
* **No Resale / Redistribution for Profit**: Reselling, redistributing cracked/modified versions, bundling, or charging for distribution of this project (including source code, modified versions, or derivative packages) on any platform is strictly prohibited.
* **Intellectual Property Protection**: Removing or forging author and copyright attribution without written permission is strictly forbidden.

---

## ⚖️ Disclaimer & Legal Notice

* **Lawful Compliance Commitment**: QiLing software and its ecosystem plugins are intended solely for lawful technical research, learning exchange, and legitimate corporate or personal website publishing.
* **Strict Prohibition of Illegal Use**: No individual, organization, or institution may use this project or any derivative works for activities that violate the laws and regulations of the People's Republic of China or the jurisdiction where the server is hosted—including, without limitation, pornography, gambling, drugs, telecom fraud, pyramid schemes, illegal fundraising, copyright infringement/piracy, or cyber gray/black-market operations.
* **Sole User Responsibility**: Users bear full legal liability and financial responsibility for all content published, transmitted, or operated using this software; the author, development team, and contributors assume no responsibility for user-operated content or business conduct.
* **No Joint Liability**: The author assumes no joint or several liability for any direct or indirect administrative penalties, lawsuits, or economic losses resulting from unlawful or non-compliant use. If any illegal activity using this software is discovered, the author reserves the right to terminate the license and cooperate with law enforcement investigations.

---

## 📞 Commercial Licensing & Contact

* **Author**: Summer
* **Email**: `iticu@qq.com`
* **Website**: [https://www.jingxialai.com](https://www.jingxialai.com)
