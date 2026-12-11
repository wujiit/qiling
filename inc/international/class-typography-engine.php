<?php
/**
 * 国际化多语言排版字体引擎。
 *
 * @package Developer_Starter
 */

namespace Developer_Starter\International;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 显式启用时为多语言环境提供轻量级字型排版支持。
 */
class Typography_Engine {

    /**
     * 开关配置项。
     */
    const OPTION_ENABLE = 'international_typography_enable';

    /**
     * 排版模式配置项。
     */
    const OPTION_MODE = 'international_typography_mode';

    /**
     * Constructor.
     */
    public function __construct() {
        add_filter( 'language_attributes', array( $this, 'filter_language_attributes' ), 20, 2 );
        add_filter( 'body_class', array( $this, 'filter_body_class' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ), 30 );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_rtl_replacements' ), 999 );
        add_filter( 'style_loader_tag', array( $this, 'filter_style_loader_tag_for_translate_js' ), 20, 4 );
    }

    /**
     * 排版引擎是否启用。
     *
     * @return bool
     */
    public function is_enabled() {
        return '1' === (string) $this->get_option( self::OPTION_ENABLE, '' );
    }

    /**
     * 当前前台请求是否处于 RTL 语言上下文（仅作用于前台，不影响后台）。
     *
     * @return bool
     */
    public function is_rtl_context() {
        if ( is_admin() ) {
            return false;
        }

        if ( $this->is_enabled() ) {
            $configured_mode = $this->get_configured_mode();
            if ( 'rtl' === $configured_mode ) {
                return true;
            }
            if ( 'auto' !== $configured_mode ) {
                return false;
            }
        }

        if ( function_exists( 'is_rtl' ) && is_rtl() ) {
            return true;
        }

        $frontend_lang = function_exists( 'developer_starter_get_current_frontend_lang' )
            ? sanitize_key( (string) developer_starter_get_current_frontend_lang() )
            : '';
        if ( '' !== $frontend_lang && 'rtl' === $this->map_language_to_mode( $frontend_lang ) ) {
            return true;
        }

        $locale = strtolower( str_replace( '_', '-', $this->get_current_locale() ) );
        if ( '' !== $locale && 'rtl' === $this->map_language_to_mode( $locale ) ) {
            return true;
        }

        return false;
    }

    /**
     * 判断当前请求是否应激活前台排版与方向类。
     *
     * LTR 站点仅在后台开启开关时生效；RTL 前台上下文自动生效。
     *
     * @return bool
     */
    private function should_activate() {
        if ( is_admin() ) {
            return false;
        }

        return $this->is_enabled() || $this->is_rtl_context();
    }

    /**
     * 为前台 RTL 语言上下文补齐 <html> 的 dir="rtl" 属性。
     *
     * @param string $output  Existing language attributes string.
     * @param string $doctype Document type.
     * @return string
     */
    public function filter_language_attributes( $output, $doctype = 'html' ) {
        unset( $doctype );

        if ( ! $this->is_rtl_context() ) {
            return $output;
        }

        if ( preg_match( '/\bdir\s*=\s*["\']rtl["\']/i', $output ) ) {
            return $output;
        }

        if ( preg_match( '/\bdir\s*=\s*["\'][^"\']*["\']/i', $output ) ) {
            return (string) preg_replace( '/\bdir\s*=\s*["\'][^"\']*["\']/i', 'dir="rtl"', $output, 1 );
        }

        return trim( (string) $output ) . ' dir="rtl"';
    }

    /**
     * 向 body 添加排版辅助类名。
     *
     * @param array<int,string> $classes Body classes.
     * @return array<int,string>
     */
    public function filter_body_class( $classes ) {
        if ( ! $this->should_activate() ) {
            return $classes;
        }

        $mode      = $this->get_effective_mode();
        $direction = $this->get_direction_for_mode( $mode );
        $locale    = $this->get_current_locale();

        $classes[] = 'qiling-i18n-typography';
        $classes[] = 'qiling-typography-mode-' . sanitize_html_class( $this->get_configured_mode() );
        $classes[] = 'qiling-lang-' . sanitize_html_class( $mode );
        $classes[] = 'qiling-dir-' . sanitize_html_class( $direction );

        if ( '' !== $locale ) {
            $classes[] = 'qiling-locale-' . sanitize_html_class( str_replace( '_', '-', strtolower( $locale ) ) );
        }

        return array_values( array_unique( array_filter( $classes ) ) );
    }

