<?php
/**
 * Plugin Name: Password Reset Link Expiry Manager
 * Description: Управляет сроком действия ссылок восстановления пароля и добавляет предупреждения в письма
 * Plugin URI: https://github.com/RobertoBennett/password-reset-manager
 * Version: 1.1
 * Author: Robert Bennett
 * Text Domain: Password Reset Link Expiry Manager
 */

// Предотвращаем прямой доступ
if (!defined('ABSPATH')) {
    exit;
}

class PasswordResetLinkManager {
    
    private $expiry_time = 3600; // 1 час по умолчанию (в секундах)
    
    public function __construct() {
        add_action('init', array($this, 'init'));
    }
    
    public function init() {
        // Изменяем срок действия ссылки восстановления пароля
        add_filter('password_reset_expiration', array($this, 'custom_password_reset_expiration'));
        
        // Добавляем предупреждение в письмо восстановления пароля
        add_filter('retrieve_password_message', array($this, 'custom_password_reset_message'), 10, 4);
        
        // Добавляем предупреждение в письмо при регистрации
        add_filter('wp_new_user_notification_email', array($this, 'custom_new_user_notification'), 10, 3);
        
        // Проверяем истекшие ключи при попытке сброса пароля
        add_action('login_form_resetpass', array($this, 'check_reset_key_validity'));
        add_action('login_form_rp', array($this, 'check_reset_key_validity'));
        
        // Добавляем настройки в админку
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'settings_init'));
    }
    
    /**
     * Устанавливает срок действия ссылки восстановления пароля
     */
    public function custom_password_reset_expiration($expiration) {
        return $this->get_expiry_time();
    }
    
    /**
     * Проверяет валидность ключа сброса пароля
     */
    public function check_reset_key_validity() {
        if (isset($_GET['key']) && isset($_GET['login'])) {
            $key = sanitize_text_field($_GET['key']);
            $login = sanitize_text_field($_GET['login']);
            
            $user = check_password_reset_key($key, $login);
            
            if (is_wp_error($user)) {
                if ($user->get_error_code() === 'expired_key') {
                    wp_die(
                        '<h1>Ссылка истекла</h1>' .
                        '<p>Срок действия ссылки для сброса пароля истек.</p>' .
                        '<p><a href="' . wp_lostpassword_url() . '">Запросить новую ссылку для сброса пароля</a></p>',
                        'Ссылка истекла',
                        array('response' => 200)
                    );
                }
            }
        }
    }
    
    /**
     * Изменяет сообщение письма восстановления пароля
     */
    public function custom_password_reset_message($message, $key, $user_login, $user_data) {
        $expiry_hours = floor($this->get_expiry_time() / 3600);
        $expiry_minutes = floor(($this->get_expiry_time() % 3600) / 60);
        
        $expiry_text = '';
        if ($expiry_hours >= 1) {
            $expiry_text = sprintf('%d час(ов)', $expiry_hours);
            if ($expiry_minutes > 0) {
                $expiry_text .= sprintf(' и %d минут', $expiry_minutes);
            }
        } else {
            $expiry_text = sprintf('%d минут', $expiry_minutes);
        }
        
        $site_name = wp_specialchars_decode(get_option('blogname'), ENT_QUOTES);
        $reset_url = network_site_url("wp-login.php?action=resetpass&key=$key&login=" . rawurlencode($user_login), 'login');
        
        $custom_message = sprintf(__('Здравствуйте, %s!'), $user_login) . "\r\n\r\n";
        $custom_message .= sprintf(__('Кто-то запросил сброс пароля для следующей учетной записи на сайте %s:'), $site_name) . "\r\n\r\n";
        $custom_message .= sprintf(__('Имя пользователя: %s'), $user_login) . "\r\n\r\n";
        $custom_message .= __('Если это был не вы, просто проигнорируйте это письмо и ничего не произойдет.') . "\r\n\r\n";
        $custom_message .= __('Чтобы сбросить пароль, перейдите по следующей ссылке:') . "\r\n\r\n";
        $custom_message .= $reset_url . "\r\n\r\n";
        
        // Добавляем предупреждение о времени действия
        $custom_message .= "⚠️ ВАЖНО: Эта ссылка действительна только в течение {$expiry_text} с момента отправки письма.\r\n";
        $custom_message .= "После истечения этого времени вам потребуется запросить новую ссылку для сброса пароля.\r\n\r\n";
        
        $custom_message .= sprintf(__('С уважением, команда %s'), $site_name);
        
        return $custom_message;
    }
    
    /**
     * Изменяет письмо уведомления для новых пользователей
     */
    public function custom_new_user_notification($wp_new_user_notification_email, $user, $blogname) {
        $expiry_hours = floor($this->get_expiry_time() / 3600);
        $expiry_minutes = floor(($this->get_expiry_time() % 3600) / 60);
        
        $expiry_text = '';
        if ($expiry_hours >= 1) {
            $expiry_text = sprintf('%d час(ов)', $expiry_hours);
            if ($expiry_minutes > 0) {
                $expiry_text .= sprintf(' и %d минут', $expiry_minutes);
            }
        } else {
            $expiry_text = sprintf('%d минут', $expiry_minutes);
        }
        
        $key = get_password_reset_key($user);
        if (!is_wp_error($key)) {
            $reset_url = network_site_url("wp-login.php?action=resetpass&key=$key&login=" . rawurlencode($user->user_login), 'login');
            
            $message = sprintf(__('Добро пожаловать на сайт %s!'), $blogname) . "\r\n\r\n";
            $message .= sprintf(__('Ваша учетная запись была создана с именем пользователя: %s'), $user->user_login) . "\r\n\r\n";
            $message .= __('Для завершения регистрации и установки пароля, перейдите по следующей ссылке:') . "\r\n\r\n";
            $message .= $reset_url . "\r\n\r\n";
            
            // Добавляем предупреждение о времени действия
            $message .= "⚠️ ВАЖНО: Эта ссылка для установки пароля действительна только в течение {$expiry_text} с момента отправки письма.\r\n";
            $message .= "После истечения этого времени вам потребуется запросить новую ссылку.\r\n\r\n";
            
            $message .= sprintf(__('С уважением, команда %s'), $blogname);
            
            $wp_new_user_notification_email['message'] = $message;
        }
        
        return $wp_new_user_notification_email;
    }
    
    /**
     * Добавляет меню в админку
     */
    public function add_admin_menu() {
        add_options_page(
            'Настройки ссылок восстановления пароля',
            'Ссылки восстановления',
            'manage_options',
            'password-reset-settings',
            array($this, 'options_page')
        );
    }
    
    /**
     * Инициализирует настройки
     */
    public function settings_init() {
        register_setting('password_reset_settings', 'password_reset_expiry_time');
        
        add_settings_section(
            'password_reset_settings_section',
            'Настройки срока действия ссылок',
            array($this, 'settings_section_callback'),
            'password_reset_settings'
        );
        
        add_settings_field(
            'password_reset_expiry_time',
            'Срок действия ссылки (в минутах)',
            array($this, 'expiry_time_render'),
            'password_reset_settings',
            'password_reset_settings_section'
        );
    }
    
    /**
     * Отображает поле настройки времени
     */
    public function expiry_time_render() {
        $options = get_option('password_reset_expiry_time', 60);
        ?>
        <input type='number' name='password_reset_expiry_time' value='<?php echo esc_attr($options); ?>' min='1' max='1440'>
        <p class="description">Укажите время в минутах (от 1 до 1440 минут = 24 часа)</p>
        <?php
    }
    
    /**
     * Описание секции настроек
     */
    public function settings_section_callback() {
        echo 'Настройте срок действия ссылок восстановления пароля и регистрации:';
    }
    
    /**
     * Страница настроек
     */
    public function options_page() {
        ?>
        <div class="wrap">
            <h1>Настройки ссылок восстановления пароля</h1>
            <form action='options.php' method='post'>
                <?php
                settings_fields('password_reset_settings');
                do_settings_sections('password_reset_settings');
                submit_button();
                ?>
            </form>
            
            <div class="notice notice-info">
                <p><strong>Информация:</strong></p>
                <ul>
                    <li>Ссылки восстановления пароля будут действительны в течение указанного времени</li>
                    <li>В письмах будет отображаться предупреждение о сроке действия ссылки</li>
                    <li>Настройка применяется как к восстановлению пароля, так и к регистрации новых пользователей</li>
                </ul>
            </div>
        </div>
        <?php
    }
    
    /**
     * Получает время истечения ссылки
     */
    private function get_expiry_time() {
        $minutes = get_option('password_reset_expiry_time', 60);
        return $minutes * 60; // Конвертируем в секунды
    }
}

