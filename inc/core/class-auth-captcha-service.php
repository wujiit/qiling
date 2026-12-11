<?php
/**
 * 用户认证验证码服务。
 *
 * @package Developer_Starter
 * @since 1.0.0
 */

namespace Developer_Starter\Core;

use AlibabaCloud\Dara\Models\RuntimeOptions;
use Darabonba\OpenApi\Models\Config;
use Darabonba\OpenApi\Models\OpenApiRequest;
use Darabonba\OpenApi\Models\Params;
use Darabonba\OpenApi\OpenApiClient;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Auth_Captcha_Service {

    /**
     * @var callable|null
     */
    private $option_callback;

    /**
     * @var callable|null
     */
    private $client_ip_callback;

    /**
     * @var int
     */
    private $challenge_ttl = 180;

    /**
     * @var int
     */
    private $token_ttl = 300;

    /**
     * @param array<string,mixed> $args 配置项。
     */
    public function __construct( $args = array() ) {
        $this->option_callback = isset( $args['option_callback'] ) && is_callable( $args['option_callback'] )
            ? $args['option_callback']
            : null;
        $this->client_ip_callback = isset( $args['client_ip_callback'] ) && is_callable( $args['client_ip_callback'] )
            ? $args['client_ip_callback']
            : null;
        $this->challenge_ttl = isset( $args['challenge_ttl'] ) ? max( 1, absint( $args['challenge_ttl'] ) ) : $this->challenge_ttl;
        $this->token_ttl = isset( $args['token_ttl'] ) ? max( 1, absint( $args['token_ttl'] ) ) : $this->token_ttl;
    }

    /**
     * 获取验证码提供商。
     *
     * @return string
     */
    public function get_provider() {
        $provider = (string) $this->get_option( 'captcha_provider', 'theme' );
        return in_array( $provider, array( 'theme', 'math', 'aliyun' ), true ) ? $provider : 'theme';
    }

    /**
     * 生成一次性验证码 Token。
     *
     * @return array<string,int|string>
     */
    public function issue_token() {
        $token = wp_generate_uuid4();
        $ip = developer_starter_resolve_client_ip( $this->client_ip_callback );

        set_transient( 'ds_captcha_' . $token, 1, $this->token_ttl );
        set_transient( 'ds_captcha_' . $token . '_' . md5( $ip ), 1, $this->token_ttl );

        return array(
            'token'      => $token,
            'expires_in' => $this->token_ttl,
        );
    }

    /**
     * 调用阿里云验证码 2.0 进行服务端核验。
     *
     * @param string $captcha_verify_param 前端回调返回参数。
     * @param string $scene_id 场景 ID。
     * @return true|\WP_Error
     */
    public function verify_aliyun( $captcha_verify_param, $scene_id ) {
        $captcha_verify_param = trim( (string) $captcha_verify_param );
        $scene_id = trim( (string) $scene_id );

        if ( '' === $captcha_verify_param ) {
            return new \WP_Error( 'captcha_param_missing', __( '验证失败，请重试', 'qiling' ) );
        }

        if ( '' === $scene_id ) {
            $scene_id = trim( (string) $this->get_option( 'aliyun_captcha_scene_auth', '' ) );
        }

        $access_key_id = trim( (string) $this->get_option( 'aliyun_captcha_access_key_id', '' ) );
        $access_key_secret = trim( (string) $this->get_option( 'aliyun_captcha_access_key_secret', '' ) );
        $region_id = trim( (string) $this->get_option( 'aliyun_captcha_region', 'cn-shanghai' ) );
        $endpoint = trim( (string) $this->get_option( 'aliyun_captcha_endpoint', '' ) );
        $client_region = trim( (string) $this->get_option( 'aliyun_captcha_client_region', '' ) );

        if ( '' === $access_key_id || '' === $access_key_secret || '' === $scene_id ) {
            return new \WP_Error( 'captcha_config_missing', __( '验证码配置不完整，请联系管理员', 'qiling' ) );
        }

        if ( ! in_array( $client_region, array( 'cn', 'sgp' ), true ) ) {
            $client_region = ( false !== strpos( strtolower( $region_id ), 'sgp' ) || false !== strpos( strtolower( $endpoint ), 'ap-southeast-1' ) ) ? 'sgp' : 'cn';
        }

        if ( 'cn' === strtolower( $region_id ) ) {
            $region_id = 'cn-shanghai';
        } elseif ( 'sgp' === strtolower( $region_id ) ) {
            $region_id = 'ap-southeast-1';
        }

        if ( '' === $region_id || 'cn-hangzhou' === strtolower( $region_id ) ) {
            $region_id = ( 'sgp' === $client_region ) ? 'ap-southeast-1' : 'cn-shanghai';
        }

        if ( ! $this->load_aliyun_sdk() ) {
            return new \WP_Error( 'captcha_sdk_missing', __( '验证码服务未正确安装，请联系管理员', 'qiling' ) );
        }

        if ( '' === $endpoint ) {
            $endpoint = ( 'sgp' === $client_region ) ? 'captcha.ap-southeast-1.aliyuncs.com' : 'captcha.cn-shanghai.aliyuncs.com';
        }

        try {
            $config = new Config(
                array(
                    'accessKeyId'     => $access_key_id,
                    'accessKeySecret' => $access_key_secret,
                    'regionId'        => $region_id,
                    'endpoint'        => $endpoint,
                )
            );

            $client = new OpenApiClient( $config );
            $request = new OpenApiRequest(
                array(
                    'body' => array(
                        'CaptchaVerifyParam' => $captcha_verify_param,
                        'SceneId'            => $scene_id,
                    ),
                )
            );
            $params = new Params(
                array(
                    'action'      => 'VerifyIntelligentCaptcha',
                    'version'     => '2023-03-05',
                    'protocol'    => 'HTTPS',
                    'pathname'    => '/',
                    'method'      => 'POST',
                    'authType'    => 'AK',
                    'style'       => 'RPC',
                    'reqBodyType' => 'formData',
                    'bodyType'    => 'json',
                )
            );
            $runtime = new RuntimeOptions( array() );

            $response = $client->callApi( $params, $request, $runtime );
            $body = ( is_array( $response ) && isset( $response['body'] ) && is_array( $response['body'] ) ) ? $response['body'] : array();

            $api_success = ! empty( $body['Success'] ) || ! empty( $body['success'] );
            $result = array();
            if ( isset( $body['Result'] ) && is_array( $body['Result'] ) ) {
                $result = $body['Result'];
            } elseif ( isset( $body['result'] ) && is_array( $body['result'] ) ) {
                $result = $body['result'];
            }
            $verify_result = ! empty( $result['VerifyResult'] ) || ! empty( $result['verifyResult'] );

            if ( $api_success && $verify_result ) {
                return true;
            }

            $message = isset( $body['Message'] ) ? trim( (string) $body['Message'] ) : '';
            if ( '' === $message && isset( $body['message'] ) ) {
                $message = trim( (string) $body['message'] );
            }
            if ( '' === $message ) {
                $message = __( '验证失败，请重试', 'qiling' );
            }
            if ( isset( $result['VerifyCode'] ) && '' !== (string) $result['VerifyCode'] ) {
                $message .= ' (' . sanitize_text_field( (string) $result['VerifyCode'] ) . ')';
            } elseif ( isset( $result['verifyCode'] ) && '' !== (string) $result['verifyCode'] ) {
                $message .= ' (' . sanitize_text_field( (string) $result['verifyCode'] ) . ')';
            }

            return new \WP_Error( 'captcha_verify_failed', $message );
        } catch ( \Throwable $e ) {
            developer_starter_log( 'captcha', 'Aliyun verify exception.', array( 'exception' => $e ), 'error' );
            return new \WP_Error( 'captcha_service_error', __( '验证码服务暂不可用，请稍后重试', 'qiling' ) );
        }
    }

    /**
     * 生成验证码挑战。
     *
     * @return array<string,int|string>
     */
    public function create_challenge() {
        $provider = $this->get_provider();
        $challenge_id = wp_generate_uuid4();
        $issued_at = time();

        try {
            $signature = bin2hex( random_bytes( 16 ) );
        } catch ( \Exception $e ) {
            $signature = wp_generate_password( 32, false, false );
        }

        $challenge_data = array(
            'type'           => ( 'math' === $provider ) ? 'math' : 'theme',
            'issued_at'      => $issued_at,
            'signature_hash' => hash_hmac( 'sha256', $signature, wp_salt( 'auth' ) ),
            'ua_hash'        => $this->get_client_ua_hash(),
            'ip_hash'        => $this->get_client_ip_hash(),
        );

        $response = array(
            'provider'            => $provider,
            'challenge_id'        => $challenge_id,
            'challenge_signature' => $signature,
            'challenge_issued'    => $issued_at,
            'expires_in'          => $this->challenge_ttl,
        );

        if ( 'math' === $provider ) {
            $math = $this->generate_math_expression();
            $challenge_data['answer_hash'] = hash_hmac(
                'sha256',
                $challenge_id . '|' . (string) $math['answer'],
                wp_salt( 'auth' )
            );
            $response['image_data'] = $this->render_math_captcha_image( $math['expression'] );
        }

        set_transient( $this->get_challenge_key( $challenge_id ), $challenge_data, $this->challenge_ttl );

        return $response;
    }

    /**
     * 验证主题内置滑动挑战。
     *
     * @param array<string,mixed> $payload 挑战载荷。
     * @return true|\WP_Error
     */
    public function verify_theme_challenge( $payload ) {
        $challenge_id = isset( $payload['challenge_id'] ) ? sanitize_text_field( wp_unslash( (string) $payload['challenge_id'] ) ) : '';
        $challenge_signature = isset( $payload['challenge_signature'] ) ? sanitize_text_field( wp_unslash( (string) $payload['challenge_signature'] ) ) : '';
        $challenge_issued = isset( $payload['challenge_issued'] ) ? (int) $payload['challenge_issued'] : 0;
        $drag_duration = isset( $payload['drag_duration'] ) ? (int) $payload['drag_duration'] : 0;
        $move_count = isset( $payload['move_count'] ) ? (int) $payload['move_count'] : 0;
        $drag_distance = isset( $payload['drag_distance'] ) ? (int) $payload['drag_distance'] : 0;

        if ( '' === $challenge_id || '' === $challenge_signature || $challenge_issued <= 0 ) {
            return new \WP_Error( 'captcha_invalid_payload', __( '验证失败，请重试', 'qiling' ) );
        }

        $challenge_key = $this->get_challenge_key( $challenge_id );
        $challenge_data = get_transient( $challenge_key );

        delete_transient( $challenge_key );

        if ( ! is_array( $challenge_data ) ) {
            return new \WP_Error( 'captcha_expired', __( '验证已过期，请重新滑动', 'qiling' ) );
        }

        if ( isset( $challenge_data['type'] ) && 'theme' !== $challenge_data['type'] ) {
            return new \WP_Error( 'captcha_invalid_type', __( '验证类型不匹配，请刷新重试', 'qiling' ) );
        }

        $current_ua_hash = $this->get_client_ua_hash();
        $expected_signature_hash = isset( $challenge_data['signature_hash'] ) ? (string) $challenge_data['signature_hash'] : '';

        if ( $challenge_issued !== (int) $challenge_data['issued_at'] ) {
            return new \WP_Error( 'captcha_invalid_payload', __( '验证失败，请重试', 'qiling' ) );
        }

        if ( ( time() - (int) $challenge_data['issued_at'] ) > $this->challenge_ttl ) {
            return new \WP_Error( 'captcha_expired', __( '验证已过期，请重新滑动', 'qiling' ) );
        }

        if ( ! hash_equals( $expected_signature_hash, hash_hmac( 'sha256', $challenge_signature, wp_salt( 'auth' ) ) ) ) {
            return new \WP_Error( 'captcha_invalid_signature', __( '验证失败，请重试', 'qiling' ) );
        }

        $stored_ua_hash = isset( $challenge_data['ua_hash'] ) ? (string) $challenge_data['ua_hash'] : '';
        if ( '' === $stored_ua_hash || ! hash_equals( $stored_ua_hash, $current_ua_hash ) ) {
            return new \WP_Error( 'captcha_invalid_ua', __( '验证失败，请重试', 'qiling' ) );
        }

        if ( $drag_duration < 250 || $drag_duration > 20000 || $move_count < 3 || $drag_distance < 60 ) {
            return new \WP_Error( 'captcha_behavior_invalid', __( '请完成滑动验证', 'qiling' ) );
        }

        return true;
    }

    /**
     * 验证主题内置图形算术挑战（1-100 加减法）。
     *
     * @param array<string,mixed> $payload 挑战载荷。
     * @return true|\WP_Error
     */
    public function verify_math_challenge( $payload ) {
        $challenge_id = isset( $payload['challenge_id'] ) ? sanitize_text_field( wp_unslash( (string) $payload['challenge_id'] ) ) : '';
        $challenge_signature = isset( $payload['challenge_signature'] ) ? sanitize_text_field( wp_unslash( (string) $payload['challenge_signature'] ) ) : '';
        $challenge_issued = isset( $payload['challenge_issued'] ) ? (int) $payload['challenge_issued'] : 0;
        $answer_raw = isset( $payload['answer'] ) ? trim( sanitize_text_field( wp_unslash( (string) $payload['answer'] ) ) ) : '';

        if ( '' === $answer_raw ) {
            return new \WP_Error( 'captcha_math_empty', __( '请输入计算结果', 'qiling' ) );
        }

        if ( ! preg_match( '/^\d{1,3}$/', $answer_raw ) ) {
            return new \WP_Error( 'captcha_math_format', __( '请输入正确的数字结果', 'qiling' ) );
        }

        if ( '' === $challenge_id || '' === $challenge_signature || $challenge_issued <= 0 ) {
            return new \WP_Error( 'captcha_invalid_payload', __( '验证初始化异常，请刷新题目重试', 'qiling' ) );
        }

        $challenge_key = $this->get_challenge_key( $challenge_id );
        $challenge_data = get_transient( $challenge_key );

        // 一题一验即焚，防止针对同一题目的穷举尝试。
        delete_transient( $challenge_key );

        if ( ! is_array( $challenge_data ) ) {
            return new \WP_Error( 'captcha_expired', __( '验证码已过期，请刷新题目重试', 'qiling' ) );
        }

        if ( 'math' !== ( $challenge_data['type'] ?? '' ) ) {
            return new \WP_Error( 'captcha_invalid_type', __( '验证类型不匹配，请刷新页面重试', 'qiling' ) );
        }

        if ( $challenge_issued !== (int) ( $challenge_data['issued_at'] ?? 0 ) ) {
            return new \WP_Error( 'captcha_invalid_payload', __( '验证失败，请刷新题目重试', 'qiling' ) );
        }

        if ( ( time() - (int) $challenge_data['issued_at'] ) > $this->challenge_ttl ) {
            return new \WP_Error( 'captcha_expired', __( '验证码已过期，请刷新题目重试', 'qiling' ) );
        }

        $expected_signature_hash = isset( $challenge_data['signature_hash'] ) ? (string) $challenge_data['signature_hash'] : '';
        if ( '' === $expected_signature_hash || ! hash_equals( $expected_signature_hash, hash_hmac( 'sha256', $challenge_signature, wp_salt( 'auth' ) ) ) ) {
            return new \WP_Error( 'captcha_invalid_signature', __( '验证签名无效，请刷新题目重试', 'qiling' ) );
        }

        $stored_ua_hash = isset( $challenge_data['ua_hash'] ) ? (string) $challenge_data['ua_hash'] : '';
        if ( '' === $stored_ua_hash || ! hash_equals( $stored_ua_hash, $this->get_client_ua_hash() ) ) {
            return new \WP_Error( 'captcha_invalid_ua', __( '客户端环境异常，请刷新题目重试', 'qiling' ) );
        }

        $stored_ip_hash = isset( $challenge_data['ip_hash'] ) ? (string) $challenge_data['ip_hash'] : '';
        if ( '' !== $stored_ip_hash && ! hash_equals( $stored_ip_hash, $this->get_client_ip_hash() ) ) {
            return new \WP_Error( 'captcha_invalid_ip', __( '网络环境变化，请刷新题目重试', 'qiling' ) );
        }

        $normalized_answer = (string) (int) $answer_raw;
        $expected_answer_hash = isset( $challenge_data['answer_hash'] ) ? (string) $challenge_data['answer_hash'] : '';
        $actual_answer_hash = hash_hmac( 'sha256', $challenge_id . '|' . $normalized_answer, wp_salt( 'auth' ) );

        if ( '' === $expected_answer_hash || ! hash_equals( $expected_answer_hash, $actual_answer_hash ) ) {
            return new \WP_Error( 'captcha_math_wrong', __( '计算结果错误，请重新计算', 'qiling' ) );
        }

        return true;
    }

    /**
     * 消费滑动验证码令牌（一次性，支持跨 IP 场景）。
     *
     * @param string $token 验证令牌。
     * @return bool
     */
    public function consume_token( $token ) {
        $token = sanitize_text_field( wp_unslash( (string) $token ) );
        if ( '' === $token ) {
            return false;
        }

        $ip = developer_starter_resolve_client_ip( $this->client_ip_callback );
        $global_key = 'ds_captcha_' . $token;
        $ip_key = 'ds_captcha_' . $token . '_' . md5( $ip );

        if ( get_transient( $global_key ) ) {
            delete_transient( $global_key );
            delete_transient( $ip_key );
            return true;
        }

        if ( get_transient( $ip_key ) ) {
            delete_transient( $ip_key );
            delete_transient( $global_key );
            return true;
        }

        return false;
    }

    /**
     * 获取主题设置项。
     *
     * @param string $key 选项键名。
     * @param mixed  $default 默认值。
     * @return mixed
     */
    private function get_option( $key, $default = '' ) {
        if ( is_callable( $this->option_callback ) ) {
            return call_user_func( $this->option_callback, $key, $default );
        }

        return function_exists( 'developer_starter_get_option' )
            ? developer_starter_get_option( $key, $default )
            : $default;
    }

    /**
     * 按需加载阿里云 SDK。
     *
     * @return bool
     */
    private function load_aliyun_sdk() {
        if ( class_exists( OpenApiClient::class ) && class_exists( Config::class ) ) {
            return true;
        }

        $autoload = get_template_directory() . '/sms/vendor/autoload.php';
        if ( file_exists( $autoload ) ) {
            require_once $autoload;
        }

        return class_exists( OpenApiClient::class ) && class_exists( Config::class );
    }

    /**
     * 获取客户端 User-Agent 哈希。
     *
     * @return string
     */
    private function get_client_ua_hash() {
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) : '';
        $ua = sanitize_text_field( substr( $ua, 0, 255 ) );
        return md5( $ua );
    }

    /**
     * 获取客户端 IP 哈希。
     *
     * @return string
     */
    private function get_client_ip_hash() {
        $ip = developer_starter_resolve_client_ip( $this->client_ip_callback );
        return md5( (string) $ip );
    }

    /**
     * 生成 1-100 加减法算式与标准答案。
     *
     * @return array{expression:string,answer:int}
     */
    private function generate_math_expression() {
        $a  = random_int( 1, 100 );
        $b  = random_int( 1, 100 );
        $op = ( 1 === random_int( 0, 1 ) ) ? '+' : '-';

        if ( '-' === $op && $a < $b ) {
            $tmp = $a;
            $a   = $b;
            $b   = $tmp;
        }

        $answer = ( '+' === $op ) ? ( $a + $b ) : ( $a - $b );

        return array(
            'expression' => $a . $op . $b . '=?',
            'answer'     => $answer,
        );
    }

    /**
     * 渲染图形算术验证码（优先 PHP GD 位图，缺失 GD 时降级为纯路径矢量图）。
     *
     * @param string $expression 算式文本，例如 "47+28=?"。
     * @return string Data URI 图片字符串。
     */
    private function render_math_captcha_image( $expression ) {
        $line_count = absint( $this->get_option( 'captcha_line_number', 3 ) );
        if ( $line_count <= 0 ) {
            $line_count = 3;
        }
        $line_count = min( max( $line_count, 1 ), 12 );

        $font_size = absint( $this->get_option( 'captcha_font_size', 18 ) );
        if ( $font_size <= 0 ) {
            $font_size = 18;
        }
        $font_size = min( max( $font_size, 14 ), 28 );

        if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) && function_exists( 'imagedestroy' ) ) {
            $png = $this->render_math_gd_png( $expression, $line_count, $font_size );
            if ( '' !== $png ) {
                return $png;
            }
        }

        return $this->render_math_svg_path_image( $expression, $line_count );
    }

    /**
     * 使用 PHP GD 生成带扭曲、旋转与干扰线的 PNG Data URI。
     *
     * @param string $expression 算式文本。
     * @param int    $line_count 干扰线数量。
     * @param int    $font_size  基础字号设置。
     * @return string
     */
    private function render_math_gd_png( $expression, $line_count, $font_size ) {
        $chars = str_split( (string) $expression );
        $char_count = count( $chars );
        if ( $char_count < 3 ) {
            return '';
        }

        $width  = 216;
        $height = 52;
        $scale  = max( 1.0, min( 1.45, $font_size / 18.0 ) );

        $canvas = @imagecreatetruecolor( $width, $height );
        $warped = @imagecreatetruecolor( $width, $height );
        if ( ! $canvas || ! $warped ) {
            if ( $canvas ) {
                imagedestroy( $canvas );
            }
            if ( $warped ) {
                imagedestroy( $warped );
            }
            return '';
        }

        try {
            $bg_r = random_int( 238, 244 );
            $bg_g = random_int( 242, 247 );
            $bg_b = random_int( 247, 252 );
            $bg_color = imagecolorallocate( $canvas, $bg_r, $bg_g, $bg_b );
            $warped_bg = imagecolorallocate( $warped, $bg_r, $bg_g, $bg_b );
            imagefill( $canvas, 0, 0, $bg_color );
            imagefill( $warped, 0, 0, $warped_bg );

            $palette = array(
                array( 15, 23, 42 ),
                array( 30, 58, 138 ),
                array( 15, 118, 110 ),
                array( 124, 45, 18 ),
                array( 51, 65, 85 ),
            );

            // 背景噪点
            for ( $i = 0; $i < 95; $i++ ) {
                $dot_color = imagecolorallocate(
                    $canvas,
                    random_int( 148, 203 ),
                    random_int( 163, 213 ),
                    random_int( 184, 225 )
                );
                imagesetpixel( $canvas, random_int( 0, $width - 1 ), random_int( 0, $height - 1 ), $dot_color );
            }

            // 逐字符绘制、旋转并放大，无须依赖外部字体文件
            $padding_x = 12;
            $usable_w  = $width - ( $padding_x * 2 );
            $slot_w    = $usable_w / $char_count;
            $glyph_w   = (int) round( 18 * $scale );
            $glyph_h   = (int) round( 30 * $scale );

            foreach ( $chars as $idx => $ch ) {
                $tile = @imagecreatetruecolor( 14, 20 );
                if ( ! $tile ) {
                    continue;
                }

                try {
                    $tile_bg = imagecolorallocate( $tile, $bg_r, $bg_g, $bg_b );
                    imagefill( $tile, 0, 0, $tile_bg );
                    $rgb = $palette[ random_int( 0, count( $palette ) - 1 ) ];
                    $ink = imagecolorallocate( $tile, $rgb[0], $rgb[1], $rgb[2] );
                    imagestring( $tile, 5, 2, 2, $ch, $ink );

                    $angle = random_int( -12, 12 );
                    $rotated = function_exists( 'imagerotate' ) ? @imagerotate( $tile, $angle, $tile_bg ) : false;
                    $src = $rotated ? $rotated : $tile;
                    $src_w = imagesx( $src );
                    $src_h = imagesy( $src );

                    $dst_x = (int) round( $padding_x + ( $idx * $slot_w ) + ( ( $slot_w - $glyph_w ) / 2 ) + random_int( -1, 1 ) );
                    $dst_y = (int) round( ( ( $height - $glyph_h ) / 2 ) + random_int( -3, 3 ) );
                    imagecopyresampled( $canvas, $src, $dst_x, $dst_y, 0, 0, $glyph_w, $glyph_h, $src_w, $src_h );

                    if ( $rotated && $rotated !== $tile ) {
                        imagedestroy( $rotated );
                    }
                } finally {
                    imagedestroy( $tile );
                }
            }

            // 干扰线
            for ( $i = 0; $i < $line_count; $i++ ) {
                $line_color = imagecolorallocate(
                    $canvas,
                    random_int( 100, 165 ),
                    random_int( 116, 180 ),
                    random_int( 139, 200 )
                );
                imageline(
                    $canvas,
                    random_int( 0, 35 ),
                    random_int( 4, $height - 4 ),
                    random_int( $width - 35, $width ),
                    random_int( 4, $height - 4 ),
                    $line_color
                );
            }

            // 轻微正弦波形扰动提升抗 OCR 能力同时保持清晰可读
            $phase_x = random_int( 0, 314 ) / 100.0;
            $phase_y = random_int( 0, 314 ) / 100.0;
            for ( $y = 0; $y < $height; $y++ ) {
                $offset_x = (int) round( sin( ( $y / 7.5 ) + $phase_x ) * 1.2 );
                for ( $x = 0; $x < $width; $x++ ) {
                    $offset_y = (int) round( sin( ( $x / 18.0 ) + $phase_y ) * 1.1 );
                    $sx = min( max( $x + $offset_x, 0 ), $width - 1 );
                    $sy = min( max( $y + $offset_y, 0 ), $height - 1 );
                    $color_idx = imagecolorat( $canvas, $sx, $sy );
                    imagesetpixel( $warped, $x, $y, $color_idx );
                }
            }

            ob_start();
            imagepng( $warped, null, 6 );
            $binary = (string) ob_get_clean();
            if ( '' === $binary ) {
                return '';
            }

            return 'data:image/png;base64,' . base64_encode( $binary );
        } finally {
            imagedestroy( $canvas );
            imagedestroy( $warped );
        }
    }

    /**
     * 无 GD 扩展时的纯矢量路径兜底渲染（不包含任何明文 <text> 节点）。
     *
     * @param string $expression 算式文本。
     * @param int    $line_count 干扰线数量。
     * @return string
     */
    private function render_math_svg_path_image( $expression, $line_count ) {
        $glyphs = array(
            '0' => array( array( array( 1, 0 ), array( 3, 0 ), array( 4, 1 ), array( 4, 5 ), array( 3, 6 ), array( 1, 6 ), array( 0, 5 ), array( 0, 1 ), array( 1, 0 ) ) ),
            '1' => array( array( array( 1, 1 ), array( 2, 0 ), array( 2, 6 ) ), array( array( 1, 6 ), array( 3, 6 ) ) ),
            '2' => array( array( array( 0, 1 ), array( 1, 0 ), array( 3, 0 ), array( 4, 1 ), array( 4, 2 ), array( 0, 6 ), array( 4, 6 ) ) ),
            '3' => array( array( array( 0, 1 ), array( 1, 0 ), array( 3, 0 ), array( 4, 1 ), array( 4, 2 ), array( 2, 3 ), array( 4, 4 ), array( 4, 5 ), array( 3, 6 ), array( 1, 6 ), array( 0, 5 ) ) ),
            '4' => array( array( array( 3, 6 ), array( 3, 0 ), array( 0, 4 ), array( 4, 4 ) ) ),
            '5' => array( array( array( 4, 0 ), array( 0, 0 ), array( 0, 3 ), array( 3, 3 ), array( 4, 4 ), array( 4, 5 ), array( 3, 6 ), array( 1, 6 ), array( 0, 5 ) ) ),
            '6' => array( array( array( 3, 0 ), array( 1, 0 ), array( 0, 1 ), array( 0, 5 ), array( 1, 6 ), array( 3, 6 ), array( 4, 5 ), array( 4, 4 ), array( 3, 3 ), array( 0, 3 ) ) ),
            '7' => array( array( array( 0, 0 ), array( 4, 0 ), array( 1, 6 ) ) ),
            '8' => array( array( array( 1, 3 ), array( 0, 2 ), array( 0, 1 ), array( 1, 0 ), array( 3, 0 ), array( 4, 1 ), array( 4, 2 ), array( 3, 3 ), array( 1, 3 ), array( 0, 4 ), array( 0, 5 ), array( 1, 6 ), array( 3, 6 ), array( 4, 5 ), array( 4, 4 ), array( 3, 3 ) ) ),
            '9' => array( array( array( 1, 6 ), array( 3, 6 ), array( 4, 5 ), array( 4, 1 ), array( 3, 0 ), array( 1, 0 ), array( 0, 1 ), array( 0, 2 ), array( 1, 3 ), array( 4, 3 ) ) ),
            '+' => array( array( array( 2, 1 ), array( 2, 5 ) ), array( array( 0, 3 ), array( 4, 3 ) ) ),
            '-' => array( array( array( 0, 3 ), array( 4, 3 ) ) ),
            '=' => array( array( array( 0, 2 ), array( 4, 2 ) ), array( array( 0, 4 ), array( 4, 4 ) ) ),
            '?' => array( array( array( 0, 1 ), array( 1, 0 ), array( 3, 0 ), array( 4, 1 ), array( 4, 2 ), array( 2, 3 ), array( 2, 4 ) ), array( array( 2, 6 ), array( 2, 6 ) ) ),
        );

        $chars = str_split( (string) $expression );
        $width = 216;
        $height = 52;
        $slot_w = ( $width - 24 ) / max( 1, count( $chars ) );
        $colors = array( '#0f172a', '#1e3a8a', '#0f766e', '#7c2d12', '#334155' );

        $elements = array();
        for ( $i = 0; $i < $line_count; $i++ ) {
            $x1 = random_int( 4, 40 );
            $y1 = random_int( 6, $height - 6 );
            $x2 = random_int( $width - 40, $width - 4 );
            $y2 = random_int( 6, $height - 6 );
            $elements[] = '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="#94a3b8" stroke-width="1.2" opacity="0.55" />';
        }

        foreach ( $chars as $idx => $ch ) {
            if ( ! isset( $glyphs[ $ch ] ) ) {
                continue;
            }
            $base_x = 14 + ( $idx * $slot_w ) + random_int( -1, 2 );
            $base_y = 14 + random_int( -2, 3 );
            $scale_x = 3.2;
            $scale_y = 3.6;
            $angle = random_int( -10, 10 );
            $cx = round( $base_x + ( 2 * $scale_x ), 1 );
            $cy = round( $base_y + ( 3 * $scale_y ), 1 );
            $color = $colors[ random_int( 0, count( $colors ) - 1 ) ];

            $d_parts = array();
            foreach ( $glyphs[ $ch ] as $stroke ) {
                $cmds = array();
                foreach ( $stroke as $pt_idx => $pt ) {
                    $px = round( $base_x + ( $pt[0] * $scale_x ) + ( random_int( -3, 3 ) / 10 ), 1 );
                    $py = round( $base_y + ( $pt[1] * $scale_y ) + ( random_int( -3, 3 ) / 10 ), 1 );
                    $cmds[] = ( 0 === $pt_idx ? 'M' : 'L' ) . $px . ' ' . $py;
                }
                $d_parts[] = implode( ' ', $cmds );
            }

            $elements[] = '<path d="' . implode( ' ', $d_parts ) . '" fill="none" stroke="' . $color . '" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" transform="rotate(' . $angle . ' ' . $cx . ' ' . $cy . ')" />';
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">'
            . '<rect width="100%" height="100%" fill="#f1f5f9" />'
            . implode( '', $elements )
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }

    /**
     * 获取验证码挑战存储键。
     *
     * @param string $challenge_id 挑战 ID。
     * @return string
     */
    private function get_challenge_key( $challenge_id ) {
        return 'ds_captcha_challenge_' . sanitize_text_field( (string) $challenge_id );
    }
}