    /**
     * 加载前台字体排版样式表。
     *
     * @return void
     */
    public function enqueue_styles() {
        if ( ! $this->should_activate() ) {
            return;
        }

        $file = QILING_DIR . '/assets/css/international-typography.css';
        $ver  = file_exists( $file ) ? (string) filemtime( $file ) : QILING_VERSION;

        wp_enqueue_style(
            'developer-starter-international-typography',
            QILING_ASSETS . '/css/international-typography.css',
            array( 'qiling-main' ),
            $ver
        );
    }

    /**
     * 为所有已入队的主题前台样式自动挂载 WordPress 标准 RTL 替换（*-rtl.css / *-rtl.min.css）。
     *
     * 仅作用于前台且仅在目标 RTL 文件实际存在时生效；LTR 站点零额外开销。
     *
     * @return void
     */
    public function register_frontend_rtl_replacements() {
        if ( is_admin() || ! function_exists( 'wp_styles' ) ) {
            return;
        }

        $wp_styles = wp_styles();
        if ( ! $wp_styles || empty( $wp_styles->queue ) || ! defined( 'QILING_ASSETS' ) || ! defined( 'QILING_DIR' ) ) {
            return;
        }

        $assets_css_url = trailingslashit( QILING_ASSETS ) . 'css/';
        $assets_css_dir = trailingslashit( QILING_DIR ) . 'assets/css/';
        $excluded       = array(
            'admin.css',
            'admin-account-deletion.css',
            'editor-style.css',
            'frontend-builder.css',
            'international-typography.css',
        );

        foreach ( (array) $wp_styles->queue as $handle ) {
            if ( empty( $wp_styles->registered[ $handle ] ) ) {
                continue;
            }

            $style = $wp_styles->registered[ $handle ];
            if ( empty( $style->src ) || ! is_string( $style->src ) ) {
                continue;
            }

            $src_no_query = strtok( $style->src, '?' );
            if ( false === $src_no_query || 0 !== strpos( $src_no_query, $assets_css_url ) ) {
                continue;
            }

            $rel = ltrim( substr( $src_no_query, strlen( $assets_css_url ) ), '/' );
            if ( '' === $rel || 0 === strpos( $rel, 'vendor/' ) || in_array( $rel, $excluded, true ) ) {
                continue;
            }

            if ( preg_match( '/-rtl(?:\.min)?\.css$/i', $rel ) ) {
                continue;
            }

            $is_min = ( '.min.css' === substr( $rel, -8 ) );
            if ( $is_min ) {
                $rtl_rel = substr( $rel, 0, -8 ) . '-rtl.min.css';
            } elseif ( '.css' === substr( $rel, -4 ) ) {
                $rtl_rel = substr( $rel, 0, -4 ) . '-rtl.css';
            } else {
                continue;
            }

            if ( file_exists( $assets_css_dir . $rtl_rel ) ) {
                wp_style_add_data( $handle, 'rtl', 'replace' );
                if ( $is_min ) {
                    wp_style_add_data( $handle, 'suffix', '.min' );
                }
            }
        }

        if ( $this->is_rtl_context() ) {
            $wp_styles->text_direction = 'rtl';
        }
    }

    /**
     * 在纯前端 translate_js 模式下，为支持 RTL 替换的样式标签附带 LTR/RTL 切换地址。
     *
     * @param string $html   Link tag HTML.
     * @param string $handle Stylesheet handle.
     * @param string $href   Stylesheet URL.
     * @param string $media  Media attribute.
     * @return string
     */
    public function filter_style_loader_tag_for_translate_js( $html, $handle, $href, $media ) {
        unset( $media );

        if ( is_admin() || ! function_exists( 'wp_styles' ) ) {
            return $html;
        }

        $switch_mode = function_exists( 'developer_starter_get_frontend_language_switch_mode' )
            ? (string) developer_starter_get_frontend_language_switch_mode()
            : '';
        if ( 'translate_js' !== $switch_mode ) {
            return $html;
        }

        $wp_styles = wp_styles();
        if ( ! $wp_styles || empty( $wp_styles->registered[ $handle ] ) ) {
            return $html;
        }

        $style = $wp_styles->registered[ $handle ];
        if ( empty( $style->extra['rtl'] ) || 'replace' !== $style->extra['rtl'] ) {
            return $html;
        }

        $parts       = explode( '?', (string) $href, 2 );
        $base_href   = $parts[0];
        $query       = isset( $parts[1] ) ? '?' . $parts[1] : '';
        $has_min_sfx = ! empty( $style->extra['suffix'] ) && '.min' === $style->extra['suffix'];

        if ( preg_match( '/-rtl(?:\.min)?\.css$/i', $base_href ) ) {
            $rtl_href = $href;
            $ltr_href = preg_replace( '/-rtl(\.min)?\.css$/i', '$1.css', $base_href ) . $query;
        } elseif ( $has_min_sfx && '.min.css' === substr( $base_href, -8 ) ) {
            $ltr_href = $href;
            $rtl_href = substr( $base_href, 0, -8 ) . '-rtl.min.css' . $query;
        } elseif ( '.css' === substr( $base_href, -4 ) ) {
            $ltr_href = $href;
            $rtl_href = substr( $base_href, 0, -4 ) . '-rtl.css' . $query;
        } else {
            return $html;
        }

        $attrs = sprintf(
            ' data-qiling-ltr-href="%s" data-qiling-rtl-href="%s"',
            esc_attr( $ltr_href ),
            esc_attr( $rtl_href )
        );

        return (string) preg_replace( '/\s*\/?>$/', $attrs . '$0', $html, 1 );
    }