// Инициализируем плагин
new PasswordResetLinkManager();

/**
 * Переопределяем стандартную функцию проверки ключа сброса пароля
 * для добавления проверки времени истечения
 */
if (!function_exists('check_password_reset_key')) {
    function check_password_reset_key($key, $login) {
        global $wpdb, $wp_hasher;

        $key = preg_replace('/[^a-z0-9]/i', '', $key);

        if (empty($key) || !is_string($key)) {
            return new WP_Error('invalid_key', __('Invalid key'));
        }

        if (empty($login) || !is_string($login)) {
            return new WP_Error('invalid_key', __('Invalid key'));
        }

        $user = get_user_by('login', $login);

        if (!$user) {
            return new WP_Error('invalid_key', __('Invalid key'));
        }

        if (empty($wp_hasher)) {
            require_once ABSPATH . WPINC . '/class-phpass.php';
            $wp_hasher = new PasswordHash(8, true);
        }

        $activation_key = $wpdb->get_var($wpdb->prepare("SELECT user_activation_key FROM $wpdb->users WHERE user_login = %s", $login));

        if (!$activation_key) {
            return new WP_Error('invalid_key', __('Invalid key'));
        }

        // Проверяем ключ
        if (!$wp_hasher->CheckPassword($key, $activation_key)) {
            return new WP_Error('invalid_key', __('Invalid key'));
        }

        // Получаем время создания ключа из мета-данных пользователя
        $key_created_time = get_user_meta($user->ID, '_password_reset_key_created', true);
        
        if (!$key_created_time) {
            // Если время не сохранено, используем текущее время (для обратной совместимости)
            $key_created_time = time();
            update_user_meta($user->ID, '_password_reset_key_created', $key_created_time);
        }

        // Проверяем время истечения
        $expiry_time = get_option('password_reset_expiry_time', 60) * 60;
        
        if (time() - $key_created_time > $expiry_time) {
            return new WP_Error('expired_key', 'Ссылка восстановления пароля истекла. Пожалуйста, запросите новую.');
        }

        return $user;
    }
}

/**
 * Сохраняем время создания ключа при его генерации
 */
add_action('retrieve_password_key', function($user_login, $key) {
    $user = get_user_by('login', $user_login);
    if ($user) {
        update_user_meta($user->ID, '_password_reset_key_created', time());
    }

}, 10, 2);
