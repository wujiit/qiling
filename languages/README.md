# 启灵主题语言文件

主题的 text domain 是 `qiling`，翻译模板是 `qiling.pot`。

WordPress 加载主题目录内的本地 `.mo` 文件时，文件名必须只有 locale，例如 `en_US.mo`、`zh_CN.mo`。这与插件本地语言包常见的 `textdomain-locale.mo` 命名不同；主题文件若命名为 `qiling-en_US.mo`，`load_theme_textdomain( 'qiling', ... )` 不会从本目录按预期找到它。

PO 源文件与 MO 编译文件统一使用 locale 文件名，例如 `en_US.po` 编译为 `en_US.mo`。前台多语言内容模式也通过 `qiling` text domain 加载同一组 locale 文件。
