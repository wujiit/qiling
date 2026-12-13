<?php
/**
 * Frontend Builder - 前台页面模块可视化编辑
 *
 * @package Developer_Starter
 */

namespace Developer_Starter\Core;

use Developer_Starter\Modules\Module_Manager;
use WP_Admin_Bar;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Frontend_Builder {

    const NONCE_ACTION = 'qiling_frontend_builder_nonce';
    const MAX_BUILDER_PAYLOAD_BYTES = 1048576;
    const MAX_BUILDER_MODULES = 60;
    const MAX_BUILDER_MODULE_DATA_BYTES = 131072;

    /**
     * @var Builder_Data_Service|null
     */
    private $builder_data_service = null;

    /**
     * @var Frontend_Builder_Assets_Service|null
     */
    private $assets_service = null;

    /**
     * @var Frontend_Builder_Library_Service|null
     */
    private $library_service = null;

    /**
     * @var Frontend_Builder_QilingShop_Service|null
     */
    private $qilingshop_service = null;

    /**
     * @var Frontend_Builder_Modules_Service|null
     */
    private $modules_service = null;

    /**
     * @var Frontend_Builder_Snapshot_Service|null
     */
    private $snapshot_service = null;

    public function __construct() {
        // no-cache 由 functions.php 的统一策略入口负责，避免多处重复定义/覆盖。
        add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 100 );
        add_filter( 'body_class', array( $this, 'add_builder_body_class' ) );
        add_filter( 'query_vars', array( $this, 'register_builder_query_vars' ) );
        add_filter( 'redirect_canonical', array( $this, 'disable_canonical_redirect_for_builder' ), 10, 2 );
        add_action( 'init', array( $this, 'disable_external_redirects_for_builder_request' ), 1000 );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 200 );
        add_action( 'wp_footer', array( $this, 'render_builder_panel' ), 1000 );

        add_action( 'wp_ajax_qiling_frontend_builder_get_schema', array( $this, 'ajax_get_module_schema' ) );
        add_action( 'wp_ajax_qiling_frontend_builder_get_library_template', array( $this, 'ajax_get_library_template' ) );
        add_action( 'wp_ajax_qiling_frontend_builder_render_module_preview', array( $this, 'ajax_render_module_preview' ) );
        add_action( 'wp_ajax_qiling_frontend_builder_render_preview', array( $this, 'ajax_render_preview' ) );
        add_action( 'wp_ajax_qiling_frontend_builder_save_modules', array( $this, 'ajax_save_modules' ) );
        add_action( 'wp_ajax_qiling_frontend_builder_get_snapshots', array( $this, 'ajax_get_snapshots' ) );
        add_action( 'wp_ajax_qiling_frontend_builder_restore_snapshot', array( $this, 'ajax_restore_snapshot' ) );
    }

    /**
     * 注册前台装修查询参数，避免被 WordPress 规范化重定向剥离。
     *
     * @param array<int,string> $vars query vars
     * @return array<int,string>
     */
    public function register_builder_query_vars( $vars ) {
        if ( ! is_array( $vars ) ) {
            $vars = array();
        }

        if ( ! in_array( 'qiling_builder', $vars, true ) ) {
            $vars[] = 'qiling_builder';
        }

        return $vars;
    }

    /**
     * 前台装修模式下禁用 canonical 重定向，防止 ?qiling_builder=1 被 301 清理。
     *
     * @param string|false $redirect_url redirect url
     * @param string       $requested_url requested url
     * @return string|false
     */
    public function disable_canonical_redirect_for_builder( $redirect_url, $requested_url ) {
        unset( $requested_url );

        if ( is_admin() || wp_doing_ajax() ) {
            return $redirect_url;
        }

        $builder_flag = '';
        if ( isset( $_GET['qiling_builder'] ) ) {
            $builder_flag = sanitize_text_field( wp_unslash( (string) $_GET['qiling_builder'] ) );
        } else {
            $builder_flag = (string) get_query_var( 'qiling_builder', '' );
        }

        if ( $builder_flag === '1' ) {
            return false;
        }

        return $redirect_url;
    }

    /**
     * 前台装修请求下禁用外部多语言插件的前台 301 跳转，避免首页参数被清理。
     *
     * @return void
     */
    public function disable_external_redirects_for_builder_request() {
        if ( is_admin() || wp_doing_ajax() ) {
            return;
        }

        $builder_flag = isset( $_GET['qiling_builder'] )
            ? sanitize_text_field( wp_unslash( (string) $_GET['qiling_builder'] ) )
            : '';
        if ( $builder_flag !== '1' ) {
            return;
        }

        global $xb_aifanyi_translator;
        if ( is_object( $xb_aifanyi_translator ) ) {
            remove_action(
                'template_redirect',
                array( $xb_aifanyi_translator, 'xb_aifanyi_redirect_to_language_url' )
            );
            remove_filter(
                'redirect_canonical',
                array( $xb_aifanyi_translator, 'xb_aifanyi_disable_canonical_redirect_for_multilingual_request' ),
                20
            );
        }
    }

    /**
     * 前台装修模式下显式禁用页面缓存（兼容常见缓存插件约定常量）
     *
     * @return void
     */
    public function disable_page_cache() {
        if ( ! self::is_builder_mode() || ! function_exists( '\developer_starter_define_no_cache_constants' ) ) {
            return;
        }

        \developer_starter_define_no_cache_constants();
    }

    /**
     * 前台装修模式下输出 no-cache 响应头
     *
     * @return void
     */
    public function send_no_cache_headers() {
        if ( ! self::is_builder_mode() ) {
            return;
        }

        if ( function_exists( '\developer_starter_apply_no_cache_headers' ) ) {
            \developer_starter_apply_no_cache_headers( 'builder' );
            return;
        }

        nocache_headers();
    }

    /**
     * 装修 AJAX 返回禁缓存头
     *
     * @return void
     */
    private function send_no_cache_response_headers() {
        if ( function_exists( '\developer_starter_apply_no_cache_headers' ) ) {
            \developer_starter_apply_no_cache_headers( 'builder-ajax' );
            return;
        }

        nocache_headers();
    }

    /**
     * 前台装修模式下给 body 打标，避免依赖 JS 才切换布局
     *
     * @param array<int,string> $classes classes
     * @return array<int,string>
     */
    public function add_builder_body_class( $classes ) {
        if ( self::is_builder_mode() ) {
            $classes[] = 'qfb-builder-mode';
        }
        return $classes;
    }

    /**
     * 当前请求是否为前台装修模式
     *
     * @return bool
     */
    public static function is_builder_mode() {
        if ( is_admin() || wp_doing_ajax() ) {
            return false;
        }

        if ( ! is_singular( 'page' ) ) {
            return false;
        }

        $builder_flag = isset( $_GET['qiling_builder'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['qiling_builder'] ) ) : '';
        if ( $builder_flag !== '1' ) {
            return false;
        }

        $post_id = get_queried_object_id();
        if ( $post_id <= 0 ) {
            return false;
        }

        return self::current_user_can_use_builder( $post_id );
    }

    /**
     * 当前用户是否允许使用前台装修（仅管理员）
     *
     * @param int $post_id post id
     * @return bool
     */
    private static function current_user_can_use_builder( $post_id = 0 ) {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
            return false;
        }

        return true;
    }

    /**
     * @param int|null $post_id post id
     * @return bool
     */
    private function can_edit_current_page( &$post_id = null ) {
        $post_id = get_queried_object_id();
        if ( $post_id <= 0 || ! is_singular( 'page' ) ) {
            return false;
        }
        return self::current_user_can_use_builder( $post_id );
    }

    /**
     * 获取当前前台请求 URL（不依赖 get_permalink，减少首页规范化跳转干扰）。
     *
     * @param string $fallback fallback url
     * @return string
     */
    private function get_current_frontend_request_url( $fallback = '' ) {
        if ( is_admin() ) {
            return (string) $fallback;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
        if ( $request_uri !== '' ) {
            if ( function_exists( 'developer_starter_build_raw_home_url' ) ) {
                return (string) developer_starter_build_raw_home_url( $request_uri );
            }

            return (string) home_url( $request_uri );
        }

        return (string) $fallback;
    }

    /**
     * 后台工具条添加「前台装修」入口
     *
     * @param WP_Admin_Bar $admin_bar admin bar
     * @return void
     */
    public function add_admin_bar_menu( $admin_bar ) {
        if ( ! is_user_logged_in() || is_admin() ) {
            return;
        }

        $post_id = 0;
        if ( ! $this->can_edit_current_page( $post_id ) ) {
            return;
        }

        $base_url = get_permalink( $post_id );
        $base_url = $this->get_current_frontend_request_url( $base_url );
        if ( ! $base_url ) {
            return;
        }

        $base_url = remove_query_arg( array( 'qiling_builder', 'page_id' ), $base_url );

        $is_builder_mode = self::is_builder_mode();
        $builder_url = $is_builder_mode
            ? $base_url
            : add_query_arg(
                array(
                    'qiling_builder' => '1',
                    'page_id'        => (int) $post_id,
                ),
                $base_url
            );

        $admin_bar->add_node(
            array(
                'id'    => 'qiling_frontend_builder',
                'title' => $is_builder_mode ? __( '退出前台装修', 'qiling' ) : __( '前台装修', 'qiling' ),
                'href'  => esc_url( $builder_url ),
                'meta'  => array(
                    'class' => 'qiling-frontend-builder-toolbar',
                ),
            )
        );
    }

    /**
     * 前台装修模式资源
     *
     * @return void
     */
    public function enqueue_assets() {
        if ( ! self::is_builder_mode() ) {
            return;
        }

        $post_id = get_queried_object_id();
        if ( $post_id <= 0 ) {
            return;
        }

        $css_file = trailingslashit( QILING_DIR ) . 'assets/css/frontend-builder.css';
        $ai_service_js_file = trailingslashit( QILING_DIR ) . 'assets/js/ai-builder-service.js';
        $js_file  = trailingslashit( QILING_DIR ) . 'assets/js/frontend-builder.js';
        $css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : QILING_VERSION;
        $ai_service_js_ver = file_exists( $ai_service_js_file ) ? (string) filemtime( $ai_service_js_file ) : QILING_VERSION;
        $js_ver   = file_exists( $js_file ) ? (string) filemtime( $js_file ) : QILING_VERSION;

        wp_enqueue_style(
            'qiling-frontend-builder',
            QILING_ASSETS . '/css/frontend-builder.css',
            array(),
            $css_ver
        );

        $advanced_css_file = trailingslashit( QILING_DIR ) . 'assets/css/module-advanced-styles.css';
        if ( file_exists( $advanced_css_file ) ) {
            wp_enqueue_style(
                'developer-starter-module-advanced-styles',
                QILING_ASSETS . '/css/module-advanced-styles.css',
                array( 'qiling-frontend-builder' ),
                (string) filemtime( $advanced_css_file )
            );
        }

        $module_css_mode = sanitize_key( (string) developer_starter_get_option( 'module_css_load_mode', 'single' ) );
        $module_css_mode = in_array( $module_css_mode, array( 'single', 'split' ), true ) ? $module_css_mode : 'single';

        if ( 'single' === $module_css_mode ) {
            $modules_css_file = trailingslashit( QILING_DIR ) . 'assets/css/modules.css';
            if ( is_file( $modules_css_file ) ) {
                wp_enqueue_style(
                    'developer-starter-modules',
                    QILING_ASSETS . '/css/modules.css',
                    array( 'qiling-frontend-builder' ),
                    (string) filemtime( $modules_css_file )
                );
            }
        } else {
            // Builder 可随时新增任意模块，分包模式需加载全部独立模块文件供即时预览。
            $module_css_dir = trailingslashit( QILING_DIR ) . 'assets/css/modules-split/';
            $module_css_uri = trailingslashit( QILING_ASSETS ) . 'css/modules-split/';
            $module_css_files = glob( $module_css_dir . '*.css' );
            if ( is_array( $module_css_files ) ) {
                sort( $module_css_files, SORT_STRING );
                foreach ( $module_css_files as $module_css_file ) {
                    $module_css_name = basename( $module_css_file, '.css' );
                    if ( '' === $module_css_name || '_' === substr( $module_css_name, 0, 1 ) || ! is_file( $module_css_file ) ) {
                        continue;
                    }
                    wp_enqueue_style(
                        'developer-starter-builder-module-' . sanitize_key( $module_css_name ),
                        $module_css_uri . basename( $module_css_file ),
                        array( 'qiling-frontend-builder' ),
                        (string) filemtime( $module_css_file )
                    );
                }
            }
        }


        $data_source = 'theme';
        $modules = $this->get_builder_modules_for_post( $post_id, $data_source );
        $shop_only = ( $data_source === 'qilingshop' );
        $available_modules = $this->get_library_service()->get_available_modules( $shop_only );
        $module_manager = Module_Manager::get_instance();
        $module_metadata_taxonomy = method_exists( $module_manager, 'get_module_metadata_taxonomy' )
            ? $module_manager->get_module_metadata_taxonomy()
            : array();
        $my_library_templates = $this->get_library_service()->filter_templates_by_source(
            $this->get_library_service()->get_my_library_templates(),
            $shop_only
        );
        $module_dependencies = $this->get_assets_service()->get_module_dependencies();
        $required_external_assets = $this->get_assets_service()->get_required_external_assets_for_modules( $modules, $module_dependencies );
        $external_asset_urls = $this->get_assets_service()->get_external_asset_urls();
        $external_asset_versions = method_exists( $this->get_assets_service(), 'get_external_asset_versions' )
            ? $this->get_assets_service()->get_external_asset_versions()
            : array(
                'swiper' => '12.0.3',
                'chart'  => '2.7.2',
            );
        $ai_builder_config = class_exists( '\Developer_Starter\Core\AI_Decorator' )
            ? AI_Decorator::get_instance()->get_client_config( $post_id )
            : array( 'enabled' => false );
        $ai_builder_available = ! empty( $ai_builder_config['enabled'] );
        $ai_builder_supported = ! $shop_only;
        $ai_max_modules = isset( $ai_builder_config['defaultMaxModules'] )
            ? max( 1, min( 10, absint( $ai_builder_config['defaultMaxModules'] ) ) )
            : 10;
        if ( ! $ai_builder_supported ) {
            $ai_builder_config['enabled'] = false;
        }
        $swiper_asset_version = ! empty( $external_asset_versions['swiper'] ) ? (string) $external_asset_versions['swiper'] : '12.0.3';
        $chart_asset_version  = ! empty( $external_asset_versions['chart'] ) ? (string) $external_asset_versions['chart'] : '2.7.2';
        $page_settings = class_exists( '\Developer_Starter\Core\AI_Decorator' )
            ? AI_Decorator::get_instance()->get_post_page_settings( $post_id )
            : array();
        $page_templates = $this->get_page_template_choices();
        $footer_presets = $this->get_footer_preset_choices();
        $page_visual_presets = $this->get_page_visual_preset_choices();
        $page_visual_fields = $this->get_page_visual_field_definitions();
        $page_visual_preset_vars = $this->get_page_visual_preset_vars();
        $page_visual_resolved = $this->get_page_visual_resolved_context( $post_id );
        $design_system = class_exists( '\Developer_Starter\Core\Design_Tokens' )
            ? Design_Tokens::get_client_payload()
            : array();
        $content_models = class_exists( '\Developer_Starter\Core\Content_Model_Center' )
            ? Content_Model_Center::get_client_payload()
            : array();
        $dynamic_data = class_exists( '\Developer_Starter\Core\Dynamic_Data_Manager' )
            ? Dynamic_Data_Manager::get_instance()->get_client_payload()
            : array();

        if ( ! empty( $required_external_assets['swiper'] ) ) {
            if ( ! wp_style_is( 'swiper', 'enqueued' ) && ! wp_style_is( 'swiper', 'done' ) ) {
                wp_enqueue_style( 'swiper', $external_asset_urls['swiperCss'], array(), $swiper_asset_version );
            }
            if ( ! wp_script_is( 'swiper', 'enqueued' ) && ! wp_script_is( 'swiper', 'done' ) ) {
                wp_enqueue_script( 'swiper', $external_asset_urls['swiperJs'], array(), $swiper_asset_version, true );
            }
        }

        if (
            ! empty( $required_external_assets['chart'] )
            && ! wp_script_is( 'chart-js', 'enqueued' )
            && ! wp_script_is( 'chart-js', 'done' )
        ) {
            wp_enqueue_script( 'chart-js', $external_asset_urls['chartJs'], array(), $chart_asset_version, true );
        }

        wp_enqueue_script(
            'qiling-ai-builder-service',
            QILING_ASSETS . '/js/ai-builder-service.js',
            array( 'jquery' ),
            $ai_service_js_ver,
            false
        );

        wp_enqueue_script(
            'qiling-frontend-builder',
            QILING_ASSETS . '/js/frontend-builder.js',
            array( 'qiling-ai-builder-service', 'jquery', 'jquery-ui-sortable' ),
            $js_ver,
            true
        );

        wp_localize_script(
            'qiling-frontend-builder',
            'qilingFrontendBuilderData',
            array(
                'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
                'nonce'            => wp_create_nonce( self::NONCE_ACTION ),
                'postId'           => $post_id,
                'builderMode'      => 1,
                'dataSource'       => $data_source,
                'modules'          => $modules,
                'pageSettings'     => $page_settings,
                'pageTemplates'    => $page_templates,
                'footerPresets'    => $footer_presets,
                'pageVisualPresets'=> $page_visual_presets,
                'pageVisualFields' => $page_visual_fields,
                'pageVisualPresetVars' => $page_visual_preset_vars,
                'pageVisualResolved' => $page_visual_resolved,
                'designSystem'     => $design_system,
                'contentModels'    => $content_models,
                'dynamicData'      => $dynamic_data,
                'availableModules' => $available_modules,
                'moduleMetadataTaxonomy' => $module_metadata_taxonomy,
                'myLibraryTemplates'=> $my_library_templates,
                'templateAction'   => 'qiling_frontend_builder_get_library_template',
                'limits'           => array(
                    'maxPayloadBytes'    => self::MAX_BUILDER_PAYLOAD_BYTES,
                    'maxModules'         => self::MAX_BUILDER_MODULES,
                    'maxModuleDataBytes' => self::MAX_BUILDER_MODULE_DATA_BYTES,
                ),
                'aiBuilder'        => $ai_builder_config,
                'externalAssets'   => array(
                    'urls'               => $external_asset_urls,
                    'moduleDependencies' => $module_dependencies,
                    'required'           => $required_external_assets,
                ),
                'texts'            => array(
                    'loading'            => __( '加载中...', 'qiling' ),
                    'selectModuleTip'    => __( '请选择左侧模块后进行设置', 'qiling' ),
                    'saveSuccess'        => __( '已保存，正在刷新预览...', 'qiling' ),
                    'saveFailed'         => __( '保存失败，请重试', 'qiling' ),
                    'schemaLoadFailed'   => __( '模块配置加载失败', 'qiling' ),
                    'templateLoading'    => __( '正在加载模板内容...', 'qiling' ),
                    'templateLoadFailed' => __( '模板加载失败，请稍后重试', 'qiling' ),
                    'invalidRepeaterJson'=> __( 'JSON 格式错误，请检查后再保存', 'qiling' ),
                    'previewFailed'      => __( '实时预览失败，请稍后重试', 'qiling' ),
                    'unsaved'            => __( '有未保存修改', 'qiling' ),
                    'saved'              => __( '当前内容已保存', 'qiling' ),
                    'placeholderSuffix'  => __( '（正在生成实时预览）', 'qiling' ),
                    'addAction'          => __( '添加', 'qiling' ),
                    'libraryEmpty'       => __( '模块库为空，请检查模块是否正常加载。', 'qiling' ),
                    'noLibraryMatch'     => __( '没有匹配的模块，请换个关键词。', 'qiling' ),
                    'pageEmpty'          => __( '暂无模块，请先从左侧模块库添加。', 'qiling' ),
                    'dragSort'           => __( '拖拽排序', 'qiling' ),
                    'settingsAction'     => __( '设置', 'qiling' ),
                    'duplicateAction'    => __( '复制', 'qiling' ),
                    'deleteAction'       => __( '删除', 'qiling' ),
                    'switchYes'          => __( '是', 'qiling' ),
                    'switchNo'           => __( '否', 'qiling' ),
                    'currentValue'       => __( '当前值：', 'qiling' ),
                    'enabledLabel'       => __( '启用', 'qiling' ),
                    'galleryPlaceholder' => __( '多个URL用英文逗号分隔', 'qiling' ),
                    'repeaterItemPrefix' => __( '项目 #', 'qiling' ),
                    'repeaterEmpty'      => __( '暂无项目，请点击“添加项目”。', 'qiling' ),
                    'repeaterAdd'        => __( '添加项目', 'qiling' ),
                    'mediaUrlPlaceholder'=> __( '请输入媒体URL', 'qiling' ),
                    'colorPlaceholder'   => __( '#ffffff 或 linear-gradient(...)', 'qiling' ),
                    'tokenApply'         => __( '快速颜色选择', 'qiling' ),
                    'tokenApplied'       => __( '已选择快捷颜色', 'qiling' ),
                    'tokenShadowSmall'   => __( '小阴影', 'qiling' ),
                    'tokenShadowMedium'  => __( '中阴影', 'qiling' ),
                    'tokenShadowLarge'   => __( '大阴影', 'qiling' ),
                    'tokenCardRadius'    => __( '卡片圆角', 'qiling' ),
                    'tokenButtonRadius'  => __( '按钮圆角', 'qiling' ),
                    'tokenInputRadius'   => __( '输入框圆角', 'qiling' ),
                    'tokenSectionPadding'=> __( '区块间距', 'qiling' ),
                    'tokenContainerWidth'=> __( '容器宽度', 'qiling' ),
                    'tokenPrimaryColor'  => __( '主色', 'qiling' ),
                    'tokenSecondaryColor'=> __( '辅助', 'qiling' ),
                    'tokenAccentColor'   => __( '点缀', 'qiling' ),
                    'tokenTextColor'     => __( '正文', 'qiling' ),
                    'tokenMutedColor'    => __( '弱化', 'qiling' ),
                    'tokenHeadingColor'  => __( '标题', 'qiling' ),
                    'tokenBackgroundColor'=> __( '背景', 'qiling' ),
                    'tokenCardColor'     => __( '卡片', 'qiling' ),
                    'tokenSurfaceAltColor'=> __( '浅区块', 'qiling' ),
                    'tokenBorderColor'   => __( '边框', 'qiling' ),
                    'dynamicDataLabel'   => __( '动态数据', 'qiling' ),
                    'dynamicDataStatic'  => __( '静态内容', 'qiling' ),
                    'dynamicDataApplied' => __( '已绑定动态数据，预览已更新。', 'qiling' ),
                    'dynamicDataCleared' => __( '已改回静态内容。', 'qiling' ),
                    'designSummaryTitle' => __( '全局样式', 'qiling' ),
                    'libraryFilterAll'   => __( '全部', 'qiling' ),
                    'myLibraryEmpty'     => __( '后台“我的模版库”暂无数据，请先在后台页面装修中保存模版。', 'qiling' ),
                    'templateTypeMissing'=> __( '该模版对应的模块已不存在，无法添加。', 'qiling' ),
                    'externalAssetLoadFailed' => __( '模块依赖资源加载失败，部分预览效果可能不可用。', 'qiling' ),
                    'settingsPanelTitle' => __( '模块设置', 'qiling' ),
                     'settingsPanelDesc'  => __( '调整当前模块的内容和外观，不会影响其他页面。', 'qiling' ),
                    'pageSettingsEntry' => __( '页面设置', 'qiling' ),
                    'pageSettingsPanelTitle' => __( '页面设置', 'qiling' ),
                     'pageSettingsPanelDesc' => __( '管理当前页面的模板、页头和专属风格。', 'qiling' ),
                    'pageTitleLabel' => __( '页面标题', 'qiling' ),
                    'pageTemplateLabel' => __( '页面模板', 'qiling' ),
                    'pageFooterPresetNone' => __( '不指定预设', 'qiling' ),
                    'pageHideHeaderLabel' => __( '隐藏页面头部', 'qiling' ),
                    'pageTransparentHeaderLabel' => __( '启用透明头部', 'qiling' ),
                    'pageTransparentHeaderDesc' => __( '首屏覆盖在 Banner 上，系统会按首屏明暗自动选择菜单文字色；也可在页面视觉预设中手动指定。', 'qiling' ),
                    'pageScrollRevealLabel' => __( '启用滚动动效', 'qiling' ),
                    'pageBasicSectionTitle' => __( '基础设置', 'qiling' ),
                    'pageDesignSectionTitle' => __( '当前页单独风格', 'qiling' ),
                    'pagePaletteSectionTitle' => __( '页面配色', 'qiling' ),
                    'pageDarkPaletteSectionTitle' => __( '页面暗色模式', 'qiling' ),
                    'pageStructureSectionTitle' => __( '页面圆角与动效', 'qiling' ),
                    'pageTypographySectionTitle' => __( '页面排版', 'qiling' ),
                    'pageLayoutSectionTitle' => __( '页面布局', 'qiling' ),
                    'pageComponentSectionTitle' => __( '页面组件样式', 'qiling' ),
                     'pageDesignHelp' => __( '设置仅对当前页面生效，留空则使用全站样式。', 'qiling' ),
                     'pageDarkPaletteSectionHelp' => __( '设置仅在当前页面的暗色模式下生效，留空则使用全站方案。', 'qiling' ),
                     'pageStructureSectionHelp' => __( '设置当前页面的圆角和动效，留空则使用全站方案。', 'qiling' ),
                    'pageDesignSummaryTitle' => __( '当前页覆盖概览', 'qiling' ),
                    'pageDesignSummaryActive' => __( '当前页已单独调整 %d 项', 'qiling' ),
                    'pageDesignSummaryEmpty' => __( '当前页还没有单独设置，正在跟随全站。', 'qiling' ),
                    'pageDesignSectionCount' => __( '已改 %d 项', 'qiling' ),
                    'pageDesignSectionClean' => __( '当前跟随全站', 'qiling' ),
                    'pageDesignResetAll' => __( '恢复本页跟随全站', 'qiling' ),
                    'pageDesignResetGroup' => __( '清空本组', 'qiling' ),
                    'pageDesignResetAllDone' => __( '当前页已恢复跟随全站，保存后正式生效。', 'qiling' ),
                     'pageDesignResetGroupDone' => __( '已清空当前分组，保存后将使用全站样式。', 'qiling' ),
                    'pageDesignPreviewApplied' => __( '页面设计已同步到当前预览，保存后会正式生效。', 'qiling' ),
                    'pageVisualPresetAuto' => __( '按当前页面模板自动匹配', 'qiling' ),
                    'pageVisualStyleSectionTitle' => __( '页面视觉预设', 'qiling' ),
                    'pageVisualStyleHelp' => __( '这里控制当前页顶部、底部、波浪和按钮的基础搭配；下方字段可直接在前台细调。', 'qiling' ),
                    'pageVisualStyleModeLabel' => __( '视觉模式', 'qiling' ),
                    'pageVisualStyleModeInherit' => __( '跟随页面模板预设', 'qiling' ),
                    'pageVisualStyleModeGlobal' => __( '强制跟随全站默认', 'qiling' ),
                    'pageVisualStyleModeCustom' => __( '启用当前页面视觉预设', 'qiling' ),
                    'pageVisualStylePresetLabel' => __( '基础预设', 'qiling' ),
                    'pageVisualHydratePreset' => __( '填充预设值', 'qiling' ),
                    'pageVisualClearCustom' => __( '清空细调', 'qiling' ),
                    'pageVisualPresetValueLabel' => __( '当前预设值', 'qiling' ),
                    'pageVisualPreviewApplied' => __( '页面视觉风格已同步到当前预览，保存后会正式生效。', 'qiling' ),
                    'pageVisualPresetRequired' => __( '请先选择一个基础预设，再填充预设值。', 'qiling' ),
                     'pageSettingInherited' => __( '留空则使用全站设置', 'qiling' ),
                     'pageTypographySectionHelp' => __( '设置当前页面的正文、标题、按钮和导航排版，留空则使用全站设置。', 'qiling' ),
                    'pageSettingLayoutHelp' => __( '当前页想单独改容器宽度、区块间距和布局模式，就在这里改。', 'qiling' ),
                     'pageComponentSectionHelp' => __( '调整当前页面的组件外观，不会影响全站设置。', 'qiling' ),
                    'governanceCardTitle' => __( '作用层级', 'qiling' ),
                    'governanceGlobalLabel' => __( '站点级', 'qiling' ),
                    'governancePageLabel' => __( '页面级', 'qiling' ),
                    'governanceModuleLabel' => __( '模块级', 'qiling' ),
                    'pageGovernanceGlobalDesc' => __( '全局设计先决定整站默认外观，当前页默认跟它走。', 'qiling' ),
                     'pageGovernancePageDesc' => __( '设置仅对当前页面生效，留空则使用全站设置。', 'qiling' ),
                    'pageGovernanceModuleDesc' => __( '如果某个模块还要特殊一点，再去模块设置里单独改。', 'qiling' ),
                    'pageGovernanceNote' => __( '普通做法：先定全站，再定当前页，最后只对少数模块做局部微调。', 'qiling' ),
                    'moduleGovernanceGlobalDesc' => __( '全局设计先给这个模块一个默认基线。', 'qiling' ),
                     'moduleGovernancePageDesc' => __( '当前页面的专属风格会应用到此模块。', 'qiling' ),
                    'moduleGovernanceModuleDesc' => __( '这里的设置只改当前模块，最适合做局部强调。', 'qiling' ),
                     'moduleGovernanceNote' => __( '留空则使用当前页面和全站设置。', 'qiling' ),
                     'moduleLegacyBridgeNote' => __( '当前模块的公共样式设置集中在此面板。', 'qiling' ),
                     'moduleVisualTip' => __( '设置仅影响当前模块；留空字段则使用页面或全站设置。', 'qiling' ),
                    'moduleVisualAdvancedPrimaryDesc' => __( '用于图标、标签、链接和局部高亮，不是标题文字颜色。', 'qiling' ),
                    'moduleVisualAdvancedAccentDesc' => __( '用于第二强调色和部分悬停状态。', 'qiling' ),
                    'moduleVisualAdvancedBackgroundDesc' => __( '控制整个当前模块区块的背景。', 'qiling' ),
                    'moduleVisualAdvancedTitleColor' => __( '标题颜色', 'qiling' ),
                    'moduleVisualAdvancedTitleColorDesc' => __( '控制当前模块主标题和兼容的标题链接。', 'qiling' ),
                    'moduleVisualAdvancedSubtitleColor' => __( '副标题颜色', 'qiling' ),
                    'moduleVisualAdvancedSubtitleColorDesc' => __( '控制主标题下方的副标题和说明。', 'qiling' ),
                    'moduleVisualAdvancedTextColor' => __( '正文颜色', 'qiling' ),
                    'moduleVisualAdvancedTextColorDesc' => __( '控制普通段落、列表和摘要文字。', 'qiling' ),
                    'moduleVisualAdvancedButtonDesc' => __( '控制当前模块实心主按钮的背景。', 'qiling' ),
                    'moduleVisualAdvancedButtonText' => __( '按钮文字', 'qiling' ),
                    'moduleVisualAdvancedButtonTextDesc' => __( '控制主按钮正常状态的文字颜色。', 'qiling' ),
                    'moduleVisualAdvancedButtonHoverDesc' => __( '控制鼠标移到主按钮上时的背景。', 'qiling' ),
                    'moduleVisualAdvancedButtonHoverText' => __( '按钮悬停文字', 'qiling' ),
                    'moduleVisualAdvancedButtonHoverTextDesc' => __( '控制鼠标移到主按钮上时的文字颜色。', 'qiling' ),
                    'moduleVisualAdvancedCardDesc' => __( '控制当前模块内卡片的背景。', 'qiling' ),
                    'moduleVisualAdvancedCardBorderDesc' => __( '控制当前模块内卡片的边框。', 'qiling' ),
                    'moduleVisualClear' => __( '清空模块视觉', 'qiling' ),
                     'moduleVisualCleared' => __( '已清空当前模块视觉设置，保存后将使用页面样式。', 'qiling' ),
                    'aiPanelTitle'       => __( 'AI装修', 'qiling' ),
                     'aiPanelDesc'        => __( '支持优化当前页面、所选模块和 SEO 信息。', 'qiling' ),
                    'aiButton'           => __( 'AI装修', 'qiling' ),
                    'aiBackButton'       => __( '返回设置', 'qiling' ),
                    'aiScopeNotice'      => __( '当前工具用于当前单页或当前选中的模块，可同步生成当前页面 SEO 建议。', 'qiling' ),
                    'aiDesignContextTip' => __( '生成时会优先沿用当前全局样式，保持模块颜色、圆角、阴影和区块间距一致。', 'qiling' ),
                    'aiContentModelContextTip' => __( '生成时会参考已启用的内容模型，优先匹配服务、产品、案例、团队、门店、资源等可复用结构。', 'qiling' ),
                    'contentModelSummaryTitle' => __( '内容模型', 'qiling' ),
                    'aiUnavailable'      => __( 'AI 装修尚未配置完成，请先到主题设置中启用并配置连接。', 'qiling' ),
                    'aiServiceUnavailable' => __( 'AI 服务未加载，请刷新后重试。', 'qiling' ),
                    'aiPromptLabel'      => __( '装修需求', 'qiling' ),
                    'aiPromptPlaceholder'=> __( '例如：优化当前首页，面向软件服务公司，风格现代可信。保留可用内容，强化首屏卖点、服务能力、客户案例、CTA 和 SEO 标题描述。', 'qiling' ),
                    'aiPromptRecipeLabel'=> __( '快捷需求', 'qiling' ),
                    'aiPromptRecipeTip'  => __( '点一下会追加到装修需求里', 'qiling' ),
                     'aiPromptRecipeApplied' => __( '快捷需求已添加。', 'qiling' ),
                    'aiPromptRecipeHero' => __( '首屏转化', 'qiling' ),
                    'aiPromptRecipeHeroText' => __( '重做当前单页的首屏与转化路径：突出核心卖点、适用人群、信任背书和明确 CTA，保留当前可用内容，不要生成整站。', 'qiling' ),
                    'aiPromptRecipeConversion' => __( '成交路径', 'qiling' ),
                    'aiPromptRecipeConversionText' => __( '优化当前页面的成交路径：强化服务或产品价值、客户案例、常见问题、咨询入口和按钮文案，让模块顺序更利于转化。', 'qiling' ),
                    'aiPromptRecipeInternational' => __( '国际化落地', 'qiling' ),
                    'aiPromptRecipeInternationalText' => __( '优化成面向海外用户的国际化落地页基础：标题短句、卖点直接、CTA 清晰，SEO 标题和描述适合英文搜索，保留中文品牌调性。', 'qiling' ),
                    'aiPromptRecipeVisual' => __( '视觉统一', 'qiling' ),
                    'aiPromptRecipeVisualText' => __( '统一页面视觉：沿用当前全局设计令牌，减少杂色，统一按钮、卡片、间距、圆角和阴影，让页面更专业、更利于阅读。', 'qiling' ),
                    'aiPromptRecipeModule' => __( '当前模块', 'qiling' ),
                     'aiPromptRecipeModuleText' => __( '仅优化当前模块，保留信息结构，强化标题、描述、按钮文案和视觉节奏。', 'qiling' ),
                    'aiPromptHistoryLabel' => __( '最近需求', 'qiling' ),
                    'aiPromptHistoryTip' => __( '只保存在当前浏览器，方便反复微调。', 'qiling' ),
                    'aiPromptHistoryClear' => __( '清空', 'qiling' ),
                    'aiPromptHistoryDelete' => __( '删除', 'qiling' ),
                    'aiPromptHistoryUntitled' => __( '未命名需求', 'qiling' ),
                    'aiPromptHistoryModuleCount' => __( '%d 个候选模块', 'qiling' ),
                    'aiPromptHistoryRestored' => __( '已恢复最近需求。', 'qiling' ),
                    'aiPromptHistoryDeleted' => __( '已删除该需求。', 'qiling' ),
                    'aiPromptHistoryCleared' => __( '已清空最近需求。', 'qiling' ),
                    'aiModuleBundleLabel'=> __( '模块组合', 'qiling' ),
                    'aiModuleBundleTip'  => __( '按页面目标快速勾选候选模块', 'qiling' ),
                    'aiModuleBundleLanding' => __( '落地页', 'qiling' ),
                    'aiModuleBundleService' => __( '服务页', 'qiling' ),
                    'aiModuleBundleProduct' => __( '产品页', 'qiling' ),
                    'aiModuleBundleContent' => __( '内容页', 'qiling' ),
                    'aiModuleBundleLocal' => __( '本地门店', 'qiling' ),
                    'aiModuleBundleClear' => __( '清空', 'qiling' ),
                    'aiModuleBundleApplied' => __( '已选择 %d 个候选模块。', 'qiling' ),
                    'aiModuleBundleCleared' => __( '已清空候选模块。', 'qiling' ),
                    'aiModuleBundleEmpty' => __( '没有找到适合该组合的候选模块，请手动选择。', 'qiling' ),
                    'aiReadinessTitle'  => __( '生成前自检', 'qiling' ),
                    'aiReadinessReady'  => __( '可以生成草稿', 'qiling' ),
                    'aiReadinessBlocking' => __( '%d 项需要处理', 'qiling' ),
                    'aiReadinessWarning'=> __( '%d 项建议确认', 'qiling' ),
                    'aiReadinessPrompt' => __( '需求', 'qiling' ),
                    'aiReadinessPromptOk' => __( '已输入 %d 字', 'qiling' ),
                    'aiReadinessPromptShort' => __( '建议再补充目标、人群和风格。', 'qiling' ),
                    'aiReadinessPromptMissing' => __( '还没填写装修需求。', 'qiling' ),
                    'aiReadinessModules'=> __( '模块', 'qiling' ),
                    'aiReadinessModulesMissing' => __( '还没选择候选模块。', 'qiling' ),
                    'aiReadinessConnection' => __( '连接', 'qiling' ),
                    'aiReadinessConnectionDefault' => __( '将使用后台默认连接。', 'qiling' ),
                    'aiReadinessModel'  => __( '模型', 'qiling' ),
                    'aiReadinessModelDefault' => __( '将使用连接默认模型。', 'qiling' ),
                    'aiReadinessPending'=> __( '待应用', 'qiling' ),
                    'aiReadinessPendingExists' => __( '已有生成结果待应用或放弃。', 'qiling' ),
                    'aiReadinessPendingEmpty' => __( '当前没有待应用结果。', 'qiling' ),
                    'aiReviewTitle'     => __( '应用前验收', 'qiling' ),
                    'aiReviewReady'     => __( '可以应用', 'qiling' ),
                    'aiReviewWarning'   => __( '%d 项建议确认', 'qiling' ),
                    'aiReviewError'     => __( '%d 项需要处理', 'qiling' ),
                    'aiReviewResult'    => __( '结果', 'qiling' ),
                    'aiReviewResultOk'  => __( 'AI 结果结构完整。', 'qiling' ),
                    'aiReviewResultInvalid' => __( '结果不完整，建议放弃后重试。', 'qiling' ),
                    'aiReviewModuleStructure' => __( '模块结构', 'qiling' ),
                    'aiReviewModuleCountOk' => __( '已生成 %d 个模块。', 'qiling' ),
                    'aiReviewModuleMissing' => __( '未生成可用模块。', 'qiling' ),
                    'aiReviewModuleChange' => __( '模块变化', 'qiling' ),
                    'aiReviewModuleChangeOk' => __( '已检测到模块变化。', 'qiling' ),
                    'aiReviewModuleChangeNone' => __( '模块结构变化很小，请确认是否符合预期。', 'qiling' ),
                    'aiReviewSeo'       => __( 'SEO', 'qiling' ),
                    'aiReviewSeoOk'     => __( '已包含 SEO 标题或描述。', 'qiling' ),
                    'aiReviewSeoMissing'=> __( '未检测到 SEO 建议，可应用后手动补充。', 'qiling' ),
                    'aiReviewCta'       => __( '转化', 'qiling' ),
                    'aiReviewCtaOk'     => __( '已检测到 CTA 或联系转化词。', 'qiling' ),
                    'aiReviewCtaMissing'=> __( '未检测到明显 CTA，应用前建议确认。', 'qiling' ),
                    'aiReviewDesign'    => __( '视觉', 'qiling' ),
                    'aiReviewDesignOk'  => __( '已包含页面设计建议。', 'qiling' ),
                    'aiReviewDesignInherited' => __( '未包含页面设计覆盖，将沿用当前全局视觉。', 'qiling' ),
                    'aiReviewModuleType'=> __( '模块类型', 'qiling' ),
                    'aiReviewModuleTypeOk' => __( '模块类型保持不变。', 'qiling' ),
                    'aiReviewModuleTypeChanged' => __( '模块类型不一致，建议放弃后重试。', 'qiling' ),
                    'aiReviewModuleContent' => __( '模块内容', 'qiling' ),
                    'aiReviewModuleContentOk' => __( '已检测到字段变化。', 'qiling' ),
                    'aiReviewModuleContentSame' => __( '未检测到明显内容变化。', 'qiling' ),
                    'aiReviewGuardrail' => __( '安全', 'qiling' ),
                    'aiReviewGuardrailOk' => __( '仍处于待应用状态，确认后才会修改页面。', 'qiling' ),
                    'aiConnectionLabel'  => __( 'AI 连接', 'qiling' ),
                    'aiModelLabel'       => __( '模型', 'qiling' ),
                    'aiModuleLabel'      => __( '候选模块', 'qiling' ),
                    'aiModuleSearch'     => __( '搜索模块名称...', 'qiling' ),
                    'aiGenerate'         => __( '生成/优化当前单页', 'qiling' ),
                    'aiOptimizeModule'   => __( '优化当前模块', 'qiling' ),
                    'aiGenerating'       => __( '正在生成当前单页草稿，请稍候…', 'qiling' ),
                    'aiModuleOptimizing' => __( '正在优化当前模块，请稍候…', 'qiling' ),
                    'aiPlanning'         => __( '正在规划页面结构，请稍候…', 'qiling' ),
                    'aiPlanFailed'       => __( '页面规划失败，请重试。', 'qiling' ),
                    'aiPlanEmpty'        => __( '未规划出可用模块，请调整需求或候选模块后重试。', 'qiling' ),
                    'aiPlanSuccess'      => __( '页面规划完成，开始逐模块生成…', 'qiling' ),
                    'aiGeneratingStep'   => __( '正在逐模块生成草稿：', 'qiling' ),
                    'aiModuleFailed'     => __( '模块生成失败，请重试。', 'qiling' ),
                    'aiNoSelectedModule' => __( '请先在页面结构中选中一个模块，再使用当前模块优化。', 'qiling' ),
                    'aiModuleApplySuccess' => __( '当前模块已优化，请确认预览后保存。', 'qiling' ),
                    'aiModuleRetrying'   => __( '模块生成失败，正在自动重试：', 'qiling' ),
                    'aiPartialApply'     => __( '生成过程中出现问题，已先应用当前拿到的草稿内容，请检查后再保存。', 'qiling' ),
                    'aiUndoLastChange'   => __( '撤回本次修改', 'qiling' ),
                    'aiUndoSuccess'      => __( '已撤回到修改前，请确认预览后保存。', 'qiling' ),
                    'aiPendingReady'     => __( '草稿已生成，请查看差异后应用。', 'qiling' ),
                    'aiPendingDiscarded' => __( '已放弃本次生成结果，页面未被改动。', 'qiling' ),
                    'aiPendingApplyFailed' => __( '结果应用失败，请放弃后重试。', 'qiling' ),
                    'aiPendingApplySuccess' => __( '结果已应用，请确认预览后保存。', 'qiling' ),
                    'aiDiffModuleTitle'  => __( '模块结果待应用', 'qiling' ),
                    'aiDiffPageTitle'    => __( '单页结果待应用', 'qiling' ),
                    'aiDiffIntro'        => __( '草稿还没有改动页面，确认后才会应用。', 'qiling' ),
                    'aiApplyPending'     => __( '应用 AI 结果', 'qiling' ),
                    'aiDiscardPending'   => __( '放弃结果', 'qiling' ),
                    'aiDiffPageTemplate' => __( '页面模板', 'qiling' ),
                    'aiDiffHideHeader'   => __( '隐藏页面标题', 'qiling' ),
                    'aiDiffTransparentHeader' => __( '透明头部', 'qiling' ),
                    'aiDiffScrollReveal' => __( '滚动动效', 'qiling' ),
                    'aiDiffSeo'          => __( 'SEO 建议', 'qiling' ),
                    'aiDiffDesign'       => __( '页面设计', 'qiling' ),
                    'aiDiffUnknownModule'=> __( '未知模块', 'qiling' ),
                    'aiDiffModuleInvalid'=> __( '模块结果不完整，建议放弃后重试。', 'qiling' ),
                    'aiDiffTargetModule' => __( '目标模块：%d', 'qiling' ),
                    'aiDiffModuleTypeChanged' => __( '模块类型变化：', 'qiling' ),
                    'aiDiffModuleFieldsChanged' => __( '模块字段变化：', 'qiling' ),
                    'aiDiffModuleCount'  => __( '模块数量：', 'qiling' ),
                    'aiDiffAddedModules' => __( '新增模块：', 'qiling' ),
                    'aiDiffRemovedModules' => __( '删除模块：', 'qiling' ),
                    'aiDiffReplacedModules' => __( '替换模块：', 'qiling' ),
                    'aiDiffChangedModules' => __( '修改模块：', 'qiling' ),
                    'aiDiffPageSettings' => __( '页面设置：', 'qiling' ),
                    'aiDiffNoMajorChange'=> __( '没有检测到明显字段变化。', 'qiling' ),
                    'aiDiffFieldCount'   => __( '(%d 项)', 'qiling' ),
                    'aiDiffFieldCountPlain' => __( '%d 项', 'qiling' ),
                    'aiMissingPrompt'    => __( '请先输入装修需求。', 'qiling' ),
                    'aiMissingModules'   => __( '请先选择候选模块。', 'qiling' ),
                    'aiDisallowedSitePrompt' => __( '在线 AI 整站生成已关闭。请改为生成当前单页，或选中单个模块后做模块优化。', 'qiling' ),
                    'aiTooManyModules'   => sprintf(
                        /* translators: %d: max module count */
                        __( '候选模块最多选择 %d 个。', 'qiling' ),
                        $ai_max_modules
                    ),
                    'aiReplaceConfirm'   => __( 'AI 会先生成待应用草稿，确认应用时会替换当前页面模块列表。是否继续？', 'qiling' ),
                    'aiApplySuccess'     => __( '草稿已应用到当前页面，请确认预览后保存。', 'qiling' ),
                    'aiGenerateFailed'   => __( '生成失败，请重试。', 'qiling' ),
                    'aiSelectedSuffix'   => sprintf(
                        /* translators: %d: max module count */
                        __( '/%d', 'qiling' ),
                        $ai_max_modules
                    ),
                    'pageSettingsPending'=> __( '页面模板与头部设置会在保存后一起生效。', 'qiling' ),
                    'snapshotHistory'    => __( '保存历史', 'qiling' ),
                    'snapshotLoadFailed' => __( '保存历史加载失败', 'qiling' ),
                    'snapshotEmpty'      => __( '暂无保存历史。每次保存前都会自动生成一份快照。', 'qiling' ),
                    'snapshotRestore'    => __( '恢复', 'qiling' ),
                    'snapshotRestoring'  => __( '正在恢复保存历史...', 'qiling' ),
                    'snapshotRestoreSuccess' => __( '已恢复保存历史，正在刷新预览...', 'qiling' ),
                    'snapshotRestoreFailed' => __( '恢复保存历史失败，请重试', 'qiling' ),
                    'snapshotRestoreConfirm' => __( '确定恢复到这次保存前的状态吗？当前状态会先生成一份新快照。', 'qiling' ),
                    'builderPayloadTooLarge' => __( '装修数据过大，请减少模块或复杂内容后再试。', 'qiling' ),
                    'builderTooManyModules' => sprintf(
                        /* translators: %d: max builder module count */
                        __( '当前页面模块超过上限（最多 %d 个），请减少模块后再保存或预览。', 'qiling' ),
                        self::MAX_BUILDER_MODULES
                    ),
                    'builderModuleDataTooLarge' => __( '某个模块的数据过大，请减少该模块中的列表项、图片或长文本后再试。', 'qiling' ),
                    'pageDesignPresetInherited' => __( '跟随全局预设', 'qiling' ),
                    'quickColorBlack' => __( '黑色', 'qiling' ),
                    'quickColorWhite' => __( '白色', 'qiling' ),
                    'quickColorGray' => __( '灰色', 'qiling' ),
                    'quickColorRed' => __( '红色', 'qiling' ),
                    'quickColorOrange' => __( '橙色', 'qiling' ),
                    'quickColorYellow' => __( '黄色', 'qiling' ),
                    'quickColorGreen' => __( '绿色', 'qiling' ),
                    'quickColorCyan' => __( '青色', 'qiling' ),
                    'quickColorBlue' => __( '蓝色', 'qiling' ),
                    'quickColorPurple' => __( '紫色', 'qiling' ),
                    'quickColorPink' => __( '粉色', 'qiling' ),
                    'quickColorBorderLight' => __( '浅边框', 'qiling' ),
                    'componentButtonLabel' => __( '按钮', 'qiling' ),
                    'componentCardLabel' => __( '卡片', 'qiling' ),
                    'componentFormLabel' => __( '表单', 'qiling' ),
                    'componentPostCardLabel' => __( '文章卡片', 'qiling' ),
                    'hiddenBadge' => __( '已隐藏', 'qiling' ),
                    'showOption' => __( '恢复', 'qiling' ),
                    'hideOption' => __( '隐藏', 'qiling' ),
                    'pickColor' => __( '选择颜色', 'qiling' ),
                    'desktopLabel' => __( '桌面', 'qiling' ),
                    'tabletLabel' => __( '平板', 'qiling' ),
                    'mobileLabel' => __( '手机', 'qiling' ),
                    'directionLabel' => __( '方向', 'qiling' ),
                    'fontSizeLabel' => __( '字号', 'qiling' ),
                    'colorLabel' => __( '颜色', 'qiling' ),
                    'fontWeightLabel' => __( '字重', 'qiling' ),
                    'defaultOption' => __( '默认', 'qiling' ),
                    'lineHeightLabel' => __( '行高', 'qiling' ),
                    'hoverTextColorLabel' => __( '悬停文字颜色', 'qiling' ),
                    'advancedStyleTip' => __( '这是模块样式的统一入口；旧公共样式已经并到这里，后续直接在这里调整就行。', 'qiling' ),
                    'titleTypographyLabel' => __( '模块主标题排版', 'qiling' ),
                    'subtitleTypographyLabel' => __( '模块副标题排版', 'qiling' ),
                    'textTypographyLabel' => __( '模块正文排版', 'qiling' ),
                    'buttonTypographyLabel' => __( '模块行动按钮文字排版', 'qiling' ),
                    'marginLabel' => __( '外边距', 'qiling' ),
                    'topLabel' => __( '上', 'qiling' ),
                    'rightLabel' => __( '右', 'qiling' ),
                    'bottomLabel' => __( '下', 'qiling' ),
                    'leftLabel' => __( '左', 'qiling' ),
                    'paddingLabel' => __( '内边距', 'qiling' ),
                    'backgroundBorderLabel' => __( '背景与边框', 'qiling' ),
                    'backgroundColorLabel' => __( '背景颜色 / 渐变', 'qiling' ),
                    'backgroundImageLabel' => __( '背景图片 URL', 'qiling' ),
                    'backgroundSizeLabel' => __( '背景尺寸', 'qiling' ),
                    'backgroundPositionLabel' => __( '背景位置', 'qiling' ),
                    'bgCenter' => __( '居中', 'qiling' ),
                    'bgTopCenter' => __( '顶部居中', 'qiling' ),
                    'bgBottomCenter' => __( '底部居中', 'qiling' ),
                    'bgLeftCenter' => __( '左侧居中', 'qiling' ),
                    'bgRightCenter' => __( '右侧居中', 'qiling' ),
                    'backgroundRepeatLabel' => __( '背景重复', 'qiling' ),
                    'borderWidthLabel' => __( '边框宽度', 'qiling' ),
                    'borderStyleLabel' => __( '边框样式', 'qiling' ),
                    'borderColorLabel' => __( '边框颜色', 'qiling' ),
                    'radiusLabel' => __( '圆角', 'qiling' ),
                    'radiusValueLabel' => __( '半径', 'qiling' ),
                    'shadowStateLabel' => __( '阴影与状态', 'qiling' ),
                    'defaultShadowLabel' => __( '默认阴影', 'qiling' ),
                    'hoverShadowLabel' => __( '悬停阴影', 'qiling' ),
                    'hoverBackgroundLabel' => __( '悬停背景色', 'qiling' ),
                    'hoverBorderLabel' => __( '悬停边框色', 'qiling' ),
                    'hoverTitleLabel' => __( '悬停标题色', 'qiling' ),
                    'advancedVisibilityTip' => __( '暂时隐藏会保留模块的全部内容和样式设置，可随时恢复。', 'qiling' ),
                    'moduleStatusLabel' => __( '模块状态', 'qiling' ),
                    'inheritVisibleOption' => __( '默认显示', 'qiling' ),
                    'temporarilyHiddenOption' => __( '暂时隐藏（保留全部设置）', 'qiling' ),
                    'moduleVisualModeFollow' => __( '跟随页面风格', 'qiling' ),
                    'moduleVisualModeLight' => __( '使用浅色模块', 'qiling' ),
                    'moduleVisualModeDark' => __( '使用深色模块', 'qiling' ),
                    'moduleVisualModeAccent' => __( '使用强调色模块', 'qiling' ),
                    'moduleVisualModeCustom' => __( '自定义', 'qiling' ),
                    'moduleVisualModeApplied' => __( '模块视觉模式已切换为：', 'qiling' ),
                    'moduleVisualSyncedPrimary' => __( '已把页面主色同步到当前模块，保存后生效。', 'qiling' ),
                    'moduleVisualAdvancedPrimary' => __( '模块主色', 'qiling' ),
                    'moduleVisualAdvancedAccent' => __( '模块辅助色', 'qiling' ),
                    'moduleVisualAdvancedBackground' => __( '背景色', 'qiling' ),
                    'moduleVisualAdvancedButton' => __( '按钮背景', 'qiling' ),
                    'moduleVisualAdvancedButtonHover' => __( '按钮悬停背景', 'qiling' ),
                    'moduleVisualCardMode' => __( '卡片布局模式', 'qiling' ),
                    'moduleVisualCardModeNative' => __( '跟随模块原生样式', 'qiling' ),
                    'moduleVisualCardModeConnected' => __( '连体内容', 'qiling' ),
                    'moduleVisualCardModeIndependent' => __( '独立卡片', 'qiling' ),
                    'moduleVisualCardModeDesc' => __( '默认保留模块原来的设计；选择独立卡片后，才启用卡片分离和视觉设置。', 'qiling' ),
                    'moduleVisualCardTitle' => __( '卡片标题颜色', 'qiling' ),
                    'moduleVisualCardText' => __( '卡片正文颜色', 'qiling' ),
                    'moduleVisualAdvancedCard' => __( '卡片背景', 'qiling' ),
                    'moduleVisualAdvancedCardBorder' => __( '卡片边框', 'qiling' ),
                    'moduleVisualCardShadow' => __( '卡片阴影', 'qiling' ),
                    'moduleVisualCardRadius' => __( '卡片圆角', 'qiling' ),
                    'moduleVisualCardRadiusDesc' => __( '填写 0px 为直角，填写 12px、20px 等为圆角。', 'qiling' ),
                    'moduleVisualCardPadding' => __( '卡片内边距', 'qiling' ),
                    'moduleVisualCardGap' => __( '卡片间距', 'qiling' ),
                    'moduleVisualCardImageRadius' => __( '卡片图片圆角', 'qiling' ),
                    'moduleVisualStatusFollow' => __( '当前模块跟随页面风格', 'qiling' ),
                    'moduleVisualStatusPending' => __( '已选择自定义，填写高级字段后生效', 'qiling' ),
                    'moduleVisualStatusOverride' => __( '当前模块已覆盖页面风格', 'qiling' ),
                    'moduleVisualManualHint' => __( '已使用高级设置', 'qiling' ),
                    'moduleVisualModeGroup' => __( '模块视觉简单模式', 'qiling' ),
                    'moduleVisualFollow' => __( '一键恢复跟随页面', 'qiling' ),
                    'moduleVisualSyncPrimary' => __( '一键同步页面主色', 'qiling' ),
                    'moduleVisualAdvancedTitleText' => __( '高级设置', 'qiling' ),
                    'pageFooterSectionTitle' => __( '页脚风格', 'qiling' ),
                    'pageFooterHelp' => __( '先选择当前页页脚来源；页面视觉预设里的底部颜色只作为本页显式覆盖，不会再偷偷改变“跟随全局”的结果。', 'qiling' ),
                    'pageFooterModeLabel' => __( '页脚策略', 'qiling' ),
                    'pageFooterModeInherit' => __( '跟随全局页脚', 'qiling' ),
                    'pageFooterModeSkin' => __( '跟随页面皮肤', 'qiling' ),
                    'pageFooterModePreset' => __( '使用指定页脚预设', 'qiling' ),
                    'pageFooterModeHidden' => __( '当前页隐藏页脚', 'qiling' ),
                    'pageFooterPresetLabel' => __( '页脚预设', 'qiling' ),
                    'pageFooterWaveLabel' => __( '波浪衔接', 'qiling' ),
                    'pageFooterWaveInherit' => __( '跟随页脚设置', 'qiling' ),
                    'pageFooterWaveOn' => __( '当前页开启', 'qiling' ),
                    'pageFooterWaveOff' => __( '当前页关闭', 'qiling' ),
                    'pageFooterSkinColorsLabel' => __( '全局页脚结构使用当前页皮肤配色', 'qiling' ),
                    'pageFooterSkinColorsDesc' => __( '关闭时完整跟随全局；开启后只把当前页皮肤的页脚颜色和波浪带入。', 'qiling' ),
                    'aiPageStyleApplySuccess' => __( '页面风格建议已应用，请确认预览后保存。', 'qiling' ),
                    'aiPageStylePendingReady' => __( '局部风格建议已生成，请先预览差异，再确认应用。', 'qiling' ),
                    'aiLocalPaletteFromContent' => __( '根据当前页面内容生成配色', 'qiling' ),
                    'aiLocalPreviewOnlyWarning' => __( 'AI 结果只会进入待应用预览，不会直接覆盖全站。', 'qiling' ),
                    'aiLocalStyleFromLogo' => __( '根据 Logo 主色生成页面风格', 'qiling' ),
                    'aiLogoFallbackWarning' => __( '如果无法读取 Logo 像素，会使用当前全局主色作为品牌主色。', 'qiling' ),
                    'aiLocalRepairReadability' => __( '修复当前页面看不清的问题', 'qiling' ),
                    'aiReadabilityRepairWarning' => __( '已按防改乱规则统一文字、按钮、CTA 和底部波浪颜色。', 'qiling' ),
                    'aiStyleRecContent' => __( '内容匹配', 'qiling' ),
                    'aiStyleRecContentDesc' => __( '按当前页面文案和模块类型匹配行业感。', 'qiling' ),
                    'aiStyleRecBrand' => __( '品牌主色', 'qiling' ),
                    'aiStyleRecBrandDesc' => __( '围绕 Logo 或全局主色统一按钮、顶部和页脚。', 'qiling' ),
                    'aiStyleRecContrast' => __( '高对比转化', 'qiling' ),
                    'aiStyleRecContrastDesc' => __( '强化 CTA、页脚和波浪层次，优先保证可读性。', 'qiling' ),
                    'aiStyleRecommendationsTitle' => __( '推荐风格方案', 'qiling' ),
                    'aiStyleRecommendationsReady' => __( '已推荐 3 套风格方案，选择一套后会先进入待应用预览。', 'qiling' ),
                    'aiCurrentModuleName' => __( '当前模块', 'qiling' ),
                    'aiLocalModuleCtaPrompt' => __( '只生成当前模块的 CTA 文案：保留模块类型、布局、图片、链接和样式，只优化标题附近的行动号召、按钮文案和转化语气，给出清晰、短句、适合普通用户点击的表达。目标模块：', 'qiling' ),
                    'aiLocalModuleCopyPrompt' => __( '只优化当前模块文案：保留模块类型、布局、图片、链接和样式，不新增无关字段；优化标题、描述、卖点和说明文字，让内容更清楚、更像真人表达。目标模块：', 'qiling' ),
                    'aiBusy' => __( 'AI 请求进行中，请稍候。', 'qiling' ),
                    'aiLocalAssistTitle' => __( '局部 AI 辅助', 'qiling' ),
                    'aiLocalAssistBadge' => __( '当前页 / 当前模块', 'qiling' ),
                    'aiLocalRecommendStyles' => __( '推荐 3 套风格', 'qiling' ),
                    'aiLocalOptimizeCopy' => __( '优化当前模块文案', 'qiling' ),
                    'aiLocalGenerateCta' => __( '生成当前 CTA 文案', 'qiling' ),
                    'aiLocalizationModeTitle' => __( '本地化模式', 'qiling' ),
                    'aiLocalizationModeBadge' => __( '模块 / 整页', 'qiling' ),
                    'aiLocalizationLanguage' => __( '目标语言', 'qiling' ),
                    'aiLocalizationMarket' => __( '目标市场', 'qiling' ),
                    'aiLocalizationMarketPlaceholder' => __( '例如：美国 / 日本 / 韩国 / 法国 / 德国 / 西班牙', 'qiling' ),
                    'aiLocalizationTone' => __( '语气', 'qiling' ),
                    'aiLocalizationCurrency' => __( '币种', 'qiling' ),
                    'aiLocalizationIndustry' => __( '行业', 'qiling' ),
                    'aiLocalizationIndustryPlaceholder' => __( '例如：SaaS / 外贸 / 教育', 'qiling' ),
                    'aiLocalizationTonePack' => __( '行业语气包', 'qiling' ),
                    'aiLocalizationTonePackAuto' => __( '按行业自动判断', 'qiling' ),
                    'aiLocalizationFixedTranslations' => __( '固定翻译', 'qiling' ),
                    'aiLocalizationFixedPlaceholder' => __( '每行一个：源词=译文', 'qiling' ),
                    'aiLocalizationForbiddenWords' => __( '禁用词', 'qiling' ),
                    'aiLocalizationTermsPlaceholder' => __( '逗号或换行分隔', 'qiling' ),
                    'aiLocalizationProductTerms' => __( '产品名词库', 'qiling' ),
                    'aiLocalizationPreserveLayout' => __( '强制保留原布局', 'qiling' ),
                    'aiLocalizationSyncProvider' => __( '同步启灵AI多语言', 'qiling' ),
                    'aiLocalizationCreatePage' => __( '生成对应语言页面', 'qiling' ),
                    'aiLocalizationHelp' => __( '本地化只会改文案字段；布局、样式、图片、图标、链接和数据源字段会被服务端白名单拦截。', 'qiling' ),
                    'aiAdvancedSummary' => __( '高级：单页草稿和本地化', 'qiling' ),
                    'aiLocalizeModule' => __( '本地化当前模块', 'qiling' ),
                    'aiLocalizePage' => __( '本地化整页', 'qiling' ),
                    'aiDiffVisualStyle' => __( '页面视觉预设', 'qiling' ),
                    'aiDiffLocalTask' => __( '局部任务：', 'qiling' ),
                    'aiDiffPageStyleTitle' => __( '页面风格建议', 'qiling' ),
                    'aiDiffPageStyleScope' => __( '作用范围：仅当前页面视觉风格', 'qiling' ),
                    'aiDiffPageStyleFields' => __( '视觉字段变化：', 'qiling' ),
                    'aiDiffPageStylePrimary' => __( '页面主色：', 'qiling' ),
                    'aiDiffPageStyleAccent' => __( '页面辅助色：', 'qiling' ),
                    'aiDiffPageStyleButton' => __( '按钮颜色：', 'qiling' ),
                    'aiDiffLocalizationTarget' => __( '本地化目标：', 'qiling' ),
                    'aiDiffLocalizationScore' => __( '本地化评分：', 'qiling' ),
                    'aiDiffProviderSync' => __( '启灵AI多语言：', 'qiling' ),
                    'aiDiffProviderSynced' => __( '已同步', 'qiling' ),
                    'aiDiffProviderNotSynced' => __( '未同步', 'qiling' ),
                    'aiReviewPageStyleOk' => __( '已生成当前页面视觉风格建议。', 'qiling' ),
                    'aiReviewScope' => __( '范围', 'qiling' ),
                    'aiReviewPageStyleScopeOk' => __( '只修改当前页面 visualStyle，不覆盖全站默认。', 'qiling' ),
                    'aiReviewPreview' => __( '预览', 'qiling' ),
                    'aiReviewPreviewRequired' => __( '当前仍是待应用状态，确认后才会同步到页面预览。', 'qiling' ),
                    'aiReviewLocalization' => __( '本地化', 'qiling' ),
                    'aiReviewLocalizationOk' => __( '仅按 text-only 白名单合并文案字段，保留原布局。', 'qiling' ),
                    'aiDiffLocalizationTitle' => __( '本地化结果待应用', 'qiling' ),
                    'aiDiffPageLocalizationTitle' => __( '整页本地化结果', 'qiling' ),
                    'aiDiffExternalIntro' => __( '结果已同步到多语言记录，当前页面不会被覆盖。', 'qiling' ),
                    'aiConfirmExternalResult' => __( '确认完成', 'qiling' ),
                    'aiPendingExternalDone' => __( '本地化结果已同步到多语言记录。', 'qiling' ),
                    'aiPendingTargetChanged' => __( '目标模块已经变化，请放弃本次生成结果后重新生成。', 'qiling' ),
                    'aiGenerateTimeout' => __( 'AI 生成超时，请稍后重试，或缩小当前任务范围。', 'qiling' ),
                    'aiModuleTimeout' => __( 'AI 模块优化超时，请稍后重试，或缩短需求描述。', 'qiling' ),
                    'aiLocalizationHistoryPrompt' => __( '本地化当前模块', 'qiling' ),
                    'aiModuleLocalizing' => __( '正在本地化当前模块，请稍候…', 'qiling' ),
                    'aiLocalizationPlanGoal' => __( '本地化当前模块文案', 'qiling' ),
                    'aiModuleLocalizationApplySuccess' => __( '当前模块已完成本地化，请确认预览后保存。', 'qiling' ),
                    'aiModuleLocalizationFailed' => __( '本地化失败，请重试。', 'qiling' ),
                    'aiModuleLocalizationTimeout' => __( 'AI 模块本地化超时，请稍后重试。', 'qiling' ),
                    'aiPendingLocalizationReady' => __( '本地化草稿已生成，请查看差异后应用。', 'qiling' ),
                    'aiNoPageModules' => __( '当前页面没有可本地化的模块。', 'qiling' ),
                    'aiPageLocalizationHistoryPrompt' => __( '本地化当前整页', 'qiling' ),
                    'aiPageLocalizing' => __( '正在本地化当前整页，请稍候…', 'qiling' ),
                    'aiPageLocalizationExternalSuccess' => __( '语言页面已生成或更新，可在启灵AI多语言中继续编辑。', 'qiling' ),
                    'aiPageLocalizationApplySuccess' => __( '当前页面已完成本地化，请确认预览后保存。', 'qiling' ),
                    'aiPageLocalizationFailed' => __( '整页本地化失败，请重试。', 'qiling' ),
                    'aiPageLocalizationTimeout' => __( 'AI 整页本地化超时，请稍后重试。', 'qiling' ),
                    'aiPageLocalizationExternalReady' => __( '语言页面已生成，请查看结果后确认。', 'qiling' ),
                    'panelResetAuto' => __( '已恢复自适应最佳宽度', 'qiling' ),
                    'moduleSettingsTitlePattern' => __( '%s设置', 'qiling' ),
                    'contentModelAvailableCount' => __( '%d 个可用', 'qiling' ),
                    'aiOptimizeModuleGoal' => __( '优化当前模块', 'qiling' ),
                    'aiLangEn' => __( '英文', 'qiling' ),
                    'aiLangJa' => __( '日文', 'qiling' ),
                    'aiLangKo' => __( '韩文', 'qiling' ),
                    'aiLangFr' => __( '法文', 'qiling' ),
                    'aiLangDe' => __( '德文', 'qiling' ),
                    'aiLangEs' => __( '西班牙文', 'qiling' ),
                    'aiToneProfessional' => __( '专业可信', 'qiling' ),
                    'aiToneFriendly' => __( '自然友好', 'qiling' ),
                    'aiToneConcise' => __( '简洁直接', 'qiling' ),
                    'aiTonePremium' => __( '高端克制', 'qiling' ),
                    'aiToneTechnical' => __( '技术清晰', 'qiling' ),
                ),
            )
        );
    }

    /**
     * 渲染前台装修面板
     *
     * @return void
     */
    public function render_builder_panel() {
        if ( ! self::is_builder_mode() ) {
            return;
        }

        $post_id = get_queried_object_id();
        if ( $post_id <= 0 ) {
            return;
        }

        $exit_url = remove_query_arg( 'qiling_builder', get_permalink( $post_id ) );
        $shop_only = $this->get_qilingshop_service()->is_builder_page( $post_id );
        $ai_builder_globally_available = class_exists( '\Developer_Starter\Core\AI_Decorator' )
            && ! empty( AI_Decorator::get_instance()->get_client_config( $post_id )['enabled'] );
        $ai_builder_enabled = $ai_builder_globally_available && ! $shop_only;
        ?>
        <div id="qiling-frontend-builder" class="qfb-root">
            <button type="button" id="qfb-toggle" class="qfb-toggle" aria-label="<?php esc_attr_e( '展开/收起前台装修面板', 'qiling' ); ?>">
                <span class="dashicons dashicons-admin-customizer"></span>
            </button>

            <aside class="qfb-panel qfb-panel-left" id="qfb-panel">
                <header class="qfb-header">
                    <div class="qfb-header-title">
                        <strong><?php esc_html_e( '启灵前台装修', 'qiling' ); ?></strong>
                        <span class="qfb-post-id">#<?php echo esc_html( (string) $post_id ); ?></span>
                    </div>
                    <div class="qfb-header-actions">
                        <button type="button" class="button button-primary button-small qfb-save-btn" id="qfb-save"><?php esc_html_e( '保存', 'qiling' ); ?></button>
                        <button type="button" class="button button-small qfb-snapshots-btn" id="qfb-snapshots-toggle"><?php esc_html_e( '保存历史', 'qiling' ); ?></button>
                        <?php if ( $ai_builder_enabled ) : ?>
                            <button type="button" class="button button-small qfb-ai-btn" id="qfb-ai-toggle"><?php esc_html_e( 'AI装修', 'qiling' ); ?></button>
                        <?php endif; ?>
                        <a class="button button-small qfb-exit-btn" href="<?php echo esc_url( $exit_url ); ?>"><?php esc_html_e( '退出', 'qiling' ); ?></a>
                    </div>
                </header>

                <div class="qfb-status" id="qfb-status"><?php esc_html_e( '当前内容已保存', 'qiling' ); ?></div>
                <div class="qfb-snapshots" id="qfb-snapshots-panel" style="display:none;"></div>
                <?php if ( $shop_only && $ai_builder_globally_available ) : ?>
                    <div class="qfb-status is-warning"><?php esc_html_e( '当前积分商城页面暂不支持 AI 装修，请使用模块库手动搭建页面。', 'qiling' ); ?></div>
                    <?php endif; ?>

                <div class="qfb-columns">
                    <section class="qfb-column qfb-column-library">
                        <h3><?php esc_html_e( '模块库', 'qiling' ); ?></h3>
                        <div class="qfb-preview-bar" id="qfb-preview-tools" aria-label="<?php esc_attr_e( '预览尺寸', 'qiling' ); ?>">
                            <span><?php esc_html_e( '预览', 'qiling' ); ?></span>
                            <button type="button" class="qfb-preview-mode is-active" data-preview-mode="desktop"><?php esc_html_e( '桌面', 'qiling' ); ?></button>
                            <button type="button" class="qfb-preview-mode" data-preview-mode="tablet"><?php esc_html_e( '平板', 'qiling' ); ?></button>
                            <button type="button" class="qfb-preview-mode" data-preview-mode="mobile"><?php esc_html_e( '手机', 'qiling' ); ?></button>
                        </div>
                        <div id="qfb-design-summary" class="qfb-design-summary"></div>
                        <div class="qfb-library-block qfb-library-block-my">
                            <div class="qfb-block-title"><?php esc_html_e( '我的模版库（后台同步）', 'qiling' ); ?></div>
                            <ul id="qfb-my-library-list" class="qfb-list qfb-my-library-list"></ul>
                        </div>
                        <div class="qfb-library-block qfb-library-block-all">
                            <div class="qfb-block-title"><?php esc_html_e( '全部模块', 'qiling' ); ?></div>
                            <div id="qfb-library-filters" class="qfb-library-filters"></div>
                            <input type="search" id="qfb-library-search" class="qfb-search" placeholder="<?php esc_attr_e( '搜索模块...', 'qiling' ); ?>" />
                            <ul id="qfb-library-list" class="qfb-list qfb-library-list"></ul>
                        </div>
                    </section>

                    <section class="qfb-column qfb-column-structure">
                        <h3><?php esc_html_e( '页面结构（可拖拽）', 'qiling' ); ?></h3>
                        <ul id="qfb-page-list" class="qfb-list qfb-page-list"></ul>
                    </section>
                </div>
            </aside>

            <aside class="qfb-panel qfb-panel-right">
                <div class="qfb-panel-resizer" id="qfb-resizer-right" title="<?php esc_attr_e( '左右拖拽调整宽度，双击恢复自适应默认', 'qiling' ); ?>"></div>
                <header class="qfb-header qfb-settings-header">
                    <div class="qfb-header-title">
                        <strong id="qfb-right-title"><?php esc_html_e( '模块设置', 'qiling' ); ?></strong>
                        <span class="qfb-post-id" id="qfb-right-desc"><?php esc_html_e( '点击左侧模块或页面模块进行编辑', 'qiling' ); ?></span>
                    </div>
                </header>
                <div class="qfb-settings-pane">
                    <section class="qfb-column qfb-column-settings">
                        <div id="qfb-settings" class="qfb-settings-empty">
                            <?php esc_html_e( '请选择左侧模块后进行设置', 'qiling' ); ?>
                        </div>
                        <div id="qfb-ai-pane" class="qfb-ai-pane" style="display:none;"></div>
                    </section>
                </div>
            </aside>
        </div>
        <?php
    }

    /**
     * 获取前台装修初始化模块（主题模块或积分商城模块）。
     *
     * @param int    $post_id post id
     * @param string $source  source
     * @return array<int,array<string,mixed>>
     */
    private function get_builder_modules_for_post( $post_id, &$source = 'theme' ) {
        if ( $this->get_qilingshop_service()->is_builder_page( $post_id ) ) {
            $source = 'qilingshop';
            $this->get_qilingshop_service()->bootstrap_modules( $post_id );
            $shop_modules = $this->get_qilingshop_service()->get_layout_modules( $post_id );
            return $this->normalize_modules_for_js( $shop_modules );
        }

        $source = 'theme';
        // 先把官方模板内置的页头/页脚模块写入页面数据，保证装修器模块列表与页面上的模块节点一一对应。
        if ( function_exists( 'developer_starter_maybe_persist_official_header_footer_modules' ) ) {
            developer_starter_maybe_persist_official_header_footer_modules( $post_id );
        }
        $modules = function_exists( 'developer_starter_get_raw_page_modules_meta' )
            ? developer_starter_get_raw_page_modules_meta( $post_id )
            : get_post_meta( $post_id, '_developer_starter_modules', true );

        if ( empty( $modules ) && function_exists( 'developer_starter_get_page_modules_data' ) ) {
            $modules = developer_starter_get_page_modules_data( $post_id );
        }

        return $this->normalize_modules_for_js( $modules );
    }

    /**
     * @param mixed $modules modules
     * @return array<int,array<string,mixed>>
     */
    private function normalize_modules_for_js( $modules ) {
        if ( ! is_array( $modules ) ) {
            return array();
        }

        $modules = $this->normalize_modules_for_storage( $modules, false );
        $normalized = array();
        foreach ( $modules as $row ) {
            if ( ! is_array( $row ) || empty( $row['type'] ) ) {
                continue;
            }

            $module_id   = sanitize_key( (string) $row['type'] );
            $module_data = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
            $module_data = $this->get_builder_data_service()->prepare_module_data_for_editor(
                $module_id,
                $module_data,
                $this->get_module_storage_schema( $module_id ),
                isset( $row['schemaVersion'] ) && is_scalar( $row['schemaVersion'] ) ? (string) $row['schemaVersion'] : ''
            );

            $normalized[] = array(
                'type' => $module_id,
                'data' => $module_data,
            );
        }

        return $normalized;
    }

    /**
     * @return array<string,string>
     */
    private function get_page_template_choices() {
        $choices = array(
            'default' => __( '默认模板', 'qiling' ),
        );

        $theme_templates = wp_get_theme()->get_page_templates( null, 'page' );
        if ( is_array( $theme_templates ) ) {
            foreach ( $theme_templates as $label => $template ) {
                if ( ! is_string( $template ) || '' === trim( $template ) ) {
                    continue;
                }

                $choices[ $template ] = is_string( $label ) && '' !== trim( $label ) ? $label : $template;
            }
        }

        return $choices;
    }

    /**
     * @return array<string,string>
     */
    private function get_footer_preset_choices() {
        $choices = array(
            '' => __( '不指定预设', 'qiling' ),
        );

        if ( ! function_exists( 'developer_starter_get_page_visual_skins' ) ) {
            return $choices;
        }

        foreach ( developer_starter_get_page_visual_skins() as $skin_key => $skin ) {
            $skin_key = sanitize_key( (string) $skin_key );
            if ( '' === $skin_key || ! is_array( $skin ) || empty( $skin['footer'] ) || ! is_array( $skin['footer'] ) ) {
                continue;
            }

            $label = isset( $skin['label'] ) && is_scalar( $skin['label'] )
                ? wp_strip_all_tags( (string) $skin['label'] )
                : $skin_key;
            $choices[ $skin_key ] = sprintf(
                /* translators: %s: visual skin label */
                __( '%s页脚', 'qiling' ),
                $label
            );
        }

        if ( function_exists( 'developer_starter_get_page_visual_custom_presets' ) ) {
            foreach ( developer_starter_get_page_visual_custom_presets() as $preset_key => $preset ) {
                $preset_key = sanitize_key( (string) $preset_key );
                if ( '' === $preset_key || ! is_array( $preset ) || empty( $preset['skin']['footer'] ) ) {
                    continue;
                }
                $label = ! empty( $preset['label'] ) ? wp_strip_all_tags( (string) $preset['label'] ) : $preset_key;
                $choices[ $preset_key ] = sprintf(
                    /* translators: %s: user-created visual preset label */
                    __( '我的预设：%s', 'qiling' ),
                    $label
                );
            }
        }

        return $choices;
    }

    /**
     * @return array<string,string>
     */
    private function get_page_visual_preset_choices() {
        $choices = array(
            '' => __( '按当前页面模板自动匹配', 'qiling' ),
        );

        if ( function_exists( 'developer_starter_get_page_visual_style_presets' ) ) {
            $presets = developer_starter_get_page_visual_style_presets();
            if ( is_array( $presets ) ) {
                foreach ( $presets as $preset_key => $preset_label ) {
                    $preset_key = sanitize_key( (string) $preset_key );
                    if ( '' !== $preset_key ) {
                        $choices[ $preset_key ] = wp_strip_all_tags( (string) $preset_label );
                    }
                }
            }
        }

        return $choices;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function get_page_visual_field_definitions() {
        if ( ! function_exists( 'developer_starter_get_page_visual_style_fields' ) ) {
            return array();
        }

        $groups = developer_starter_get_page_visual_style_fields();
        if ( ! is_array( $groups ) ) {
            return array();
        }

        $definitions = array();
        foreach ( $groups as $group_key => $group ) {
            $group_key = sanitize_key( (string) $group_key );
            if ( '' === $group_key || ! is_array( $group ) || empty( $group['fields'] ) || ! is_array( $group['fields'] ) ) {
                continue;
            }

            $fields = array();
            foreach ( $group['fields'] as $field_key => $field ) {
                $field_key = sanitize_key( (string) $field_key );
                if ( '' === $field_key || ! is_array( $field ) ) {
                    continue;
                }

                $vars = isset( $field['vars'] ) && is_array( $field['vars'] )
                    ? array_values( array_filter( array_map( 'strval', $field['vars'] ) ) )
                    : array();

                $fields[ $field_key ] = array(
                    'label'       => isset( $field['label'] ) && is_scalar( $field['label'] ) ? wp_strip_all_tags( (string) $field['label'] ) : $field_key,
                    'placeholder' => isset( $field['placeholder'] ) && is_scalar( $field['placeholder'] ) ? wp_strip_all_tags( (string) $field['placeholder'] ) : '',
                    'type'        => isset( $field['type'] ) && is_scalar( $field['type'] ) ? sanitize_key( (string) $field['type'] ) : 'css',
                    'vars'        => $vars,
                );
            }

            if ( empty( $fields ) ) {
                continue;
            }

            $definitions[ $group_key ] = array(
                'label'       => isset( $group['label'] ) && is_scalar( $group['label'] ) ? wp_strip_all_tags( (string) $group['label'] ) : $group_key,
                'description' => isset( $group['description'] ) && is_scalar( $group['description'] ) ? wp_strip_all_tags( (string) $group['description'] ) : '',
                'fields'      => $fields,
            );
        }

        return $definitions;
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function get_page_visual_preset_vars() {
        if ( ! function_exists( 'developer_starter_get_page_visual_style_presets' ) ) {
            return array();
        }

        $preset_vars = array();
        foreach ( developer_starter_get_page_visual_style_presets() as $preset_key => $preset_label ) {
            $preset_key = sanitize_key( (string) $preset_key );
            if ( '' === $preset_key ) {
                continue;
            }

            if ( function_exists( 'developer_starter_get_page_visual_preset_vars_array' ) ) {
                $vars = developer_starter_get_page_visual_preset_vars_array( $preset_key, 'all' );
            } elseif ( function_exists( 'developer_starter_get_page_visual_skin' ) && function_exists( 'developer_starter_get_page_visual_skin_vars_array' ) ) {
                $vars = developer_starter_get_page_visual_skin_vars_array( developer_starter_get_page_visual_skin( $preset_key ), 'all' );
            } else {
                $vars = array();
            }

            if ( ! empty( $vars ) && is_array( $vars ) ) {
                $preset_vars[ $preset_key ] = $vars;
            }
        }

        return $preset_vars;
    }

    /**
     * @param int $post_id Post ID.
     * @return array<string,mixed>
     */
    private function get_page_visual_resolved_context( $post_id ) {
        if ( ! function_exists( 'developer_starter_resolve_page_visual_style' ) ) {
            return array(
                'skinKey'   => '',
                'presetKey' => '',
                'vars'      => array(),
            );
        }

        $resolved = developer_starter_resolve_page_visual_style( absint( $post_id ) );
        if ( ! is_array( $resolved ) ) {
            return array(
                'skinKey'   => '',
                'presetKey' => '',
                'vars'      => array(),
            );
        }

        return array(
            'skinKey'   => ! empty( $resolved['skin_key'] ) ? sanitize_key( (string) $resolved['skin_key'] ) : '',
            'presetKey' => ! empty( $resolved['preset_key'] ) ? sanitize_key( (string) $resolved['preset_key'] ) : '',
            'vars'      => ! empty( $resolved['vars'] ) && is_array( $resolved['vars'] ) ? $resolved['vars'] : array(),
        );
    }

    /**
     * Ajax: 获取模块 schema
     *
     * @return void
     */
    public function ajax_get_module_schema() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        $module_id = isset( $_POST['module_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['module_id'] ) ) : '';
        if ( $module_id === '' ) {
            wp_send_json_error( array( 'message' => __( '模块ID无效', 'qiling' ) ), 400 );
        }
        if ( $this->get_qilingshop_service()->is_shop_module_type( $module_id ) ) {
            $this->get_qilingshop_service()->bootstrap_modules( $post_id );
        }

        $manager = Module_Manager::get_instance();
        $module = $manager->get_module( $module_id );
        if ( ! $module ) {
            wp_send_json_error( array( 'message' => __( '模块不存在', 'qiling' ) ), 404 );
        }

        wp_send_json_success( $this->get_modules_service()->build_module_schema_payload( $module_id, $module ) );
    }

    /**
     * Ajax: 获取“我的模版库”单条模板详情
     *
     * @return void
     */
    public function ajax_get_library_template() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        $template_id = isset( $_POST['template_id'] ) ? absint( wp_unslash( (string) $_POST['template_id'] ) ) : 0;
        $template = $this->get_library_service()->get_my_library_template_detail( $template_id, $post_id );
        if ( is_wp_error( $template ) ) {
            wp_send_json_error( array( 'message' => $template->get_error_message() ), 400 );
        }

        wp_send_json_success(
            array(
                'template' => $template,
            )
        );
    }

    /**
     * Ajax: 保存模块配置
     *
     * @return void
     */
    public function ajax_save_modules() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        $modules_raw = isset( $_POST['modules'] ) ? wp_unslash( (string) $_POST['modules'] ) : '';
        if ( $modules_raw === '' ) {
            wp_send_json_error( array( 'message' => __( '保存数据为空', 'qiling' ) ), 400 );
        }

        $modules = json_decode( $modules_raw, true );
        if ( ! is_array( $modules ) ) {
            wp_send_json_error( array( 'message' => __( '数据格式错误', 'qiling' ) ), 400 );
        }

        $payload_check = $this->validate_builder_modules_payload( $modules_raw, $modules );
        if ( is_wp_error( $payload_check ) ) {
            wp_send_json_error( array( 'message' => $payload_check->get_error_message() ), 400 );
        }

        $data_source = $this->get_qilingshop_service()->is_builder_page( $post_id ) ? 'qilingshop' : 'theme';
        if ( $data_source === 'qilingshop' ) {
            $this->get_qilingshop_service()->bootstrap_modules( $post_id );
        }

        $snapshot_source = $data_source;
        $snapshot_modules = $this->get_builder_modules_for_post( $post_id, $snapshot_source );
        $snapshot_page_settings = class_exists( '\Developer_Starter\Core\AI_Decorator' )
            ? AI_Decorator::get_instance()->get_post_page_settings( $post_id )
            : array();
        $snapshot_result = $this->get_snapshot_service()->create_pre_save_snapshot(
            $post_id,
            $snapshot_modules,
            $snapshot_page_settings,
            $snapshot_source
        );

        // 前台装修保存时沿用主题已有字段清洗逻辑，避免脏数据直接落库。
        $clean_modules = $this->normalize_modules_for_storage( $modules, true );
        $this->get_qilingshop_service()->persist_modules_for_source( $post_id, $clean_modules, $data_source );

        $page_settings_raw = isset( $_POST['page_settings'] ) ? wp_unslash( (string) $_POST['page_settings'] ) : '';
        if ( '' !== $page_settings_raw ) {
            $page_settings = json_decode( $page_settings_raw, true );
            if ( is_array( $page_settings ) && class_exists( '\Developer_Starter\Core\AI_Decorator' ) ) {
                AI_Decorator::get_instance()->persist_post_page_settings( $post_id, $page_settings );
            }
        }

        wp_send_json_success(
            array(
                'message'  => __( '模块保存成功', 'qiling' ),
                'snapshot' => $snapshot_result,
            )
        );
    }

    /**
     * Ajax: 获取当前页面保存快照。
     *
     * @return void
     */
    public function ajax_get_snapshots() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        wp_send_json_success(
            array(
                'snapshots' => $this->get_snapshot_service()->get_snapshot_summaries( $post_id ),
            )
        );
    }

    /**
     * Ajax: 恢复当前页面保存快照。
     *
     * @return void
     */
    public function ajax_restore_snapshot() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        $snapshot_id = isset( $_POST['snapshot_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['snapshot_id'] ) ) : '';
        $snapshot = $this->get_snapshot_service()->get_snapshot( $post_id, $snapshot_id );
        if ( is_wp_error( $snapshot ) ) {
            wp_send_json_error( array( 'message' => $snapshot->get_error_message() ), 404 );
        }

        $data_source = isset( $snapshot['data_source'] ) ? sanitize_key( (string) $snapshot['data_source'] ) : 'theme';
        $current_source = $this->get_qilingshop_service()->is_builder_page( $post_id ) ? 'qilingshop' : 'theme';
        if ( $data_source !== $current_source ) {
            wp_send_json_error( array( 'message' => __( '该历史版本与当前页面不匹配，无法恢复。', 'qiling' ) ), 400 );
        }

        $current_modules = $this->get_builder_modules_for_post( $post_id, $current_source );
        $current_page_settings = class_exists( '\Developer_Starter\Core\AI_Decorator' )
            ? AI_Decorator::get_instance()->get_post_page_settings( $post_id )
            : array();
        $restore_guard_snapshot = $this->get_snapshot_service()->create_pre_save_snapshot(
            $post_id,
            $current_modules,
            $current_page_settings,
            $current_source
        );

        $modules = isset( $snapshot['modules'] ) && is_array( $snapshot['modules'] ) ? $snapshot['modules'] : array();
        $clean_modules = $this->normalize_modules_for_storage( $modules, true );
        $this->get_qilingshop_service()->persist_modules_for_source( $post_id, $clean_modules, $data_source );

        if ( isset( $snapshot['page_settings'] ) && is_array( $snapshot['page_settings'] ) && class_exists( '\Developer_Starter\Core\AI_Decorator' ) ) {
            AI_Decorator::get_instance()->persist_post_page_settings( $post_id, $snapshot['page_settings'] );
        }

        wp_send_json_success(
            array(
                'message'  => __( '保存历史已恢复', 'qiling' ),
                'snapshot' => $restore_guard_snapshot,
            )
        );
    }

    /**
     * Ajax: 渲染单个模块实时预览
     *
     * @return void
     */
    public function ajax_render_module_preview() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        $module_id = isset( $_POST['module_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['module_id'] ) ) : '';
        if ( $module_id === '' ) {
            wp_send_json_error( array( 'message' => __( '模块ID无效', 'qiling' ) ), 400 );
        }
        if ( $this->get_qilingshop_service()->is_shop_module_type( $module_id ) ) {
            $this->get_qilingshop_service()->bootstrap_modules( $post_id );
        }

        if ( ! Module_Manager::get_instance()->get_module( $module_id ) ) {
            wp_send_json_error( array( 'message' => __( '模块不存在', 'qiling' ) ), 404 );
        }

        $index = isset( $_POST['index'] ) ? absint( wp_unslash( (string) $_POST['index'] ) ) : 0;

        $module_data_raw = isset( $_POST['module_data'] ) ? wp_unslash( (string) $_POST['module_data'] ) : '';
        if ( strlen( $module_data_raw ) > self::MAX_BUILDER_MODULE_DATA_BYTES ) {
            wp_send_json_error( array( 'message' => __( '模块数据过大，请减少该模块中的列表项、图片或长文本后再试。', 'qiling' ) ), 400 );
        }
        $module_data = array();
        if ( $module_data_raw !== '' ) {
            $parsed = json_decode( $module_data_raw, true );
            if ( is_array( $parsed ) ) {
                $module_data = $this->get_modules_service()->sanitize_module_data_for_preview(
                    $parsed,
                    $this->get_module_storage_schema( $module_id ),
                    $module_id
                );
            }
        }

        $html = $this->build_module_preview_html( $post_id, $module_id, $module_data, $index );

        $this->send_no_cache_response_headers();
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
        }
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        wp_die();
    }

    /**
     * Ajax: 整页模块实时预览（不保存）
     *
     * @return void
     */
    public function ajax_render_preview() {
        $this->send_no_cache_response_headers();
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
        if ( $post_id <= 0 || ! self::current_user_can_use_builder( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( '权限不足', 'qiling' ) ), 403 );
        }

        $modules_raw = isset( $_POST['modules'] ) ? wp_unslash( (string) $_POST['modules'] ) : '';
        if ( $modules_raw === '' ) {
            wp_send_json_error( array( 'message' => __( '预览数据为空', 'qiling' ) ), 400 );
        }

        $modules = json_decode( $modules_raw, true );
        if ( ! is_array( $modules ) ) {
            wp_send_json_error( array( 'message' => __( '预览数据格式错误', 'qiling' ) ), 400 );
        }

        $payload_check = $this->validate_builder_modules_payload( $modules_raw, $modules );
        if ( is_wp_error( $payload_check ) ) {
            wp_send_json_error( array( 'message' => $payload_check->get_error_message() ), 400 );
        }

        $clean_modules = $this->normalize_modules_for_storage( $modules, true );
        $html = '';
        foreach ( $clean_modules as $index => $row ) {
            $module_id = isset( $row['type'] ) ? (string) $row['type'] : '';
            $module_data = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
            if ( $module_id === '' ) {
                continue;
            }
            $html .= $this->build_module_preview_html( $post_id, $module_id, $module_data, (int) $index );
        }

        $this->send_no_cache_response_headers();
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
        }
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        wp_die();
    }

    /**
     * 清洗待保存/预览的模块数据
     *
     * @param array<int,mixed> $modules modules
     * @param bool             $sanitize_data whether sanitize data values
     * @return array<int,array<string,mixed>>
     */
    private function normalize_modules_for_storage( $modules, $sanitize_data = true ) {
        return $this->get_modules_service()->normalize_modules_for_storage(
            $modules,
            array(
                'sanitize_data' => $sanitize_data,
                'module_exists_callback' => function ( $module_id ) {
                    return (bool) Module_Manager::get_instance()->get_module( $module_id );
                },
                'schema_for_type_callback' => array( $this, 'get_module_storage_schema' ),
                'is_shop_module_callback' => array( $this->get_qilingshop_service(), 'is_shop_module_type' ),
                'bootstrap_shop_modules_callback' => array( $this->get_qilingshop_service(), 'bootstrap_modules' ),
            )
        );
    }

    /**
     * 在预览或保存前校验页面构建器模块载荷结构。
     *
     * @param string           $raw_payload Raw JSON payload.
     * @param array<int,mixed> $modules Parsed modules.
     * @return true|\WP_Error
     */
    private function validate_builder_modules_payload( $raw_payload, $modules ) {
        if ( strlen( (string) $raw_payload ) > self::MAX_BUILDER_PAYLOAD_BYTES ) {
            return new \WP_Error( 'builder_payload_too_large', __( '装修数据过大，请减少模块或复杂内容后再试。', 'qiling' ) );
        }

        if ( count( $modules ) > self::MAX_BUILDER_MODULES ) {
            return new \WP_Error(
                'builder_too_many_modules',
                sprintf(
                    /* translators: %d: max builder module count */
                    __( '当前页面模块超过上限（最多 %d 个），请减少模块后再保存或预览。', 'qiling' ),
                    self::MAX_BUILDER_MODULES
                )
            );
        }

        foreach ( $modules as $module ) {
            if ( ! is_array( $module ) ) {
                continue;
            }

            if ( isset( $module['data'] ) && is_array( $module['data'] ) ) {
                $module_data = $module['data'];
            } elseif ( isset( $module['settings'] ) && is_array( $module['settings'] ) ) {
                $module_data = $module['settings'];
            } else {
                $module_data = $module;
                unset( $module_data['type'], $module_data['schemaVersion'], $module_data['schema_version'] );
            }

            $module_json = wp_json_encode( $module_data );
            if ( is_string( $module_json ) && strlen( $module_json ) > self::MAX_BUILDER_MODULE_DATA_BYTES ) {
                return new \WP_Error( 'builder_module_data_too_large', __( '某个模块的数据过大，请减少该模块中的列表项、图片或长文本后再试。', 'qiling' ) );
            }
        }

        return true;
    }

    /**
     * 构建模块预览 HTML
     *
     * @param int                 $post_id post id
     * @param string              $module_id module id
     * @param array<string,mixed> $module_data module data
     * @param int                 $index builder index
     * @return string
     */
    private function build_module_preview_html( $post_id, $module_id, $module_data, $index ) {
        return $this->get_modules_service()->build_module_preview_html( $post_id, $module_id, $module_data, $index );
    }

    /**
     * 获取共用 builder 数据服务。
     *
     * @return Builder_Data_Service
     */
    private function get_builder_data_service() {
        if ( null === $this->builder_data_service ) {
            $this->builder_data_service = new Builder_Data_Service();
        }

        return $this->builder_data_service;
    }

    /**
     * 获取前台装修外部资源服务。
     *
     * @return Frontend_Builder_Assets_Service
     */
    private function get_assets_service() {
        if ( null === $this->assets_service ) {
            $this->assets_service = new Frontend_Builder_Assets_Service();
        }

        return $this->assets_service;
    }

    /**
     * 获取启灵积分商城适配服务。
     *
     * @return Frontend_Builder_QilingShop_Service
     */
    private function get_qilingshop_service() {
        if ( null === $this->qilingshop_service ) {
            $this->qilingshop_service = new Frontend_Builder_QilingShop_Service();
        }

        return $this->qilingshop_service;
    }

    /**
     * 获取模块库/模板库服务。
     *
     * @return Frontend_Builder_Library_Service
     */
    private function get_library_service() {
        if ( null === $this->library_service ) {
            $this->library_service = new Frontend_Builder_Library_Service( $this->get_qilingshop_service() );
        }

        return $this->library_service;
    }

    /**
     * 获取模块 schema / 预览服务。
     *
     * @return Frontend_Builder_Modules_Service
     */
    private function get_modules_service() {
        if ( null === $this->modules_service ) {
            $this->modules_service = new Frontend_Builder_Modules_Service( $this->get_builder_data_service() );
        }

        return $this->modules_service;
    }

    /**
     * 获取前台装修快照服务。
     *
     * @return Frontend_Builder_Snapshot_Service
     */
    private function get_snapshot_service() {
        if ( null === $this->snapshot_service ) {
            $this->snapshot_service = new Frontend_Builder_Snapshot_Service();
        }

        return $this->snapshot_service;
    }

    /**
     * 获取模块保存清洗 schema。
     *
     * @param string $module_id 模块 ID。
     * @return array<string,array<string,mixed>>
     */
    private function get_module_storage_schema( $module_id ) {
        $module_id = sanitize_key( (string) $module_id );
        if ( '' === $module_id ) {
            return array();
        }

        $module = Module_Manager::get_instance()->get_module( $module_id );
        if ( ! $module || ! method_exists( $module, 'get_fields' ) ) {
            return array();
        }

        $fields = $module->get_fields();
        return $this->get_builder_data_service()->build_module_data_schema_map( is_array( $fields ) ? $fields : array() );
    }

}
