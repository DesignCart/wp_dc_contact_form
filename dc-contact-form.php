<?php
/**
 * Plugin Name: Design Cart Contact Form
 * Description: Kreator formularzy kontaktowych z panelem administracyjnym i shortcode.
 * Version: 1.0.0
 * Author: Design Cart
 * Text Domain: dc-contact-form
 */

if (! defined('ABSPATH')) {
    exit;
}

final class DC_Contact_Form_Plugin
{
    private const POST_TYPE = 'dc_contact_form';
    private const NONCE_ACTION_SAVE = 'dc_cf_save_form';
    private const NONCE_ACTION_DELETE = 'dc_cf_delete_form';

    public function __construct()
    {
        add_action('init', [$this, 'register_post_type']);
        add_action('admin_menu', [$this, 'register_admin_pages']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_post_dc_cf_save_form', [$this, 'handle_save_form']);
        add_action('admin_post_dc_cf_delete_form', [$this, 'handle_delete_form']);
        add_action('admin_post_dc_cf_submit_form', [$this, 'handle_front_submit']);
        add_action('admin_post_nopriv_dc_cf_submit_form', [$this, 'handle_front_submit']);
        add_shortcode('dc_contact_form', [$this, 'render_shortcode']);
    }

    public function register_post_type(): void
    {
        register_post_type(
            self::POST_TYPE,
            [
                'labels' => [
                    'name' => __('Contact Forms', 'dc-contact-form'),
                    'singular_name' => __('Contact Form', 'dc-contact-form'),
                ],
                'public' => false,
                'show_ui' => false,
                'supports' => ['title'],
            ]
        );
    }

    public function register_admin_pages(): void
    {
        add_menu_page(
            __('Contact Forms', 'dc-contact-form'),
            __('Contact Forms', 'dc-contact-form'),
            'manage_options',
            'dc-contact-form',
            [$this, 'render_list_page'],
            'dashicons-email-alt2',
            59
        );

        add_submenu_page(
            'dc-contact-form',
            __('Lista formularzy', 'dc-contact-form'),
            __('Lista formularzy', 'dc-contact-form'),
            'manage_options',
            'dc-contact-form',
            [$this, 'render_list_page']
        );

        add_submenu_page(
            'dc-contact-form',
            __('Dodaj formularz', 'dc-contact-form'),
            __('Dodaj formularz', 'dc-contact-form'),
            'manage_options',
            'dc-contact-form-edit',
            [$this, 'render_edit_page']
        );
    }

    public function enqueue_admin_assets(string $hook): void
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        if (! in_array($page, ['dc-contact-form', 'dc-contact-form-edit'], true)) {
            return;
        }

        wp_enqueue_style(
            'dc-cf-admin',
            plugin_dir_url(__FILE__) . 'assets/admin.css',
            [],
            '1.0.1'
        );

        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script(
            'dc-cf-admin',
            plugin_dir_url(__FILE__) . 'assets/admin.js',
            ['jquery', 'jquery-ui-sortable', 'wp-color-picker'],
            '1.0.1',
            true
        );

        wp_localize_script(
            'dc-cf-admin',
            'dcCfAdmin',
            [
                'confirmDelete' => __('Czy na pewno usunac formularz?', 'dc-contact-form'),
                'copiedNotice' => __('Shortcode skopiowany.', 'dc-contact-form'),
                'removeLabel' => __('Usun pole', 'dc-contact-form'),
            ]
        );
    }

    public function render_list_page(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-contact-form'));
        }

        $forms = get_posts(
            [
                'post_type' => self::POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'date',
                'order' => 'DESC',
            ]
        );
        ?>
        <div class="wrap dc-cf-admin-wrap">
            <div class="dc-cf-header">
                <h1><?php esc_html_e('Design Cart Contact Form', 'dc-contact-form'); ?></h1>
                <a class="button button-primary dc-cf-add-btn" href="<?php echo esc_url(admin_url('admin.php?page=dc-contact-form-edit')); ?>">
                    <?php esc_html_e('Dodaj formularz', 'dc-contact-form'); ?>
                </a>
            </div>

