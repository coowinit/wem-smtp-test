<?php
/**
 * Plugin Name: WEM SMTP Test
 * Description: Administrator-only WordPress mail diagnostics and manual test messages. Does not configure SMTP or store credentials.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: WEM
 * License: GPL-2.0-or-later
 * Text Domain: wem-smtp-test
 */

defined( 'ABSPATH' ) || exit;

final class WEM_SMTP_Test {
    private const CAP = 'manage_options';
    private const SLUG = 'wem-smtp-test';

    public static function init(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ) );
    }

    public static function menu(): void {
        add_management_page( 'WEM SMTP Test', 'SMTP Test', self::CAP, self::SLUG, array( self::class, 'page' ) );
    }

    private static function setting( string $key, bool $secret = false ): string {
        if ( ! defined( $key ) ) { return '未配置'; }
        $value = constant( $key );
        if ( $secret ) { return is_string( $value ) && '' !== $value ? '已配置（隐藏）' : '未配置'; }
        if ( is_bool( $value ) ) { return $value ? 'Yes' : 'No'; }
        if ( ! is_string( $value ) && ! is_int( $value ) ) { return '类型无效'; }
        return '' === $value ? 'None' : (string) $value;
    }

    private static function mask_email( string $key ): string {
        if ( ! defined( $key ) || ! is_string( constant( $key ) ) || '' === constant( $key ) ) { return '未配置'; }
        $value = constant( $key );
        $at = strrpos( $value, '@' );
        return false === $at ? '已配置（隐藏）' : '***' . substr( $value, $at );
    }

    // Never display raw PHPMailer errors or WP_Error data (may include credentials and message content).
    private static function classify( string $message ): string {
        $m = strtolower( $message );
        if ( preg_match( '/authenticat|authentication|535|534|authorization/', $m ) ) { return 'SMTP 身份验证失败：检查授权码、账号及邮箱 SMTP 服务设置。'; }
        if ( preg_match( '/certificate|ssl|tls|crypto|openssl/', $m ) ) { return '加密或证书相关错误：检查端口、加密方式及 PHP CA 证书配置。'; }
        if ( preg_match( '/connect|timed out|timeout|network|resolve|socket/', $m ) ) { return '连接失败或超时：检查网络、防火墙、SMTP 地址和端口。'; }
        if ( preg_match( '/recipient|address|550|553|554/', $m ) ) { return '地址或邮件策略拒绝：检查收件地址及邮箱服务商限制。'; }
        if ( preg_match( '/sender|from|relay/', $m ) ) { return '发件人或中继限制：检查 From 与授权账号是否匹配。'; }
        return '邮件发送失败，未识别具体原因。为避免泄露凭据，不显示原始错误。';
    }

    private static function post( string $key ): string {
        return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
    }

    private static function send( string $to, string $subject, string $body ): array {
        if ( ! is_email( $to ) || strlen( $to ) > 254 || preg_match( '/[\r\n,;]/', $to ) ) {
            return array( 'ok' => false, 'message' => '请输入一个有效的收件邮箱。' );
        }
        if ( '' === trim( $subject ) || strlen( $subject ) > 300 || preg_match( '/[\r\n]/', $subject ) || '' === trim( $body ) || strlen( $body ) > 16000 ) {
            return array( 'ok' => false, 'message' => '标题和正文不能为空；标题不得换行，标题最多 300 字节，正文最多 16000 字节。' );
        }
        // Fail closed when this theme's SMTP config is enabled but missing/invalid.
        if ( defined( 'WEM_SMTP_ENABLED' ) && true === WEM_SMTP_ENABLED ) {
            if ( ! function_exists( 'wem_blueprint_smtp_settings' ) || false === has_action( 'phpmailer_init', 'wem_blueprint_smtp_init' ) ) {
                return array( 'ok' => false, 'message' => '已启用 WEM SMTP 常量，但未检测到主题 SMTP 模块。请检查 inc/smtp.php 是否加载。未发送邮件。' );
            }
            if ( null === wem_blueprint_smtp_settings() ) {
                return array( 'ok' => false, 'message' => '主题 SMTP 配置无效，未发送邮件。' );
            }
        }
        $error = '';
        $transport = '未观察到 phpmailer_init';
        $seen = false;
        $failure = static function ( $e ) use ( &$error ): void {
            if ( is_wp_error( $e ) ) { $error = self::classify( $e->get_error_message() ); }
        };
        $observe = static function ( $mailer ) use ( &$transport, &$seen ): void {
            $seen = true;
            $transport = isset( $mailer->Mailer ) && is_string( $mailer->Mailer ) ? $mailer->Mailer : '未知';
        };
        add_action( 'wp_mail_failed', $failure );
        add_action( 'phpmailer_init', $observe, PHP_INT_MAX );
        $start = microtime( true );
        $ok = false;
        try {
            $ok = true === wp_mail( $to, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
        } catch ( Throwable $e ) {
            $error = self::classify( $e->getMessage() );
        } finally {
            remove_action( 'wp_mail_failed', $failure );
            remove_action( 'phpmailer_init', $observe, PHP_INT_MAX );
        }
        $elapsed = number_format( microtime( true ) - $start, 2 );
        if ( $ok ) {
            $message = 'wp_mail() 返回 true。请到收件箱和垃圾邮件文件夹核实实际到达情况。';
            if ( ! $seen || 'smtp' !== strtolower( $transport ) ) { $message .= ' 本次未确认使用 SMTP，可能由其他邮件机制处理。'; }
        } else {
            $message = $error ?: 'wp_mail() 返回 false，但未捕获具体错误；可能被 pre_wp_mail 过滤器拦截。';
        }
        return array( 'ok' => $ok, 'message' => $message, 'transport' => $transport, 'elapsed' => $elapsed );
    }

    public static function page(): void {
        if ( ! current_user_can( self::CAP ) ) { wp_die( 'Access denied.' ); }
        $to = '';
        $subject = 'WordPress SMTP Test';
        $body = "This is a test email sent from WordPress.\n中文邮件测试。";
        $result = null;
        if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['wem_smtp_test_send'] ) ) {
            check_admin_referer( 'wem_smtp_test_send', 'wem_smtp_test_nonce' );
            $to = trim( self::post( 'wem_to' ) );
            $subject = self::post( 'wem_subject' );
            $body = self::post( 'wem_body' );
            $result = self::send( $to, $subject, $body );
        }
        $rows = array(
            'WordPress' => get_bloginfo( 'version' ), 'PHP Version' => PHP_VERSION, 'PHP SAPI' => PHP_SAPI,
            'OpenSSL' => extension_loaded( 'openssl' ) ? 'Enabled' : 'Disabled',
            'SMTP Enabled (WEM)' => self::setting( 'WEM_SMTP_ENABLED' ),
            'SMTP Host' => self::setting( 'WEM_SMTP_HOST' ), 'SMTP Port' => self::setting( 'WEM_SMTP_PORT' ),
            'Encryption' => self::setting( 'WEM_SMTP_SECURE' ), 'Authentication' => self::setting( 'WEM_SMTP_AUTH' ),
            'Username' => self::mask_email( 'WEM_SMTP_USERNAME' ), 'Password' => self::setting( 'WEM_SMTP_PASSWORD', true ),
            'From' => self::mask_email( 'WEM_SMTP_FROM' ), 'From Name' => self::setting( 'WEM_SMTP_FROM_NAME' ),
            'Theme SMTP Hook' => false !== has_action( 'phpmailer_init', 'wem_blueprint_smtp_init' ) ? 'Registered' : 'Not detected',
        );
        ?>
        <div class="wrap" style="max-width:900px">
            <h1>WEM SMTP Test <small style="font-size:13px">v1.0.0</small></h1>
            <p>独立检测 WordPress 邮件传输。只读取现有配置，不保存密码，不创建数据库表。</p>
            <?php if ( null !== $result ) : ?>
                <div class="notice <?php echo $result['ok'] ? 'notice-success' : 'notice-error'; ?> inline" role="status">
                    <p><strong><?php echo $result['ok'] ? '发送调用成功' : '发送未成功'; ?></strong> — <?php echo esc_html( $result['message'] ); ?></p>
                    <?php if ( isset( $result['transport'] ) ) : ?><p>Observed transport: <code><?php echo esc_html( $result['transport'] ); ?></code> · <?php echo esc_html( $result['elapsed'] ); ?> s</p><?php endif; ?>
                </div>
            <?php endif; ?>
            <h2>SMTP Configuration &amp; Environment</h2>
            <table class="widefat striped"><tbody>
                <?php foreach ( $rows as $label => $value ) : ?>
                    <tr><th scope="row" style="width:35%"><strong><?php echo esc_html( $label ); ?></strong></th><td><?php echo esc_html( $value ); ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>
            <p class="description">以上为当前 PHP 环境和 WEM 常量，不代表服务器认证或实际邮件投递已成功。其他 SMTP 插件的配置不在此表中显示。</p>
            <h2>Send Test Email</h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=' . self::SLUG ) ); ?>">
                <?php wp_nonce_field( 'wem_smtp_test_send', 'wem_smtp_test_nonce' ); ?>
                <table class="form-table" role="presentation"><tbody>
                    <tr><th scope="row"><label for="wem_to">To Email</label></th><td><input class="regular-text" type="email" name="wem_to" id="wem_to" maxlength="254" required value="<?php echo esc_attr( $to ); ?>"><p class="description">请填写自己控制的测试邮箱。</p></td></tr>
                    <tr><th scope="row"><label for="wem_subject">Subject</label></th><td><input class="regular-text" name="wem_subject" id="wem_subject" required maxlength="100" value="<?php echo esc_attr( $subject ); ?>"></td></tr>
                    <tr><th scope="row"><label for="wem_body">Message</label></th><td><textarea class="large-text" name="wem_body" id="wem_body" rows="6" required maxlength="4000"><?php echo esc_textarea( $body ); ?></textarea></td></tr>
                </tbody></table>
                <?php submit_button( 'Send Test Email', 'primary', 'wem_smtp_test_send' ); ?>
            </form>
            <p class="description">点击一次即尝试发送真实邮件。结果页刷新可能重复提交，请勿刷新或重复点击。测试结束可停用插件。</p>
        </div>
        <?php
    }
}
WEM_SMTP_Test::init();
