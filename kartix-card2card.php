<?php
/**
 * Plugin Name: Kartix – Card2Card Payments for WooCommerce
 * Description: Kartix – Card2Card Payments for WooCommerce – کارت به کارت بدون درگاه در ووکامرس، با آپلود فیش محرمانه، شماره موبایل و بررسی دستی سفارش.
 * Version: 2.2.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: میثم علیان نژادی
 * Author URI: https://aliannezhadi.github.io/
 * Text Domain: kartix-card2card
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Plugin URI: https://aliannezhadi.github.io/cardtocard/
 */
if (!defined('ABSPATH')) exit;
define('CCIP_VERSION', '2.2.1');
define('CCIP_DIR', plugin_dir_path(__FILE__));
define('CCIP_URL', plugin_dir_url(__FILE__));

final class CCIP_App {
    const ID = 'ccip_bank';
    public static function en() {
        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        return stripos((string) $locale, 'fa') !== 0;
    }
    public static function t($fa, $en) {
        return self::en() ? $en : $fa;
    }

    public static function init() {
        add_action('plugins_loaded', array(__CLASS__, 'register_gateway'), 12);
        add_filter('all_plugins', array(__CLASS__, 'localized_plugin_header'));
        add_action('woocommerce_blocks_loaded', array(__CLASS__, 'register_blocks')); 
        // Map public AJAX action names to actual class method names.
        $ajax_handlers = array( 'ccip_upload_receipt' => 'upload_receipt' );
        foreach ($ajax_handlers as $action => $method) {
            add_action('wp_ajax_'.$action, array(__CLASS__, $method));
            add_action('wp_ajax_nopriv_'.$action, array(__CLASS__, $method));
        }
        add_action('woocommerce_admin_order_data_after_order_details', array(__CLASS__, 'order_data'));
        // Legacy orders list and HPOS orders list.
        add_filter('manage_edit-shop_order_columns', array(__CLASS__, 'order_list_columns'), 30);
        add_action('manage_shop_order_posts_custom_column', array(__CLASS__, 'order_list_legacy_cell'), 30, 2);
        add_filter('manage_woocommerce_page_wc-orders_columns', array(__CLASS__, 'order_list_columns'), 30);
        add_action('manage_woocommerce_page_wc-orders_custom_column', array(__CLASS__, 'order_list_hpos_cell'), 30, 2);
        add_action('admin_post_ccip_receipt', array(__CLASS__, 'receipt_download'));
        add_action('admin_post_ccip_approve_order', array(__CLASS__, 'approve_order'));
        add_action('admin_notices', array(__CLASS__, 'requires_woo'));
    }
    public static function localized_plugin_header($plugins) {
        $key = plugin_basename(__FILE__);
        if (isset($plugins[$key]) && is_array($plugins[$key])) {
            if (function_exists('is_admin') && is_admin() && !self::en()) {
                $plugins[$key]['Name'] = 'Kartix | پرداخت کارت به کارت ووکامرس';
            }
        }
        return $plugins;
    }
    public static function settings() { return (array) get_option('woocommerce_'.self::ID.'_settings', array()); }
    public static function otp_enabled() { return false; } // SMS integration is not included in the Kartix plugin.
    public static function requires_woo() {
        if (!class_exists('WooCommerce') && current_user_can('activate_plugins')) echo '<div class="notice notice-error"><p>درگاه کارت به کارت به ووکامرس نیاز دارد.</p></div>';
    }
    public static function register_gateway() {
        if (!class_exists('WC_Payment_Gateway')) return;
        require_once __DIR__.'/includes/class-gateway.php';
        add_filter('woocommerce_payment_gateways', function($gateways) { $gateways[] = 'CCIP_Gateway'; return $gateways; });
    }
    public static function register_blocks() {
        if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) return;
        require_once CCIP_DIR . 'includes/class-blocks.php';
        add_action('woocommerce_blocks_payment_method_type_registration', function($registry) {
            $registry->register(new CCIP_Blocks_Payment());
        });
    }
    public static function session_id() {
        if (!function_exists('WC') || !WC()->session) return '';
        $id = WC()->session->get_customer_id();
        return is_string($id) ? $id : (string) $id;
    }
    public static function session_key($suffix) { return 'ccip_'.hash_hmac('sha256', self::session_id().'|'.$suffix, wp_salt('auth')); }
    public static function nonce_check() {
        if (!check_ajax_referer('ccip_checkout', 'nonce', false) || !self::session_id()) wp_send_json_error(array('message'=>'نشست خرید نامعتبر است؛ صفحه را بارگذاری مجدد کنید.'), 403);
    }
    public static function digits($text) {
        return strtr((string)$text, array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
    }
    public static function phone($input) {
        $p = preg_replace('/[^0-9+]/', '', self::digits($input));
        if (preg_match('/^\+98(9\d{9})$/', $p, $m) || preg_match('/^0098(9\d{9})$/', $p, $m) || preg_match('/^98(9\d{9})$/', $p, $m) || preg_match('/^0(9\d{9})$/', $p, $m)) return '0'.$m[1];
        if (preg_match('/^(9\d{9})$/', $p, $m)) return '0'.$m[1];
        return '';
    }

    public static function bank_catalog() {
        return array(
            'saman'       => 'بانک سامان',
            'mellat'      => 'بانک ملت',
            'pasargad'    => 'بانک پاسارگاد',
            'dey'         => 'بانک دی',
            'melli'       => 'بانک ملی ایران',
            'tejarat'     => 'بانک تجارت',
            'saderat'     => 'بانک صادرات ایران',
            'keshavarzi'  => 'بانک کشاورزی',
            'shahr'       => 'بانک شهر',
            'sarmayeh'    => 'بانک سرمایه',
            'postbank'    => 'پست بانک ایران',
            'maskan'      => 'بانک مسکن',
            'mehriran'    => 'بانک قرض‌الحسنه مهر ایران',
            'sepah'       => 'بانک سپه',
            'parsian'     => 'بانک پارسیان',
            'hekmat'      => 'بانک حکمت ایرانیان',
            'eghtesad'    => 'بانک اقتصاد نوین',
            'iran_zamin'  => 'بانک ایران زمین',
            'taavon'      => 'بانک توسعه تعاون',
            'sina'        => 'بانک سینا',
            'gardeshgari' => 'بانک گردشگری',
            'refah'       => 'بانک رفاه',
            'sanatmadan'  => 'بانک صنعت و معدن',
            'custom'      => 'سایر / سفارشی',
        );
    }
    public static function detect_bank_slug($value) {
        $value = trim((string) $value);
        if ($value === '') return 'custom';
        $map = array(
            'saman'       => array('saman','سامان'),
            'mellat'      => array('mellat','ملت'),
            'pasargad'    => array('pasargad','پاسارگاد','pasarghad'),
            'dey'         => array('dey','دی'),
            'melli'       => array('melli','ملی'),
            'tejarat'     => array('tejarat','تجارت'),
            'saderat'     => array('saderat','صادرات'),
            'keshavarzi'  => array('keshavarzi','کشاورزی'),
            'shahr'       => array('shahr','شهر'),
            'sarmayeh'    => array('sarmayeh','سرمایه'),
            'postbank'    => array('postbank','پست بانک','پست‌بانک'),
            'maskan'      => array('maskan','مسکن'),
            'mehriran'    => array('mehriran','مهر ایران','قرض الحسنه مهر ایران','قرض‌الحسنه مهر ایران'),
            'sepah'       => array('sepah','سپه'),
            'parsian'     => array('parsian','پارسیان'),
            'hekmat'      => array('hekmat','حکمت'),
            'eghtesad'    => array('eghtesad','اقتصاد نوین'),
            'iran_zamin'  => array('iran_zamin','ایران زمین','ایران‌زمین'),
            'taavon'      => array('taavon','توسعه تعاون'),
            'sina'        => array('sina','سینا'),
            'gardeshgari' => array('gardeshgari','گردشگری','ghardeshghary'),
            'refah'       => array('refah','رفاه'),
            'sanatmadan'  => array('sanatmadan','صنعت و معدن','sanat o madan'),
        );
        foreach ($map as $slug => $needles) {
            foreach ($needles as $needle) {
                if ($needle && mb_stripos($value, $needle) !== false) return $slug;
            }
        }
        return 'custom';
    }

    public static function bank_cards() {
        $raw = isset(self::settings()['cards']) ? self::settings()['cards'] : '[]';
        $items = json_decode((string)$raw, true);
        if (!is_array($items)) return array();
        $out = array();
        foreach ($items as $v) {
            if (!is_array($v) || empty($v['number'])) continue;
            if (empty($v['bank_slug'])) {
                $v['bank_slug'] = self::detect_bank_slug(isset($v['bank']) ? $v['bank'] : '');
            }
            if (empty($v['bank']) && !empty($v['bank_slug'])) {
                $catalog = self::bank_catalog();
                $v['bank'] = isset($catalog[$v['bank_slug']]) ? $catalog[$v['bank_slug']] : '';
            }
            $out[] = $v;
        }
        return array_slice(array_values($out), 0, 1);
    }
    /**
     * Private receipts are kept outside the public document root, never in uploads.
     * If a host offers no such directory we fail closed instead of exposing receipts.
     * Site owners can configure a safe directory via the ccip_private_receipt_dir filter.
     */
    public static function private_dir() {
        // A receipt directory must be outside the actual web document root, not merely outside ABSPATH.
        $document_root = isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])
            ? realpath(sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT'])))
            : false;
        $wp_root = realpath(ABSPATH);
        if (!$document_root || !$wp_root) return false;
        $candidate = dirname($document_root) . '/cardtocard-private-receipts';
        $candidate = apply_filters('ccip_private_receipt_dir', $candidate);
        if (!is_string($candidate) || $candidate === '') return false;
        $parent = realpath(dirname($candidate));
        if (!$parent) return false;
        // Avoid document-root and WordPress directories (and symlinks pointing inside them).
        foreach (array($document_root, $wp_root) as $protected) {
            if (strpos($parent . DIRECTORY_SEPARATOR, $protected . DIRECTORY_SEPARATOR) === 0) return false;
        }
        if (!is_dir($candidate) && !wp_mkdir_p($candidate)) return false;
        $dir = realpath($candidate);
        if (!$dir) return false;
        foreach (array($document_root, $wp_root) as $protected) {
            if (strpos($dir . DIRECTORY_SEPARATOR, $protected . DIRECTORY_SEPARATOR) === 0) return false;
        }
        return $dir;
    }
    public static function upload_receipt() {
        self::nonce_check();
        if (!isset($_FILES['receipt']) || !is_array($_FILES['receipt'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked at start of upload_receipt().
            wp_send_json_error(array('message'=>self::t('فیش دریافت نشد.','No receipt received.')), 400);
        }
        // This AJAX endpoint is protected by the check_ajax_referer call above.
        $file = $_FILES['receipt']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked AJAX nonce; WordPress upload API validates file.
        if (!isset($file['error'], $file['size'], $file['tmp_name'], $file['name']) ||
            (int) $file['error'] !== UPLOAD_ERR_OK || (int) $file['size'] < 100 ||
            (int) $file['size'] > 5 * 1024 * 1024) {
            wp_send_json_error(array('message'=>self::t('فایل نامعتبر یا بزرگ‌تر از ۵ مگابایت است.','Invalid file or file exceeds 5 MB.')), 400);
        }
        $directory = self::private_dir();
        if (!$directory) {
            wp_send_json_error(array('message'=>self::t('فضای ذخیره‌سازی خصوصی در هاست تنظیم نشده است.','Private receipt storage is unavailable on this server.')), 503);
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $extension = strtolower(pathinfo(sanitize_file_name(wp_unslash($file['name'])), PATHINFO_EXTENSION));
        if (!in_array($extension, array('jpg', 'jpeg', 'png', 'webp', 'pdf'), true)) {
            wp_send_json_error(array('message'=>self::t('فرمت فایل مجاز نیست.','File type is not permitted.')), 400);
        }
        $original_name = (string) $file['name'];
        $file['name'] = 'receipt-' . bin2hex(random_bytes(16)) . '.' . $extension;
        // Use WordPress's upload API rather than direct move_uploaded_file().
        $filter = static function($uploads) use ($directory) {
            $uploads['path'] = $directory;
            $uploads['basedir'] = $directory;
            $uploads['url'] = '';
            $uploads['baseurl'] = '';
            $uploads['subdir'] = '';
            $uploads['error'] = false;
            return $uploads;
        };
        add_filter('upload_dir', $filter, 999);
        try {
            $result = wp_handle_upload($file, array(
                'test_form' => false,
                'mimes' => array(
                    'jpg|jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'pdf' => 'application/pdf',
                ),
            ));
        } finally {
            remove_filter('upload_dir', $filter, 999);
        }
        if (!is_array($result) || !empty($result['error']) || empty($result['file'])) {
            wp_send_json_error(array('message'=>self::t('آپلود فیش ناموفق بود.','Could not upload the receipt.')), 400);
        }
        $real_path = realpath($result['file']);
        if (!$real_path || dirname($real_path) !== $directory) {
            wp_send_json_error(array('message'=>self::t('مسیر ذخیره فیش معتبر نیست.','Invalid receipt storage path.')), 500);
        }
        $mime = (string) $result['type'];
        if (!in_array($mime, array('image/jpeg','image/png','image/webp','application/pdf'), true)) {
            wp_delete_file($real_path);
            wp_send_json_error(array('message'=>self::t('فرمت فایل مجاز نیست.','File type is not permitted.')), 400);
        }
        $token = bin2hex(random_bytes(20));
        $old = get_transient(self::session_key('receipt'));
        if (is_array($old) && !empty($old['filename'])) {
            $old_path = $directory . '/' . basename($old['filename']);
            if (is_file($old_path)) wp_delete_file($old_path);
        }
        set_transient(self::session_key('receipt'), array(
            'token' => $token, 'filename' => basename($real_path), 'mime' => $mime,
            'created' => time(),
        ), HOUR_IN_SECONDS);
        wp_send_json_success(array(
            'token' => $token,
            'name' => sanitize_file_name(wp_unslash($original_name)),
            'message' => self::t('فیش بارگذاری شد.','Receipt uploaded.'),
        ));
    }
    public static function valid_receipt($token) {
        $entry = get_transient(self::session_key('receipt'));
        $dir = self::private_dir();
        return ($dir && is_array($entry) && !empty($token) && hash_equals($entry['token'], (string)$token) && is_file($dir.'/'.basename($entry['filename']))) ? $entry : false;
    }
    public static function receipt_link($order) {
        if (!$order || !$order->get_meta('_ccip_receipt')) return '';
        return wp_nonce_url(admin_url('admin-post.php?action=ccip_receipt&order_id='.$order->get_id()), 'ccip_receipt_'.$order->get_id());
    }
    public static function order_data($order) {
        if (!is_a($order, 'WC_Order') || $order->get_payment_method() !== self::ID) return;
        $bank = $order->get_meta('_ccip_bank_label');
        $phone = $order->get_meta('_ccip_phone');
        $iban = $order->get_meta('_ccip_bank_iban');
        $verified = $order->get_meta('_ccip_phone_verified') === 'yes';
        $verification = $verified ? self::t('تأییدشده با پیامک', 'Verified by SMS') : self::t('تأیید پیامکی ثبت نشده / غیرفعال', 'SMS verification disabled / not recorded');
        echo '<div class="order_data_column"><h3>اطلاعات کارت به کارت</h3>';
        echo '<p><strong>بانک مقصد:</strong> '.esc_html($bank).'</p>';
        if ($iban) echo '<p><strong>شبا:</strong> <span dir="ltr">'.esc_html($iban).'</span></p>';
        echo '<p><strong>شماره واریزکننده:</strong> <span dir="ltr">'.esc_html($phone).'</span></p>';
        echo '<p><strong>صحت‌سنجی شماره:</strong> '.esc_html($verification).'</p>';
        if (self::receipt_link($order)) echo '<p><a class="button" href="'.esc_url(self::receipt_link($order)).'">دانلود فیش واریزی (محرمانه)</a></p>';
        echo '<p><strong>وضعیت مالی:</strong> بررسی واریز توسط مدیر الزامی است.</p>';
        echo '</div>';
    }
    public static function order_list_columns($columns) {
        if (!is_array($columns)) return $columns;
        $columns['ccip_receipt_info'] = self::t('فیش / موبایل کارت به کارت', 'Receipt / Transfer phone');
        $columns['ccip_approve'] = self::t('تأیید پرداخت', 'Approve payment');
        return $columns;
    }
    public static function order_list_legacy_cell($column, $post_id) {
        if ($column !== 'ccip_receipt_info' && $column !== 'ccip_approve') return;
        $order = wc_get_order($post_id);
        if ($column === 'ccip_approve') self::order_approve_cell($order);
        else self::order_list_cell($order);
    }
    public static function order_list_hpos_cell($column, $order) {
        if ($column !== 'ccip_receipt_info' && $column !== 'ccip_approve') return;
        if ($column === 'ccip_approve') self::order_approve_cell($order);
        else self::order_list_cell($order);
    }
    public static function order_list_cell($order) {
        if (!is_a($order, 'WC_Order') || $order->get_payment_method() !== self::ID) {
            echo '&mdash;';
            return;
        }
        $phone = $order->get_meta('_ccip_phone');
        echo '<span dir="ltr">'.esc_html($phone).'</span>';
        echo '<br><small>'.esc_html($order->get_meta('_ccip_phone_verified') === 'yes' ? self::t('✓ شماره تأییدشده', '✓ Phone verified') : self::t('بدون تأیید پیامکی', 'Not SMS verified')).'</small>';
        $link = self::receipt_link($order);
        if ($link) echo '<br><a href="'.esc_url($link).'">دریافت فیش</a>';
    }
    public static function order_approve_cell($order) {
        if (!is_a($order, 'WC_Order') || $order->get_payment_method() !== self::ID) {
            echo '&mdash;';
            return;
        }
        if ($order->has_status('completed')) {
            echo '<span style="color:#138354">✓ تکمیل‌شده</span>';
            return;
        }
        if (!$order->has_status('on-hold') || !current_user_can('manage_woocommerce')) {
            echo '&mdash;';
            return;
        }
        echo '<form action="'.esc_url(admin_url('admin-post.php')).'" method="post" style="margin:0">';
        echo '<input type="hidden" name="action" value="ccip_approve_order">';
        echo '<input type="hidden" name="order_id" value="'.esc_attr($order->get_id()).'">';
        wp_nonce_field('ccip_approve_order_' . $order->get_id());
        echo '<button type="submit" class="button button-primary" '
            .'onclick="return confirm(\'آیا وصول وجه را بررسی کرده‌اید و می‌خواهید سفارش را تکمیل کنید؟\');"'
            .'>تأیید</button>';
        echo '</form>';
    }
    public static function approve_order() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('اجازه تأیید سفارش ندارید.', '', array('response' => 403));
        }
        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        if (!isset($_SERVER['REQUEST_METHOD']) || sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) !== 'POST') wp_die('روش درخواست نامعتبر است.', '', array('response' => 405));
        if (!$order_id) wp_die('شناسه سفارش نامعتبر است.', '', array('response' => 400));
        check_admin_referer('ccip_approve_order_' . $order_id);
        $order = wc_get_order($order_id);
        if (!is_a($order, 'WC_Order') || $order->get_payment_method() !== self::ID) {
            wp_die('این سفارش متعلق به روش کارت به کارت نیست.', '', array('response' => 400));
        }
        if (!$order->has_status('on-hold')) {
            wp_die('فقط سفارش‌های کارت به کارت در انتظار بررسی قابل تأیید هستند.', '', array('response' => 409));
        }
        $order->update_status('completed', 'وصول وجه کارت به کارت توسط مدیر بررسی و تأیید شد.');
        $redirect = wp_get_referer();
        if (!$redirect || strpos($redirect, admin_url()) !== 0) {
            $redirect = admin_url('admin.php?page=wc-orders');
        }
        wp_safe_redirect(add_query_arg('ccip_approved', $order_id, $redirect));
        exit;
    }
    public static function receipt_download() {
        if (!current_user_can('manage_woocommerce')) wp_die('دسترسی غیرمجاز', '', array('response'=>403));
        $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        check_admin_referer('ccip_receipt_'.$order_id);
        $order = wc_get_order($order_id);
        if (!$order || $order->get_payment_method() !== self::ID) wp_die('سفارش پیدا نشد');
        $name = basename((string)$order->get_meta('_ccip_receipt'));
        $dir = self::private_dir();
        if (!$dir || !$name || !is_file($dir.'/'.$name)) wp_die('فیش موجود نیست');
        $mime = (string)$order->get_meta('_ccip_receipt_mime');
        if (!in_array($mime, array('image/jpeg','image/png','image/webp','application/pdf'), true)) $mime='application/octet-stream';
        nocache_headers();
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="receipt-'.$order_id.'.'.pathinfo($name, PATHINFO_EXTENSION).'"');
        header('X-Content-Type-Options: nosniff');
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (!WP_Filesystem()) wp_die('Receipt cannot be read.');
        global $wp_filesystem;
        $bytes = $wp_filesystem->get_contents($dir . '/' . $name);
        if (false === $bytes) wp_die('Receipt cannot be read.');
        echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary download, never HTML.

        exit;
    }
}
CCIP_App::init();