            <?php if (isset($_GET['dc_cf_notice']) && $_GET['dc_cf_notice'] === 'saved') : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Formularz zostal zapisany.', 'dc-contact-form'); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['dc_cf_notice']) && $_GET['dc_cf_notice'] === 'deleted') : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Formularz zostal usuniety.', 'dc-contact-form'); ?></p></div>
            <?php endif; ?>

            <div class="dc-cf-table-card">
                <table class="wp-list-table widefat fixed striped dc-cf-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Nazwa', 'dc-contact-form'); ?></th>
                            <th><?php esc_html_e('Shortcode', 'dc-contact-form'); ?></th>
                            <th><?php esc_html_e('Data utworzenia', 'dc-contact-form'); ?></th>
                            <th class="dc-cf-actions-column"><?php esc_html_e('Akcje', 'dc-contact-form'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($forms)) : ?>
                        <tr>
                            <td colspan="4"><?php esc_html_e('Brak formularzy. Dodaj pierwszy formularz.', 'dc-contact-form'); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($forms as $form) : ?>
                            <?php
                            $edit_url = admin_url('admin.php?page=dc-contact-form-edit&form_id=' . absint($form->ID));
                            $delete_url = wp_nonce_url(
                                admin_url('admin-post.php?action=dc_cf_delete_form&form_id=' . absint($form->ID)),
                                self::NONCE_ACTION_DELETE . '_' . $form->ID
                            );
                            $shortcode = '[dc_contact_form id="' . absint($form->ID) . '"]';
                            ?>
                            <tr>
                                <td><?php echo esc_html($form->post_title); ?></td>
                                <td><code><?php echo esc_html($shortcode); ?></code></td>
                                <td><?php echo esc_html(get_the_date('Y-m-d H:i', $form)); ?></td>
                                <td class="dc-cf-actions">
                                    <a class="button button-small dc-cf-icon-btn" href="<?php echo esc_url($edit_url); ?>" title="<?php esc_attr_e('Edytuj', 'dc-contact-form'); ?>">
                                        <span class="dashicons dashicons-edit"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Edytuj', 'dc-contact-form'); ?></span>
                                    </a>
                                    <button type="button" class="button button-small dc-cf-icon-btn dc-cf-copy-shortcode" data-shortcode="<?php echo esc_attr($shortcode); ?>" title="<?php esc_attr_e('Kopiuj shortcode', 'dc-contact-form'); ?>">
                                        <span class="dashicons dashicons-admin-page"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Kopiuj shortcode', 'dc-contact-form'); ?></span>
                                    </button>
                                    <a class="button button-small dc-cf-icon-btn dc-cf-delete-btn" href="<?php echo esc_url($delete_url); ?>" title="<?php esc_attr_e('Usun', 'dc-contact-form'); ?>">
                                        <span class="dashicons dashicons-trash"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Usun', 'dc-contact-form'); ?></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    public function render_edit_page(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-contact-form'));
        }

        $form_id = isset($_GET['form_id']) ? absint($_GET['form_id']) : 0;
        $form_post = $form_id ? get_post($form_id) : null;
        $is_edit = $form_post instanceof WP_Post && $form_post->post_type === self::POST_TYPE;

        $defaults = $this->get_default_config();
        $title = $is_edit ? $form_post->post_title : '';
        $general = $is_edit ? wp_parse_args((array) get_post_meta($form_id, '_dc_cf_general', true), $defaults['general']) : $defaults['general'];
        $intro = $is_edit ? wp_parse_args((array) get_post_meta($form_id, '_dc_cf_intro', true), $defaults['intro']) : $defaults['intro'];
        $fields = $is_edit ? get_post_meta($form_id, '_dc_cf_fields', true) : $defaults['fields'];
        $security = $is_edit ? wp_parse_args((array) get_post_meta($form_id, '_dc_cf_security', true), $defaults['security']) : $defaults['security'];
        $styles = $is_edit ? wp_parse_args((array) get_post_meta($form_id, '_dc_cf_styles', true), $defaults['styles']) : $defaults['styles'];

        if (! is_array($fields) || empty($fields)) {
            $fields = $defaults['fields'];
        }
        ?>
        <div class="wrap dc-cf-admin-wrap">
            <h1><?php echo esc_html($is_edit ? __('Edytuj formularz', 'dc-contact-form') : __('Dodaj formularz', 'dc-contact-form')); ?></h1>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="dc-cf-form">
                <?php wp_nonce_field(self::NONCE_ACTION_SAVE, 'dc_cf_nonce'); ?>
                <input type="hidden" name="action" value="dc_cf_save_form">
                <input type="hidden" name="form_id" value="<?php echo esc_attr((string) $form_id); ?>">

                <div class="dc-cf-tabs">
                    <button type="button" class="dc-cf-tab active" data-tab="dc-cf-tab-general"><?php esc_html_e('Ogolne', 'dc-contact-form'); ?></button>
                    <button type="button" class="dc-cf-tab" data-tab="dc-cf-tab-intro"><?php esc_html_e('Intro', 'dc-contact-form'); ?></button>
                    <button type="button" class="dc-cf-tab" data-tab="dc-cf-tab-form"><?php esc_html_e('Formularz', 'dc-contact-form'); ?></button>
                    <button type="button" class="dc-cf-tab" data-tab="dc-cf-tab-security"><?php esc_html_e('Zabezpieczenia', 'dc-contact-form'); ?></button>
                    <button type="button" class="dc-cf-tab" data-tab="dc-cf-tab-style"><?php esc_html_e('Wyglad', 'dc-contact-form'); ?></button>
                </div>

                <div class="dc-cf-tab-content active" id="dc-cf-tab-general">
                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><label for="dc_cf_title"><?php esc_html_e('Nazwa formularza', 'dc-contact-form'); ?></label></th>
                            <td><input name="dc_cf_title" type="text" id="dc_cf_title" class="regular-text" required value="<?php echo esc_attr($title); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_email_to"><?php esc_html_e('Adres odbiorcy', 'dc-contact-form'); ?></label></th>
                            <td><input name="dc_cf_general[email_to]" type="email" id="dc_cf_email_to" class="regular-text" required value="<?php echo esc_attr((string) $general['email_to']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_email_subject"><?php esc_html_e('Temat wiadomosci', 'dc-contact-form'); ?></label></th>
                            <td><input name="dc_cf_general[email_subject]" type="text" id="dc_cf_email_subject" class="regular-text" value="<?php echo esc_attr((string) $general['email_subject']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_success_message"><?php esc_html_e('Komunikat podziekowania', 'dc-contact-form'); ?></label></th>
                            <td><textarea name="dc_cf_general[success_message]" id="dc_cf_success_message" rows="3" class="large-text"><?php echo esc_textarea((string) $general['success_message']); ?></textarea></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_error_message"><?php esc_html_e('Komunikat bledu', 'dc-contact-form'); ?></label></th>
                            <td><textarea name="dc_cf_general[error_message]" id="dc_cf_error_message" rows="3" class="large-text"><?php echo esc_textarea((string) $general['error_message']); ?></textarea></td>
                        </tr>
                    </table>
                </div>

                <div class="dc-cf-tab-content" id="dc-cf-tab-intro" hidden>
                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><label for="dc_cf_intro_heading"><?php esc_html_e('Naglowek', 'dc-contact-form'); ?></label></th>
                            <td><input name="dc_cf_intro[heading]" type="text" id="dc_cf_intro_heading" class="regular-text" value="<?php echo esc_attr((string) $intro['heading']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_intro_heading_tag"><?php esc_html_e('Tag naglowka', 'dc-contact-form'); ?></label></th>
                            <td>
                                <select name="dc_cf_intro[heading_tag]" id="dc_cf_intro_heading_tag">
                                    <?php foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $tag) : ?>
                                        <option value="<?php echo esc_attr($tag); ?>" <?php selected((string) $intro['heading_tag'], $tag); ?>><?php echo esc_html(strtoupper($tag)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_intro_description"><?php esc_html_e('Opis', 'dc-contact-form'); ?></label></th>
                            <td><textarea name="dc_cf_intro[description]" id="dc_cf_intro_description" rows="5" class="large-text"><?php echo esc_textarea((string) $intro['description']); ?></textarea></td>
                        </tr>
                    </table>
                </div>

                <div class="dc-cf-tab-content" id="dc-cf-tab-form" hidden>
                    <div class="dc-cf-fields-header">
                        <button type="button" class="button button-secondary" id="dc-cf-add-field"><?php esc_html_e('Dodaj pole', 'dc-contact-form'); ?></button>
                    </div>
                    <div id="dc-cf-field-rows">
                        <?php foreach ($fields as $index => $field) : ?>
                            <?php
                            $field = wp_parse_args((array) $field, $defaults['field_row']);
                            $options_string = is_array($field['options']) ? implode("\n", $field['options']) : (string) $field['options'];
                            ?>
                            <div class="dc-cf-field-row">
                                <span class="dc-cf-drag-handle" title="<?php esc_attr_e('Przeciagnij aby zmienic kolejnosc', 'dc-contact-form'); ?>">
                                    <span class="dashicons dashicons-menu"></span>
                                </span>
                                <input type="text" name="dc_cf_fields[<?php echo esc_attr((string) $index); ?>][label]" placeholder="<?php esc_attr_e('Wyswietlany label', 'dc-contact-form'); ?>" value="<?php echo esc_attr((string) $field['label']); ?>">
                                <input type="text" name="dc_cf_fields[<?php echo esc_attr((string) $index); ?>][name]" placeholder="<?php esc_attr_e('Name', 'dc-contact-form'); ?>" value="<?php echo esc_attr((string) $field['name']); ?>">
                                <select name="dc_cf_fields[<?php echo esc_attr((string) $index); ?>][type]" class="dc-cf-field-type">
                                    <?php foreach (['text', 'number', 'email', 'textarea', 'radio', 'checkbox'] as $type) : ?>
                                        <option value="<?php echo esc_attr($type); ?>" <?php selected((string) $field['type'], $type); ?>><?php echo esc_html($type); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label class="dc-cf-switch">
                                    <input type="checkbox" name="dc_cf_fields[<?php echo esc_attr((string) $index); ?>][required]" value="1" <?php checked((string) $field['required'], '1'); ?>>
                                    <span><?php esc_html_e('Required', 'dc-contact-form'); ?></span>
                                </label>
                                <textarea name="dc_cf_fields[<?php echo esc_attr((string) $index); ?>][options]" class="dc-cf-field-options<?php echo in_array((string) $field['type'], ['radio', 'checkbox'], true) ? '' : ' is-hidden'; ?>" rows="3" placeholder="<?php esc_attr_e('Wartosci - jedna opcja w linii', 'dc-contact-form'); ?>"><?php echo esc_textarea($options_string); ?></textarea>
                                <button type="button" class="button-link-delete dc-cf-remove-field" title="<?php esc_attr_e('Usun pole', 'dc-contact-form'); ?>">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><label for="dc_cf_submit_label"><?php esc_html_e('Tekst przycisku wyslij', 'dc-contact-form'); ?></label></th>
                            <td><input name="dc_cf_general[submit_label]" type="text" id="dc_cf_submit_label" class="regular-text" value="<?php echo esc_attr((string) $general['submit_label']); ?>"></td>
                        </tr>
                        </tbody>
                    </table>
                </div>

                <div class="dc-cf-tab-content" id="dc-cf-tab-security" hidden>
                    <fieldset class="dc-cf-fieldset">
                        <legend><?php esc_html_e('Wlaczone zawsze', 'dc-contact-form'); ?></legend>
                        <p><?php esc_html_e('Kazdy formularz ma nonce WordPress (ochrona CSRF).', 'dc-contact-form'); ?></p>
                    </fieldset>
                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e('Honeypot', 'dc-contact-form'); ?></th>
                            <td>
                                <label class="dc-cf-switch">
                                    <input type="checkbox" name="dc_cf_security[honeypot]" value="1" <?php checked((string) $security['honeypot'], '1'); ?>>
                                    <span><?php esc_html_e('Wlacz ukryte pole anty-bot', 'dc-contact-form'); ?></span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_cf_min_time"><?php esc_html_e('Minimalny czas wypelnienia (sekundy)', 'dc-contact-form'); ?></label></th>
                            <td><input type="number" min="0" name="dc_cf_security[min_time]" id="dc_cf_min_time" value="<?php echo esc_attr((string) $security['min_time']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Blokuj linki', 'dc-contact-form'); ?></th>
                            <td>
                                <label class="dc-cf-switch">
                                    <input type="checkbox" name="dc_cf_security[block_links]" value="1" <?php checked((string) $security['block_links'], '1'); ?>>
                                    <span><?php esc_html_e('Odrzucaj wpisy z URL (http, https, www)', 'dc-contact-form'); ?></span>
                                </label>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>

                <div class="dc-cf-tab-content" id="dc-cf-tab-style" hidden>
                    <fieldset class="dc-cf-fieldset">
                        <legend><?php esc_html_e('Blok', 'dc-contact-form'); ?></legend>
                        <?php $this->render_color_field('dc_cf_styles[block_bg]', __('Tlo bloku', 'dc-contact-form'), (string) $styles['block_bg']); ?>
                        <?php $this->render_color_field('dc_cf_styles[block_text_color]', __('Domyslny kolor czcionki', 'dc-contact-form'), (string) $styles['block_text_color']); ?>
                    </fieldset>

                    <fieldset class="dc-cf-fieldset">
                        <legend><?php esc_html_e('Intro', 'dc-contact-form'); ?></legend>
                        <?php $this->render_typography_fields('dc_cf_styles[heading]', __('Naglowek', 'dc-contact-form'), (array) $styles['heading'], true); ?>
                        <?php $this->render_typography_fields('dc_cf_styles[description]', __('Opis', 'dc-contact-form'), (array) $styles['description'], true); ?>
                    </fieldset>

                    <fieldset class="dc-cf-fieldset">
                        <legend><?php esc_html_e('Formularz', 'dc-contact-form'); ?></legend>
                        <?php $this->render_typography_fields('dc_cf_styles[label]', __('Etykiety', 'dc-contact-form'), (array) $styles['label'], false); ?>
                        <?php $this->render_color_field('dc_cf_styles[field_bg]', __('Tlo pol', 'dc-contact-form'), (string) $styles['field_bg']); ?>
                        <?php $this->render_number_field('dc_cf_styles[field_radius]', __('Border radius pol (px)', 'dc-contact-form'), (string) $styles['field_radius']); ?>
                        <?php $this->render_color_field('dc_cf_styles[field_text_color]', __('Kolor czcionki pol', 'dc-contact-form'), (string) $styles['field_text_color']); ?>
                        <?php $this->render_number_field('dc_cf_styles[field_font_size]', __('Rozmiar czcionki pol (px)', 'dc-contact-form'), (string) $styles['field_font_size']); ?>
                        <?php $this->render_color_field('dc_cf_styles[field_border_color]', __('Kolor obramowania pol', 'dc-contact-form'), (string) $styles['field_border_color']); ?>
                        <?php $this->render_number_field('dc_cf_styles[field_border_width]', __('Grubosc obramowania pol (px)', 'dc-contact-form'), (string) $styles['field_border_width']); ?>
                    </fieldset>

                    <fieldset class="dc-cf-fieldset">
                        <legend><?php esc_html_e('Przycisk wyslij', 'dc-contact-form'); ?></legend>
                        <?php $this->render_typography_fields('dc_cf_styles[button_text]', __('Tekst przycisku', 'dc-contact-form'), (array) $styles['button_text'], true); ?>
                        <?php $this->render_color_field('dc_cf_styles[button_bg]', __('Tlo przycisku', 'dc-contact-form'), (string) $styles['button_bg']); ?>
                        <?php $this->render_color_field('dc_cf_styles[button_color]', __('Kolor czcionki przycisku', 'dc-contact-form'), (string) $styles['button_color']); ?>
                        <?php $this->render_color_field('dc_cf_styles[button_border_color]', __('Kolor obramowania przycisku', 'dc-contact-form'), (string) $styles['button_border_color']); ?>
                        <?php $this->render_number_field('dc_cf_styles[button_border_width]', __('Grubosc obramowania przycisku (px)', 'dc-contact-form'), (string) $styles['button_border_width']); ?>
                        <?php $this->render_number_field('dc_cf_styles[button_radius]', __('Border radius przycisku (px)', 'dc-contact-form'), (string) $styles['button_radius']); ?>
                        <?php $this->render_color_field('dc_cf_styles[button_hover_bg]', __('Tlo hover', 'dc-contact-form'), (string) $styles['button_hover_bg']); ?>
                        <?php $this->render_color_field('dc_cf_styles[button_hover_color]', __('Kolor czcionki hover', 'dc-contact-form'), (string) $styles['button_hover_color']); ?>
                        <?php $this->render_color_field('dc_cf_styles[button_hover_border_color]', __('Kolor obramowania hover', 'dc-contact-form'), (string) $styles['button_hover_border_color']); ?>
                    </fieldset>
                </div>

                <p class="submit">
                    <button type="submit" class="button button-primary"><?php esc_html_e('Zapisz formularz', 'dc-contact-form'); ?></button>
                </p>
            </form>
        </div>
        <?php
    }

    public function handle_save_form(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-contact-form'));
        }

        check_admin_referer(self::NONCE_ACTION_SAVE, 'dc_cf_nonce');

        $defaults = $this->get_default_config();
        $form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;
        $title = isset($_POST['dc_cf_title']) ? sanitize_text_field(wp_unslash((string) $_POST['dc_cf_title'])) : '';
        $general_in = isset($_POST['dc_cf_general']) ? (array) wp_unslash($_POST['dc_cf_general']) : [];
        $intro_in = isset($_POST['dc_cf_intro']) ? (array) wp_unslash($_POST['dc_cf_intro']) : [];
        $dc_cf_fields_in_post = array_key_exists('dc_cf_fields', $_POST);
        $fields_in = $dc_cf_fields_in_post ? (array) wp_unslash($_POST['dc_cf_fields']) : [];
        $security_in = isset($_POST['dc_cf_security']) ? (array) wp_unslash($_POST['dc_cf_security']) : [];
        $styles_in = isset($_POST['dc_cf_styles']) ? (array) wp_unslash($_POST['dc_cf_styles']) : [];

        $general = [
            'email_to' => sanitize_email((string) ($general_in['email_to'] ?? '')),
            'email_subject' => sanitize_text_field((string) ($general_in['email_subject'] ?? '')),
            'success_message' => sanitize_textarea_field((string) ($general_in['success_message'] ?? '')),
            'error_message' => sanitize_textarea_field((string) ($general_in['error_message'] ?? '')),
            'submit_label' => sanitize_text_field((string) ($general_in['submit_label'] ?? $defaults['general']['submit_label'])),
        ];

        $heading_tag = sanitize_key((string) ($intro_in['heading_tag'] ?? 'h2'));
        if (! in_array($heading_tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $heading_tag = 'h2';
        }
        $intro = [
            'heading' => sanitize_text_field((string) ($intro_in['heading'] ?? '')),
            'heading_tag' => $heading_tag,
            'description' => sanitize_textarea_field((string) ($intro_in['description'] ?? '')),
        ];

        if ($dc_cf_fields_in_post) {
            uksort(
                $fields_in,
                static fn ($a, $b): int => strnatcmp((string) $a, (string) $b)
            );
        }

        $fields = [];
        $used_field_names = [];
        foreach ($fields_in as $field) {
            if (! is_array($field)) {
                continue;
            }
            $type = sanitize_key((string) ($field['type'] ?? 'text'));
            if (! in_array($type, ['text', 'number', 'email', 'textarea', 'radio', 'checkbox'], true)) {
                $type = 'text';
            }
            $label = sanitize_text_field((string) ($field['label'] ?? ''));
            $name_raw = isset($field['name']) ? (string) wp_unslash((string) $field['name']) : '';
            $name = sanitize_key($name_raw);
            if ($name === '' && $label !== '') {
                $name = sanitize_key(str_replace('-', '_', sanitize_title($label)));
            }
            $required = isset($field['required']) ? '1' : '0';
            $options_raw = (string) ($field['options'] ?? '');
            $options = [];
            if ($options_raw !== '') {
                $lines = preg_split('/\r\n|\r|\n/', $options_raw);
                if (is_array($lines)) {
                    foreach ($lines as $line) {
                        $line = sanitize_text_field((string) $line);
                        if ($line !== '') {
                            $options[] = $line;
                        }
                    }
                }
            }
            if ($label === '' || $name === '') {
                continue;
            }
            $base_name = $name;
            $suffix = 2;
            while (isset($used_field_names[$name])) {
                $name = sanitize_key($base_name . '_' . $suffix);
                $suffix++;
            }
            $used_field_names[$name] = true;
            $fields[] = [
                'label' => $label,
                'name' => $name,
                'type' => $type,
                'required' => $required,
                'options' => $options,
            ];
        }
        if (empty($fields)) {
            if (
                ! $dc_cf_fields_in_post
                && $form_id > 0
                && get_post_type($form_id) === self::POST_TYPE
            ) {
                $existing_fields = get_post_meta($form_id, '_dc_cf_fields', true);
                if (is_array($existing_fields) && ! empty($existing_fields)) {
                    $fields = $existing_fields;
                } else {
                    $fields = $defaults['fields'];
                }
            } else {
                $fields = $defaults['fields'];
            }
        }

        $security = [
            'honeypot' => isset($security_in['honeypot']) ? '1' : '0',
            'min_time' => max(0, absint((string) ($security_in['min_time'] ?? '0'))),
            'block_links' => isset($security_in['block_links']) ? '1' : '0',
        ];

        $styles = [
            'block_bg' => sanitize_hex_color((string) ($styles_in['block_bg'] ?? '')) ?: $defaults['styles']['block_bg'],
            'block_text_color' => sanitize_hex_color((string) ($styles_in['block_text_color'] ?? '')) ?: $defaults['styles']['block_text_color'],
            'heading' => $this->sanitize_typography((array) ($styles_in['heading'] ?? []), (array) $defaults['styles']['heading']),
            'description' => $this->sanitize_typography((array) ($styles_in['description'] ?? []), (array) $defaults['styles']['description']),
            'label' => $this->sanitize_typography((array) ($styles_in['label'] ?? []), (array) $defaults['styles']['label'], false),
            'field_bg' => sanitize_hex_color((string) ($styles_in['field_bg'] ?? '')) ?: $defaults['styles']['field_bg'],
            'field_radius' => absint((string) ($styles_in['field_radius'] ?? $defaults['styles']['field_radius'])),
            'field_text_color' => sanitize_hex_color((string) ($styles_in['field_text_color'] ?? '')) ?: $defaults['styles']['field_text_color'],
            'field_font_size' => absint((string) ($styles_in['field_font_size'] ?? $defaults['styles']['field_font_size'])),
            'field_border_color' => sanitize_hex_color((string) ($styles_in['field_border_color'] ?? '')) ?: $defaults['styles']['field_border_color'],
            'field_border_width' => absint((string) ($styles_in['field_border_width'] ?? $defaults['styles']['field_border_width'])),
            'button_text' => $this->sanitize_typography((array) ($styles_in['button_text'] ?? []), (array) $defaults['styles']['button_text']),
            'button_bg' => sanitize_hex_color((string) ($styles_in['button_bg'] ?? '')) ?: $defaults['styles']['button_bg'],
            'button_color' => sanitize_hex_color((string) ($styles_in['button_color'] ?? '')) ?: $defaults['styles']['button_color'],
            'button_border_color' => sanitize_hex_color((string) ($styles_in['button_border_color'] ?? '')) ?: $defaults['styles']['button_border_color'],
            'button_border_width' => absint((string) ($styles_in['button_border_width'] ?? $defaults['styles']['button_border_width'])),
            'button_radius' => absint((string) ($styles_in['button_radius'] ?? $defaults['styles']['button_radius'])),
            'button_hover_bg' => sanitize_hex_color((string) ($styles_in['button_hover_bg'] ?? '')) ?: $defaults['styles']['button_hover_bg'],
            'button_hover_color' => sanitize_hex_color((string) ($styles_in['button_hover_color'] ?? '')) ?: $defaults['styles']['button_hover_color'],
            'button_hover_border_color' => sanitize_hex_color((string) ($styles_in['button_hover_border_color'] ?? '')) ?: $defaults['styles']['button_hover_border_color'],
        ];

        if ($form_id > 0 && get_post_type($form_id) === self::POST_TYPE) {
            wp_update_post(
                [
                    'ID' => $form_id,
                    'post_title' => $title,
                ]
            );
        } else {
            $form_id = wp_insert_post(
                [
                    'post_type' => self::POST_TYPE,
                    'post_title' => $title,
                    'post_status' => 'publish',
                ]
            );
        }

        if (! is_wp_error($form_id) && $form_id > 0) {
            update_post_meta($form_id, '_dc_cf_general', $general);
            update_post_meta($form_id, '_dc_cf_intro', $intro);
            update_post_meta($form_id, '_dc_cf_fields', $fields);
            update_post_meta($form_id, '_dc_cf_security', $security);
            update_post_meta($form_id, '_dc_cf_styles', $styles);
        }

        wp_safe_redirect(admin_url('admin.php?page=dc-contact-form&dc_cf_notice=saved'));
        exit;
    }

    public function handle_delete_form(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-contact-form'));
        }

        $form_id = isset($_GET['form_id']) ? absint($_GET['form_id']) : 0;
        if ($form_id < 1 || get_post_type($form_id) !== self::POST_TYPE) {
            wp_safe_redirect(admin_url('admin.php?page=dc-contact-form'));
            exit;
        }

        check_admin_referer(self::NONCE_ACTION_DELETE . '_' . $form_id);
        wp_delete_post($form_id, true);

        wp_safe_redirect(admin_url('admin.php?page=dc-contact-form&dc_cf_notice=deleted'));
        exit;
    }

    public function handle_front_submit(): void
    {
        $form_id = isset($_POST['dc_cf_form_id']) ? absint((string) $_POST['dc_cf_form_id']) : 0;
        if ($form_id < 1 || get_post_type($form_id) !== self::POST_TYPE) {
            wp_die(esc_html__('Nieprawidlowy formularz.', 'dc-contact-form'));
        }

        $general = wp_parse_args((array) get_post_meta($form_id, '_dc_cf_general', true), $this->get_default_config()['general']);
        $fields = get_post_meta($form_id, '_dc_cf_fields', true);
        $security = wp_parse_args((array) get_post_meta($form_id, '_dc_cf_security', true), $this->get_default_config()['security']);
        if (! is_array($fields)) {
            $fields = [];
        }

        check_admin_referer('dc_cf_submit_' . $form_id, 'dc_cf_submit_nonce');

        $status = 'success';
        $message = (string) $general['success_message'];

        if ((string) $security['honeypot'] === '1') {
            $hp = isset($_POST['dc_cf_hp']) ? trim((string) wp_unslash($_POST['dc_cf_hp'])) : '';
            if ($hp !== '') {
                $status = 'error';
            }
        }

        $started = isset($_POST['dc_cf_started']) ? absint((string) $_POST['dc_cf_started']) : 0;
        $min_time = absint((string) $security['min_time']);
        if ($status === 'success' && $min_time > 0 && $started > 0) {
            if ((time() - $started) < $min_time) {
                $status = 'error';
            }
        }

        $submitted_values = [];
        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }
            $name = sanitize_key((string) ($field['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $raw_value = $_POST[$name] ?? '';
            if (is_array($raw_value)) {
                $value = implode(', ', array_map(static fn ($item): string => sanitize_text_field((string) wp_unslash($item)), $raw_value));
            } else {
                $value = sanitize_text_field((string) wp_unslash($raw_value));
            }
            $submitted_values[$name] = $value;

            if ((string) ($field['required'] ?? '0') === '1' && $value === '') {
                $status = 'error';
            }
            if ((string) $security['block_links'] === '1' && preg_match('/https?:\/\/|www\./i', $value)) {
                $status = 'error';
            }
        }

        if ($status === 'success') {
            $to = sanitize_email((string) $general['email_to']);
            $subject = (string) $general['email_subject'];
            if ($subject === '') {
                $subject = 'Nowa wiadomosc z formularza';
            }
            $lines = [];
            foreach ($fields as $field) {
                if (! is_array($field)) {
                    continue;
                }
                $label = sanitize_text_field((string) ($field['label'] ?? ''));
                $name = sanitize_key((string) ($field['name'] ?? ''));
                if ($label === '' || $name === '') {
                    continue;
                }
                $lines[] = $label . ': ' . ($submitted_values[$name] ?? '');
            }
            $body = implode("\n", $lines);
            if ($to === '' || ! wp_mail($to, $subject, $body)) {
                $status = 'error';
            }
        }

        if ($status === 'error') {
            $message = (string) $general['error_message'];
        }

        $redirect = wp_get_referer();
        if (! is_string($redirect) || $redirect === '') {
            $redirect = home_url('/');
        }
        $redirect = add_query_arg(
            [
                'dc_cf_status' => $status,
                'dc_cf_form' => $form_id,
            ],
            $redirect
        );

        wp_safe_redirect($redirect . '#dc-cf-form-' . $form_id);
        exit;
    }

    public function render_shortcode(array $atts): string
    {
        $atts = shortcode_atts(
            [
                'id' => 0,
            ],
            $atts,
            'dc_contact_form'
        );
        $form_id = absint((string) $atts['id']);
        if ($form_id < 1 || get_post_type($form_id) !== self::POST_TYPE) {
            return '';
        }

        $defaults = $this->get_default_config();
        $general = wp_parse_args((array) get_post_meta($form_id, '_dc_cf_general', true), $defaults['general']);
        $intro = wp_parse_args((array) get_post_meta($form_id, '_dc_cf_intro', true), $defaults['intro']);
        $fields = get_post_meta($form_id, '_dc_cf_fields', true);
        $security = wp_parse_args((array) get_post_meta($form_id, '_dc_cf_security', true), $defaults['security']);
        $styles = wp_parse_args((array) get_post_meta($form_id, '_dc_cf_styles', true), $defaults['styles']);

        if (! is_array($fields) || empty($fields)) {
            $fields = $defaults['fields'];
        }

        wp_enqueue_style(
            'dc-cf-frontend',
            plugin_dir_url(__FILE__) . 'assets/frontend.css',
            [],
            '1.0.0'
        );

        $wrap_class = 'dc-cf-wrap-' . $form_id;
        $heading_tag = sanitize_key((string) $intro['heading_tag']);
        if (! in_array($heading_tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $heading_tag = 'h2';
        }

        $status = isset($_GET['dc_cf_status']) ? sanitize_key(wp_unslash((string) $_GET['dc_cf_status'])) : '';
        $notice_form = isset($_GET['dc_cf_form']) ? absint((string) $_GET['dc_cf_form']) : 0;
        $notice_html = '';
        if ($notice_form === $form_id && in_array($status, ['success', 'error'], true)) {
            $msg = $status === 'success' ? (string) $general['success_message'] : (string) $general['error_message'];
            $notice_html = '<div class="dc-cf-notice dc-cf-notice-' . esc_attr($status) . '">' . esc_html($msg) . '</div>';
        }

        ob_start();
        ?>
        <div id="dc-cf-form-<?php echo esc_attr((string) $form_id); ?>" class="dc-cf-wrap <?php echo esc_attr($wrap_class); ?>">
            <?php echo $notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php if ((string) $intro['heading'] !== '') : ?>
                <<?php echo esc_html($heading_tag); ?> class="dc-cf-heading"><?php echo esc_html((string) $intro['heading']); ?></<?php echo esc_html($heading_tag); ?>>
            <?php endif; ?>
            <?php if ((string) $intro['description'] !== '') : ?>
                <div class="dc-cf-description"><?php echo wpautop(esc_html((string) $intro['description'])); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="dc-cf-form-front">
                <input type="hidden" name="action" value="dc_cf_submit_form">
                <input type="hidden" name="dc_cf_form_id" value="<?php echo esc_attr((string) $form_id); ?>">
                <input type="hidden" name="dc_cf_started" value="<?php echo esc_attr((string) time()); ?>">
                <?php wp_nonce_field('dc_cf_submit_' . $form_id, 'dc_cf_submit_nonce'); ?>

                <?php if ((string) $security['honeypot'] === '1') : ?>
                    <p class="dc-cf-honeypot" aria-hidden="true">
                        <label><?php esc_html_e('Pozostaw puste', 'dc-contact-form'); ?>
                            <input type="text" name="dc_cf_hp" value="">
                        </label>
                    </p>
                <?php endif; ?>

                <?php foreach ($fields as $field) : ?>
                    <?php
                    if (! is_array($field)) {
                        continue;
                    }
                    $field = wp_parse_args($field, $defaults['field_row']);
                    $name = sanitize_key((string) $field['name']);
                    if ($name === '') {
                        continue;
                    }
                    $type = sanitize_key((string) $field['type']);
                    $required = (string) $field['required'] === '1';
                    $required_attr = $required ? 'required' : '';
                    $options = is_array($field['options']) ? $field['options'] : [];
                    ?>
                    <div class="dc-cf-field">
                        <label for="<?php echo esc_attr('dc-cf-' . $form_id . '-' . $name); ?>" class="dc-cf-label">
                            <?php echo esc_html((string) $field['label']); ?>
                        </label>

                        <?php if ($type === 'textarea') : ?>
                            <textarea id="<?php echo esc_attr('dc-cf-' . $form_id . '-' . $name); ?>" name="<?php echo esc_attr($name); ?>" <?php echo esc_attr($required_attr); ?>></textarea>
                        <?php elseif ($type === 'radio') : ?>
                            <div class="dc-cf-options">
                                <?php foreach ($options as $option) : ?>
                                    <label><input type="radio" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $option); ?>" <?php echo esc_attr($required_attr); ?>> <?php echo esc_html((string) $option); ?></label>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($type === 'checkbox') : ?>
                            <div class="dc-cf-options">
                                <?php if (empty($options)) : ?>
                                    <input
                                        type="checkbox"
                                        id="<?php echo esc_attr('dc-cf-' . $form_id . '-' . $name); ?>"
                                        name="<?php echo esc_attr($name); ?>"
                                        value="1"
                                        <?php echo esc_attr($required_attr); ?>
                                        aria-label="<?php echo esc_attr((string) $field['label']); ?>"
                                    >
                                <?php else : ?>
                                    <?php foreach ($options as $option) : ?>
                                        <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[]" value="<?php echo esc_attr((string) $option); ?>"> <?php echo esc_html((string) $option); ?></label>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php else : ?>
                            <input type="<?php echo esc_attr($type); ?>" id="<?php echo esc_attr('dc-cf-' . $form_id . '-' . $name); ?>" name="<?php echo esc_attr($name); ?>" <?php echo esc_attr($required_attr); ?>>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <div class="dc-cf-submit-wrap">
                    <button type="submit" class="dc-cf-submit-btn"><?php echo esc_html((string) $general['submit_label']); ?></button>
                </div>
            </form>
        </div>
        <style>
            .<?php echo esc_html($wrap_class); ?> {
                background: <?php echo esc_html((string) $styles['block_bg']); ?>;
                color: <?php echo esc_html((string) $styles['block_text_color']); ?>;
            }
            .<?php echo esc_html($wrap_class); ?> .dc-cf-heading {
                color: <?php echo esc_html((string) $styles['heading']['color']); ?>;
                font-size: <?php echo esc_html((string) $styles['heading']['size']); ?>px;
                font-weight: <?php echo esc_html((string) $styles['heading']['weight']); ?>;
                text-transform: <?php echo (string) $styles['heading']['uppercase'] === '1' ? 'uppercase' : 'none'; ?>;
                text-align: <?php echo esc_html((string) $styles['heading']['align']); ?>;
            }
            .<?php echo esc_html($wrap_class); ?> .dc-cf-description {
                color: <?php echo esc_html((string) $styles['description']['color']); ?>;
                font-size: <?php echo esc_html((string) $styles['description']['size']); ?>px;
                font-weight: <?php echo esc_html((string) $styles['description']['weight']); ?>;
                text-transform: <?php echo (string) $styles['description']['uppercase'] === '1' ? 'uppercase' : 'none'; ?>;
                text-align: <?php echo esc_html((string) $styles['description']['align']); ?>;
            }
            .<?php echo esc_html($wrap_class); ?> .dc-cf-label {
                color: <?php echo esc_html((string) $styles['label']['color']); ?>;
                font-size: <?php echo esc_html((string) $styles['label']['size']); ?>px;
                font-weight: <?php echo esc_html((string) $styles['label']['weight']); ?>;
                text-transform: <?php echo (string) $styles['label']['uppercase'] === '1' ? 'uppercase' : 'none'; ?>;
            }
            .<?php echo esc_html($wrap_class); ?> input[type="text"],
            .<?php echo esc_html($wrap_class); ?> input[type="number"],
            .<?php echo esc_html($wrap_class); ?> input[type="email"],
            .<?php echo esc_html($wrap_class); ?> textarea {
                background: <?php echo esc_html((string) $styles['field_bg']); ?>;
                border-radius: <?php echo esc_html((string) $styles['field_radius']); ?>px;
                color: <?php echo esc_html((string) $styles['field_text_color']); ?>;
                font-size: <?php echo esc_html((string) $styles['field_font_size']); ?>px;
                border: <?php echo esc_html((string) $styles['field_border_width']); ?>px solid <?php echo esc_html((string) $styles['field_border_color']); ?>;
            }
            .<?php echo esc_html($wrap_class); ?> .dc-cf-submit-wrap {
                text-align: <?php echo esc_html((string) $styles['button_text']['align']); ?>;
            }
            .<?php echo esc_html($wrap_class); ?> .dc-cf-submit-btn {
                color: <?php echo esc_html((string) $styles['button_color']); ?>;
                background: <?php echo esc_html((string) $styles['button_bg']); ?>;
                border: <?php echo esc_html((string) $styles['button_border_width']); ?>px solid <?php echo esc_html((string) $styles['button_border_color']); ?>;
                border-radius: <?php echo esc_html((string) $styles['button_radius']); ?>px;
                font-size: <?php echo esc_html((string) $styles['button_text']['size']); ?>px;
                font-weight: <?php echo esc_html((string) $styles['button_text']['weight']); ?>;
                text-transform: <?php echo (string) $styles['button_text']['uppercase'] === '1' ? 'uppercase' : 'none'; ?>;
            }
            .<?php echo esc_html($wrap_class); ?> .dc-cf-submit-btn:hover {
                color: <?php echo esc_html((string) $styles['button_hover_color']); ?>;
                background: <?php echo esc_html((string) $styles['button_hover_bg']); ?>;
                border-color: <?php echo esc_html((string) $styles['button_hover_border_color']); ?>;
            }
        </style>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * @return array<string, mixed>
     */
    private function get_default_config(): array
    {
        return [
            'general' => [
                'email_to' => get_option('admin_email'),
                'email_subject' => 'Nowa wiadomosc z formularza',
                'success_message' => 'Dziekujemy za wiadomosc. Odpowiemy najszybciej jak to mozliwe.',
                'error_message' => 'Nie udalo sie wyslac formularza. Sprobuj ponownie.',
                'submit_label' => 'Wyslij',
            ],
            'intro' => [
                'heading' => 'Skontaktuj sie z nami',
                'heading_tag' => 'h2',
                'description' => '',
            ],
            'field_row' => [
                'label' => '',
                'name' => '',
                'type' => 'text',
                'required' => '0',
                'options' => [],
            ],
            'fields' => [
                [
                    'label' => 'Imie',
                    'name' => 'imie',
                    'type' => 'text',
                    'required' => '1',
                    'options' => [],
                ],
                [
                    'label' => 'Email',
                    'name' => 'email',
                    'type' => 'email',
                    'required' => '1',
                    'options' => [],
                ],
                [
                    'label' => 'Wiadomosc',
                    'name' => 'wiadomosc',
                    'type' => 'textarea',
                    'required' => '1',
                    'options' => [],
                ],
            ],
            'security' => [
                'honeypot' => '1',
                'min_time' => 3,
                'block_links' => '0',
            ],
            'styles' => [
                'block_bg' => '#ffffff',
                'block_text_color' => '#0f172a',
                'heading' => [
                    'color' => '#0f172a',
                    'size' => 32,
                    'weight' => 700,
                    'uppercase' => '0',
                    'align' => 'left',
                ],
                'description' => [
                    'color' => '#475569',
                    'size' => 16,
                    'weight' => 400,
                    'uppercase' => '0',
                    'align' => 'left',
                ],
                'label' => [
                    'color' => '#0f172a',
                    'size' => 14,
                    'weight' => 600,
                    'uppercase' => '0',
                    'align' => 'left',
                ],
                'field_bg' => '#ffffff',
                'field_radius' => 10,
                'field_text_color' => '#0f172a',
                'field_font_size' => 14,
                'field_border_color' => '#cbd5e1',
                'field_border_width' => 1,
                'button_text' => [
                    'color' => '#ffffff',
                    'size' => 15,
                    'weight' => 600,
                    'uppercase' => '0',
                    'align' => 'left',
                ],
                'button_bg' => '#2563eb',
                'button_color' => '#ffffff',
                'button_border_color' => '#2563eb',
                'button_border_width' => 1,
                'button_radius' => 10,
                'button_hover_bg' => '#1d4ed8',
                'button_hover_color' => '#ffffff',
                'button_hover_border_color' => '#1d4ed8',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $default
     * @return array<string, mixed>
     */
    private function sanitize_typography(array $input, array $default, bool $with_align = true): array
    {
        $align = (string) ($input['align'] ?? $default['align']);
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            $align = (string) $default['align'];
        }

        $data = [
            'color' => sanitize_hex_color((string) ($input['color'] ?? '')) ?: (string) $default['color'],
            'size' => absint((string) ($input['size'] ?? $default['size'])),
            'weight' => absint((string) ($input['weight'] ?? $default['weight'])),
            'uppercase' => isset($input['uppercase']) ? '1' : '0',
            'align' => $with_align ? $align : 'left',
        ];

        if (! $with_align) {
            $data['align'] = 'left';
        }

        return $data;
    }

    private function render_color_field(string $name, string $label, string $value): void
    {
        ?>
        <p class="dc-cf-style-field">
            <label><?php echo esc_html($label); ?></label>
            <input type="text" class="dc-cf-color-field" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
        </p>
        <?php
    }

    private function render_number_field(string $name, string $label, string $value): void
    {
        ?>
        <p class="dc-cf-style-field">
            <label><?php echo esc_html($label); ?></label>
            <input type="number" min="0" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
        </p>
        <?php
    }

    /**
     * @param array<string, mixed> $value
     */
    private function render_typography_fields(string $name, string $title, array $value, bool $with_align): void
    {
        $color = (string) ($value['color'] ?? '#000000');
        $size = (string) ($value['size'] ?? '14');
        $weight = (string) ($value['weight'] ?? '400');
        $uppercase = (string) ($value['uppercase'] ?? '0');
        $align = (string) ($value['align'] ?? 'left');
        ?>
        <div class="dc-cf-typo-group">
            <h4><?php echo esc_html($title); ?></h4>
            <p class="dc-cf-style-field">
                <label><?php esc_html_e('Kolor czcionki', 'dc-contact-form'); ?></label>
                <input type="text" class="dc-cf-color-field" name="<?php echo esc_attr($name); ?>[color]" value="<?php echo esc_attr($color); ?>">
            </p>
            <p class="dc-cf-style-field">
                <label><?php esc_html_e('Rozmiar czcionki (px)', 'dc-contact-form'); ?></label>
                <input type="number" min="0" name="<?php echo esc_attr($name); ?>[size]" value="<?php echo esc_attr($size); ?>">
            </p>
            <p class="dc-cf-style-field">
                <label><?php esc_html_e('Grubosc czcionki', 'dc-contact-form'); ?></label>
                <input type="number" min="100" max="900" step="100" name="<?php echo esc_attr($name); ?>[weight]" value="<?php echo esc_attr($weight); ?>">
            </p>
            <p class="dc-cf-style-field">
                <label class="dc-cf-switch">
                    <input type="checkbox" name="<?php echo esc_attr($name); ?>[uppercase]" value="1" <?php checked($uppercase, '1'); ?>>
                    <span><?php esc_html_e('Uppercase', 'dc-contact-form'); ?></span>
                </label>
            </p>
            <?php if ($with_align) : ?>
                <p class="dc-cf-style-field">
                    <label><?php esc_html_e('Orientacja', 'dc-contact-form'); ?></label>
                    <select name="<?php echo esc_attr($name); ?>[align]">
                        <option value="left" <?php selected($align, 'left'); ?>><?php esc_html_e('Lewo', 'dc-contact-form'); ?></option>
                        <option value="center" <?php selected($align, 'center'); ?>><?php esc_html_e('Srodek', 'dc-contact-form'); ?></option>
                        <option value="right" <?php selected($align, 'right'); ?>><?php esc_html_e('Prawo', 'dc-contact-form'); ?></option>
                    </select>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }
}

new DC_Contact_Form_Plugin();
