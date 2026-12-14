<?php
if (!defined('ABSPATH')) exit;

class CCIP_Gateway extends WC_Payment_Gateway {
    public function __construct() {
        $this->id = CCIP_App::ID;
        $this->method_title = CCIP_App::t('کارت به کارت هوشمند','Smart bank transfer');
        $this->method_description = CCIP_App::t('پرداخت کارت به کارت با بارگذاری محرمانه فیش و تأیید دستی سفارش.','Kartix offline card-to-card transfer with private receipt uploads and manual approval.');
        $this->has_fields = true;
        $this->supports = array('products');
        $this->init_form_fields();
        $this->init_settings();
        $this->title = $this->get_option('title', CCIP_App::t('کارت به کارت','Bank transfer'));
        $this->description = $this->get_option('description', CCIP_App::t('پس از انتقال وجه، کارت مقصد را انتخاب و فیش را بارگذاری کنید.','After transferring the funds, select the destination bank card and upload the receipt.'));
        $this->enabled = $this->get_option('enabled', 'no');
        if (CCIP_App::en()) {
            if ($this->title === 'کارت به کارت') $this->title = 'Bank transfer';
            if ($this->description === 'پس از انتقال وجه، کارت مقصد را انتخاب و فیش را بارگذاری کنید.') {
                $this->description = 'After transferring funds, choose the destination bank card and upload your receipt.';
            }
        }
        add_action('woocommerce_update_options_payment_gateways_'.$this->id, array($this, 'process_admin_options'));
        add_action('wp_enqueue_scripts', array($this, 'assets'));
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array('title'=>CCIP_App::t('فعال‌سازی','Enable'),'type'=>'checkbox','label'=>CCIP_App::t('فعال باشد','Enable payment method'),'default'=>'no'),
            'title' => array('title'=>CCIP_App::t('عنوان درگاه','Payment title'),'type'=>'text','default'=>CCIP_App::t('کارت به کارت','Bank transfer')),
            'description' => array('title'=>CCIP_App::t('توضیحات','Description'),'type'=>'textarea','default'=>CCIP_App::t('پس از انتقال وجه، کارت مقصد را انتخاب و فیش را بارگذاری کنید.','Transfer the amount to the destination card and upload your receipt.')),
            'cards' => array('title'=>CCIP_App::t('کارت بانکی','Bank card'),'type'=>'cards'),
            'approval' => array('title'=>CCIP_App::t('روش رسیدگی به سفارش','Order handling'),'type'=>'select','default'=>'manual',
                'options'=>array('manual'=>CCIP_App::t('تأیید دستی (در انتظار بررسی)','Manual approval (on hold)')),
                'description'=>CCIP_App::t('واریز باید توسط مدیر بررسی شود.','Bank transfers must be verified by an administrator.')),
        );
    }

    /** Render real HTML form fields; no JavaScript is required for saving. */
    public function generate_cards_html($key, $data) {
        $cards = CCIP_App::bank_cards();
        $card = isset($cards[0]) && is_array($cards[0]) ? $cards[0] : array();
        $catalog = CCIP_App::bank_catalog();
        $slug = isset($card['bank_slug']) && isset($catalog[$card['bank_slug']])
            ? $card['bank_slug'] : CCIP_App::detect_bank_slug(isset($card['bank']) ? $card['bank'] : '');
        ob_start();
        echo '<tr valign="top"><th scope="row">'.esc_html(CCIP_App::t('کارت بانکی','Bank card')).'</th><td>';
        wp_nonce_field('ccip_card_settings', 'ccip_card_nonce');
        echo '<div class="ccip-admin-card-fixed">';
        echo '<label>'.esc_html(CCIP_App::t('انتخاب بانک','Choose bank'));
        echo '<select name="ccip_single_bank_slug">';
        foreach ($catalog as $value => $name) {
            echo '<option value="'.esc_attr($value).'" '.selected($slug,$value,false).'>'.esc_html($name).'</option>';
        }
        echo '</select></label>';
        foreach (array(
            'holder'=>CCIP_App::t('نام صاحب کارت','Cardholder name'),
            'number'=>CCIP_App::t('شماره کارت ۱۶ رقمی','16-digit card number'),
            'iban'=>CCIP_App::t('شماره شبا','IBAN'),
        ) as $field=>$label) {
            echo '<label>'.esc_html($label);
            echo '<input type="text" name="ccip_single_'.esc_attr($field).'" value="'.esc_attr(isset($card[$field]) ? $card[$field] : '').'" autocomplete="off"';
            if ($field === 'number') echo ' inputmode="numeric"';
            echo '></label>';
        }
        echo '</div>';
        echo '<p class="description">'.esc_html(CCIP_App::t('اطلاعات یک کارت را وارد کنید و دکمه «ذخیره تغییرات» پایین صفحه را بزنید.','Enter one bank card and click Save changes at the bottom of the settings page.')).'</p>';
        echo '<p class="description">'.esc_html(CCIP_App::t('برای این روش پرداخت یک کارت مقصد تنظیم کنید.','Configure one destination bank card for this payment method.')).'</p>';
        echo '</td></tr>';
        return ob_get_clean();
    }

    /** WooCommerce invokes this while saving gateway form fields. */
    public function validate_cards_field($key, $value) {
        // Require the specific card-settings nonce as well as WooCommerce's admin nonce.
        $card_nonce = isset($_POST['ccip_card_nonce']) ? sanitize_text_field(wp_unslash($_POST['ccip_card_nonce'])) : '';
        if (!wp_verify_nonce($card_nonce, 'ccip_card_settings')) return (string)$this->get_option('cards','[]');
        if (!isset($_POST['ccip_single_bank_slug'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after WooCommerce admin settings nonce validation.
            return (string)$this->get_option('cards','[]');
        }
        $old = (string)$this->get_option('cards','[]');
        $get = function($name) {
            return isset($_POST[$name]) && is_scalar($_POST[$name]) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce settings nonce verified by caller.
                ? sanitize_text_field(wp_unslash($_POST[$name])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce settings nonce verified by caller.
        };
        $holder = $get('ccip_single_holder');
        $raw_number = CCIP_App::digits($get('ccip_single_number'));
        $number = preg_replace('/[^0-9]/','',$raw_number);
        $iban = strtoupper(preg_replace('/\s+/u','',CCIP_App::digits($get('ccip_single_iban'))));
        $slug = sanitize_key($get('ccip_single_bank_slug'));
        $catalog = CCIP_App::bank_catalog();
        if (!isset($catalog[$slug])) $slug = 'custom';
        // Keeping the existing card if user submits invalid values prevents silent data loss.
        if ($holder === '' || !preg_match('/^\d{16}$/',$number) || ($iban !== '' && !preg_match('/^IR\d{24}$/',$iban))) {
            if (class_exists('WC_Admin_Settings')) {
                WC_Admin_Settings::add_error(CCIP_App::t(
                    'کارت ذخیره نشد: نام دارنده و شماره کارت ۱۶ رقمی الزامی است؛ شماره شبا در صورت ورود باید با IR شروع شود و ۲۴ رقم داشته باشد.',
                    'Bank card not saved: cardholder and 16-digit card number are required. If provided, IBAN must start with IR followed by 24 digits.'
                ));
            }
            return $old;
        }
        $bank = $slug === 'custom' ? CCIP_App::t('سایر بانک‌ها','Other bank') : $catalog[$slug];
        return wp_json_encode(array(array(
            'bank_slug'=>$slug,
            'bank'=>$bank,
            'holder'=>$holder,
            'number'=>$number,
            'iban'=>$iban,
        )),JSON_UNESCAPED_UNICODE);
    }

    /** Persist the single card independently of WooCommerce custom field dispatch. */
    public function process_admin_options() {
        // WooCommerce verifies its own settings nonce; require ours for card fields.
        $saved = parent::process_admin_options();
        $card_nonce = isset($_POST['ccip_card_nonce']) ? sanitize_text_field(wp_unslash($_POST['ccip_card_nonce'])) : '';
        if (!wp_verify_nonce($card_nonce, 'ccip_card_settings')) return $saved;
        if ($saved === false || !isset($_POST['ccip_single_bank_slug'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Parent validated WooCommerce settings nonce.
            return $saved;
        }
        if (!current_user_can('manage_woocommerce')) {
            return false;
        }
        $existing = (string) $this->get_option('cards', '[]');
        $encoded  = $this->validate_cards_field('cards', $existing);
        if ($encoded === $existing || !is_string($encoded)) {
            return $saved;
        }
        $settings = (array) get_option('woocommerce_' . $this->id . '_settings', array());
        $settings['cards'] = $encoded;
        $updated = update_option('woocommerce_' . $this->id . '_settings', $settings);
        $this->settings = $settings;
        if (!$updated && get_option('woocommerce_' . $this->id . '_settings', array()) !== $settings) {
            if (class_exists('WC_Admin_Settings')) {
                WC_Admin_Settings::add_error(CCIP_App::t('ذخیره کارت بانکی ناموفق بود. لطفاً دسترسی نوشتن در پایگاه داده را بررسی کنید.', 'Could not save the bank card. Please check database permissions.'));
            }
            return false;
        }
        if (class_exists('WC_Admin_Settings')) {
            WC_Admin_Settings::add_message(CCIP_App::t('اطلاعات کارت بانکی ذخیره شد.', 'Bank card saved successfully.'));
        }
        return $saved;
    }

    public function assets() {
        if (!is_checkout() || is_order_received_page()) return;
        wp_enqueue_style('ccip-checkout', CCIP_URL.'assets/checkout.css', array(), CCIP_VERSION);
        wp_enqueue_script('ccip-checkout', CCIP_URL.'assets/checkout.js', array('jquery'), CCIP_VERSION, true);
        wp_localize_script('ccip-checkout', 'CCIP', array(
            'ajax'       => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('ccip_checkout'),
            'otpEnabled' => false,
            'messages'   => array(
                'badResponse'=>CCIP_App::t('پاسخ نامعتبر دریافت شد.','Invalid server response.'),
                'serverFail'=>CCIP_App::t('ارتباط با سرور ناموفق بود','Server connection failed'),
                'tooBig'=>CCIP_App::t('حجم فیش بیشتر از ۵ مگابایت است.','Receipt exceeds the 5 MB limit.'),
                'uploading'=>CCIP_App::t('در حال بارگذاری امن فیش...','Uploading your receipt securely...'),
                'uploaded'=>CCIP_App::t('فیش بارگذاری شده: ','Receipt uploaded: '),
                'done'=>CCIP_App::t('فیش بارگذاری شد.','Receipt uploaded.'),
                'send'=>CCIP_App::t('ارسال کد','Send code'),
                'verify'=>CCIP_App::t('تأیید کد','Verify code'),
            ),
        ));
    }

    public function admin_options() {
        wp_enqueue_style('ccip-admin', CCIP_URL.'assets/admin.css', array(), CCIP_VERSION);
        parent::admin_options();
    }

    public function is_available() {
        return parent::is_available() && count(CCIP_App::bank_cards()) > 0;
    }

    private function format_iban($iban) {
        $iban = strtoupper(preg_replace('/\s+/', '', CCIP_App::digits((string) $iban)));
        if ($iban && strpos($iban, 'IR') !== 0 && preg_match('/^\d{24,26}$/', $iban)) {
            $iban = 'IR' . ltrim($iban, '0');
        }
        return $iban ? trim(chunk_split($iban, 4, ' ')) : '';
    }

    public function payment_fields() {
        if ($this->description) echo '<p>'.esc_html($this->description).'</p>';
        $cards = CCIP_App::bank_cards();
        $otp_enabled = false; // Kartix does not send SMS messages.

        echo '<div id="ccip-app" class="'.(CCIP_App::en() ? 'ccip-lang-en' : 'ccip-lang-fa').'" dir="'.(CCIP_App::en() ? 'ltr' : 'rtl').'">';
        echo '<div class="ccip-cards">';
        foreach ($cards as $i => $card) {
            $number = preg_replace('/\D/', '', (string) $card['number']);
            $formatted = implode(' ', str_split($number, 4));
            $iban = $this->format_iban(isset($card['iban']) ? $card['iban'] : '');
            $bank_badge = function_exists('mb_substr') ? mb_substr((string) $card['bank'], 0, 2) : substr((string) $card['bank'], 0, 2);
            $bank_slug = !empty($card['bank_slug']) ? sanitize_html_class($card['bank_slug']) : 'custom';
            
            echo '<label class="ccip-card ccip-bank-'.esc_attr($bank_slug).'">';
            echo '<input type="radio" name="ccip_card" value="'.esc_attr($i).'" required>';
            echo '<span class="ccip-card-face">';
            echo '<span class="ccip-card-topline"><span class="ccip-sim">CHIP</span><span class="ccip-contactless">)))</span></span>';
            echo '<span class="ccip-card-head"><strong>'.esc_html($card['bank']).'</strong><span class="ccip-bank-badge">'.esc_html($bank_badge).'</span></span>';
            echo '<span class="ccip-card-number" dir="ltr">'.esc_html($formatted).'</span>';
            if ($iban) {
                echo '<span class="ccip-card-iban"><small>'.esc_html(CCIP_App::t('شبا','IBAN')).'</small><b class="ccip-iban-value" dir="ltr">'.esc_html($iban).'</b></span>';
            }
            echo '<span class="ccip-card-footer">';
            echo '<span class="ccip-card-holder">'.esc_html($card['holder']).'</span>';
            echo '<span class="ccip-check">✓</span>';
            echo '</span>';
            echo '</span>';
            echo '</label>';
        }
        echo '</div>';

        echo '<p class="ccip-copy-feedback" role="status" aria-live="polite"></p>';

        echo '<div class="ccip-form-grid">';
        echo '<div class="ccip-control"><label for="ccip-receipt">'.esc_html(CCIP_App::t('آپلود تصویر فیش واریز یا PDF','Upload transfer receipt image or PDF')).' <b>*</b></label><input id="ccip-receipt" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"><small>'.esc_html(CCIP_App::t('حداکثر ۵ مگابایت، نگهداری خصوصی خارج از public_html','Maximum 5 MB; securely stored outside public_html')).'</small><div id="ccip-upload-msg" aria-live="polite"></div><input type="hidden" name="ccip_receipt_token" id="ccip_receipt_token"></div>';
        echo '<div class="ccip-control ccip-phone-control"><label for="ccip-phone">'.esc_html(CCIP_App::t('شماره موبایل واریزکننده','Sender mobile number')).' <b>*</b></label>';
        echo '<div class="ccip-phone-row"><input id="ccip-phone" name="ccip_phone" type="tel" autocomplete="tel" placeholder="09123456789" inputmode="tel" required>';
        if ($otp_enabled) {
            echo '<button class="button" type="button" id="ccip-send">'.esc_html(CCIP_App::t('ارسال کد صحت‌سنجی','Send verification code')).'</button>';
        }
        echo '</div>';
        if ($otp_enabled) {
            echo '<span id="ccip-send-msg" class="ccip-send-msg" aria-live="polite"></span>';
        } else {
            echo '<small class="ccip-otp-off-note">'.esc_html(CCIP_App::t('این شماره همراه سفارش ثبت می‌شود.','This number is saved with the order.')).'</small>';
        }
        echo '</div>';
        echo '</div>';

        if ($otp_enabled) {
            echo '<div class="ccip-control ccip-code-wrap is-hidden" id="ccip-code-wrap">';
            echo '<label for="ccip-code">کد پیامک‌شده <b>*</b></label>';
            echo '<div class="ccip-code-row"><input id="ccip-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="کد ۶ رقمی"><button type="button" class="button" id="ccip-verify">'.esc_html(CCIP_App::t('تأیید شماره','Verify phone')).'</button></div>';
            echo '<span id="ccip-verify-msg" aria-live="polite"></span>';
            echo '</div>';
        }

        echo '<p class="ccip-disclaimer">'.esc_html(CCIP_App::t('بارگذاری فیش به معنی دریافت وجه نیست. واریز توسط مدیر بررسی می‌شود.','Uploading a receipt does not prove payment. An administrator will review the transfer.')).'</p>';
        echo '</div>';
    }

    /** Confirm a classic checkout form nonce; Store API verifies its own request nonce. */
    private function checkout_authorized() {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            // WooCommerce Store API authenticates and validates the REST checkout request.
            return true;
        }
        $nonce = isset($_POST['woocommerce-process-checkout-nonce'])
            ? sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce']))
            : '';
        if ('' === $nonce && isset($_POST['_wpnonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['_wpnonce']));
        }
        return $nonce && wp_verify_nonce($nonce, 'woocommerce-process_checkout');
    }

    public function validate_fields() {
        // Also verify the classic checkout nonce locally; Store API does this itself.
        if (!$this->checkout_authorized()) {
            wc_add_notice(CCIP_App::t('نشست پرداخت منقضی شده است. صفحه را تازه کنید.', 'Checkout session expired. Please reload the page.'), 'error');
            return false;
        }
        $card = isset($_POST['ccip_card']) ? absint(wp_unslash($_POST['ccip_card'])) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.
        $cards = CCIP_App::bank_cards();
        $phone = CCIP_App::phone(isset($_POST['ccip_phone']) ? sanitize_text_field(wp_unslash($_POST['ccip_phone'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.
        $token = isset($_POST['ccip_receipt_token']) ? sanitize_text_field(wp_unslash($_POST['ccip_receipt_token'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.
        $otp_enabled = false; // Kartix does not send SMS messages.
        $ok = true;
        if (!isset($_POST['ccip_card']) || !isset($cards[$card])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.
            wc_add_notice(CCIP_App::t('لطفاً کارت بانکی مقصد را انتخاب کنید.','Please select the destination bank card.'), 'error');
            $ok = false;
        }
        if (!$phone) {
            wc_add_notice(CCIP_App::t('لطفاً شماره موبایل واریزکننده را وارد کنید.','Please enter the sender mobile number.'), 'error');
            $ok = false;
        }
        if ($otp_enabled && $phone !== get_transient(CCIP_App::session_key('verified'))) {
            wc_add_notice(CCIP_App::t('ابتدا شماره موبایل واریزکننده را با پیامک تأیید کنید.','Please verify the sender mobile number.'), 'error');
            $ok = false;
        }
        if (!CCIP_App::valid_receipt($token)) {
            wc_add_notice(CCIP_App::t('لطفاً فیش واریز معتبر بارگذاری کنید.','Please upload a valid transfer receipt.'), 'error');
            $ok = false;
        }
        return $ok;
    }

    public function process_payment($order_id) {
        // Check classic checkout nonce here too; Store API authenticates REST requests.
        if (!$this->checkout_authorized()) return array('result'=>'failure');
        $order = wc_get_order($order_id);
        if (!$order || !$this->validate_fields()) return array('result'=>'failure');

        $card_index = isset($_POST['ccip_card']) ? absint(wp_unslash($_POST['ccip_card'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.
        $cards = CCIP_App::bank_cards();
        if (!isset($cards[$card_index])) return array('result'=>'failure');
        $card = $cards[$card_index];
        $phone = CCIP_App::phone(isset($_POST['ccip_phone']) ? sanitize_text_field(wp_unslash($_POST['ccip_phone'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.
        $receipt = CCIP_App::valid_receipt(isset($_POST['ccip_receipt_token']) ? sanitize_text_field(wp_unslash($_POST['ccip_receipt_token'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by checkout_authorized() before accessing payment form data.

        $order->update_meta_data('_ccip_bank_label', $card['bank'].' - '.$card['holder'].' - ****'.substr($card['number'], -4));
        $order->update_meta_data('_ccip_bank_slug', isset($card['bank_slug']) ? sanitize_key($card['bank_slug']) : 'custom');
        $order->update_meta_data('_ccip_bank_number', $card['number']);
        $order->update_meta_data('_ccip_bank_iban', isset($card['iban']) ? (string) $card['iban'] : '');
        $order->update_meta_data('_ccip_phone', $phone);
        $order->update_meta_data('_ccip_phone_verified', 'no');
        $order->update_meta_data('_ccip_receipt', $receipt['filename']);
        $order->update_meta_data('_ccip_receipt_mime', $receipt['mime']);
        $order->save();

        delete_transient(CCIP_App::session_key('verified'));
        delete_transient(CCIP_App::session_key('receipt'));

        $automatic = false; // Transfers always require a manual review.
        $order->update_status(
            $automatic ? 'processing' : 'on-hold',
            $automatic ? 'ثبت خودکار طبق تنظیم مدیر؛ وصول وجه توسط بانک تأیید نشده است.' : 'در انتظار بررسی و تأیید فیش کارت به کارت توسط مدیر.'
        );

        if (function_exists('WC') && WC()->cart) {
            WC()->cart->empty_cart();
        }

        return array('result'=>'success','redirect'=>$this->get_return_url($order));
    }
}