    /**
     * 获取配置的排版模式。
     *
     * @return string
     */
    private function get_configured_mode() {
        $mode = (string) $this->get_option( self::OPTION_MODE, 'auto' );
        return in_array( $mode, array( 'auto', 'zh', 'en', 'ja', 'ko', 'rtl' ), true ) ? $mode : 'auto';
    }

    /**
     * 自动配置模式下解析当前生效的排版模式。
     *
     * @return string zh, en, ja, ko, or rtl.
     */
    private function get_effective_mode() {
        if ( $this->is_enabled() ) {
            $mode = $this->get_configured_mode();
            if ( 'auto' !== $mode ) {
                return $mode;
            }
        }

        if ( function_exists( 'is_rtl' ) && is_rtl() ) {
            return 'rtl';
        }

        $frontend_lang = function_exists( 'developer_starter_get_current_frontend_lang' )
            ? sanitize_key( (string) developer_starter_get_current_frontend_lang() )
            : '';
        if ( '' !== $frontend_lang ) {
            $mode_from_lang = $this->map_language_to_mode( $frontend_lang );
            if ( '' !== $mode_from_lang ) {
                return $mode_from_lang;
            }
        }

        $locale = strtolower( str_replace( '_', '-', $this->get_current_locale() ) );
        if ( '' !== $locale ) {
            $mode_from_locale = $this->map_language_to_mode( $locale );
            if ( '' !== $mode_from_locale ) {
                return $mode_from_locale;
            }
        }

        return 'zh';
    }

    /**
     * 将语言或地区编码映射为对应的排版模式。
     *
     * @param string $language Language code or locale.
     * @return string
     */
    private function map_language_to_mode( $language ) {
        $language = strtolower( str_replace( '_', '-', trim( (string) $language ) ) );
        if ( '' === $language ) {
            return '';
        }

        $primary = strtok( $language, '-' );
        if ( false === $primary ) {
            $primary = $language;
        }

        if ( in_array( $primary, array( 'ar', 'arabic', 'fa', 'farsi', 'persian', 'he', 'iw', 'hebrew', 'ur', 'urdu', 'ps', 'pashto', 'sd', 'sindhi', 'ug', 'uyghur' ), true ) ) {
            return 'rtl';
        }
        if ( in_array( $primary, array( 'zh', 'cn', 'chinese' ), true ) ) {
            return 'zh';
        }
        if ( in_array( $primary, array( 'ja', 'jp', 'japanese' ), true ) ) {
            return 'ja';
        }
        if ( in_array( $primary, array( 'ko', 'kr', 'korean' ), true ) ) {
            return 'ko';
        }
        if ( in_array( $primary, array( 'en', 'fr', 'de', 'es', 'it', 'pt', 'nl', 'pl', 'ru', 'tr', 'vi', 'id', 'ms' ), true ) ) {
            return 'en';
        }

        return '';
    }

    /**
     * 获取排版模式的文字书写方向（LTR/RTL）。
     *
     * @param string $mode Typography mode.
     * @return string
     */
    private function get_direction_for_mode( $mode ) {
        return 'rtl' === $mode ? 'rtl' : 'ltr';
    }

    /**
     * 获取当前语言地区编码。
     *
     * @return string
     */
    private function get_current_locale() {
        if ( function_exists( 'determine_locale' ) ) {
            return (string) determine_locale();
        }

        return function_exists( 'get_locale' ) ? (string) get_locale() : '';
    }

    /**
     * 安全读取主题配置选项。
     *
     * @param string $key Option key.
     * @param mixed  $default Default value.
     * @return mixed
     */
    private function get_option( $key, $default = '' ) {
        if ( function_exists( 'developer_starter_get_option' ) ) {
            return developer_starter_get_option( $key, $default );
        }

        $options = get_option( 'developer_starter_options', array() );
        if ( is_array( $options ) && array_key_exists( $key, $options ) ) {
            return $options[ $key ];
        }

        return $default;
    }
}
