<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Settings {

    public function register() {
        register_setting( 'rclfh_settings_group', 'qfrm_settings', array( $this, 'sanitize' ) );

        add_settings_section(
            'rclfh_main_settings',
            __( 'Global Settings', 'form-harbor' ),
            '__return_false',
            'form-harbor-settings'
        );

        add_settings_field( 'default_notification_email', __( 'Default Notification Email', 'form-harbor' ), array( $this, 'field_default_notification_email' ), 'form-harbor-settings', 'rclfh_main_settings' );
        add_settings_field( 'rate_limit_window', __( 'Rate Limit Window (seconds)', 'form-harbor' ), array( $this, 'field_rate_limit_window' ), 'form-harbor-settings', 'rclfh_main_settings' );
        add_settings_field( 'rate_limit_max_submits', __( 'Max Submissions in Window', 'form-harbor' ), array( $this, 'field_rate_limit_max_submits' ), 'form-harbor-settings', 'rclfh_main_settings' );
        add_settings_field( 'allowed_upload_mimes', __( 'Allowed Upload Extensions', 'form-harbor' ), array( $this, 'field_allowed_upload_mimes' ), 'form-harbor-settings', 'rclfh_main_settings' );
        add_settings_field( 'max_upload_size_mb', __( 'Max Upload Size (MB)', 'form-harbor' ), array( $this, 'field_max_upload_size_mb' ), 'form-harbor-settings', 'rclfh_main_settings' );
        add_settings_field( 'store_user_agent', __( 'Store User Agent', 'form-harbor' ), array( $this, 'field_store_user_agent' ), 'form-harbor-settings', 'rclfh_main_settings' );
        add_settings_field( 'retention_days', __( 'Data Retention (days)', 'form-harbor' ), array( $this, 'field_retention_days' ), 'form-harbor-settings', 'rclfh_main_settings' );
    }

    public function sanitize( $input ) {
        if ( ! is_array( $input ) ) {
            $input = array();
        }

        return rclfh_sanitize_settings( $input );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'form-harbor' ) );
        }

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Form Harbor Settings', 'form-harbor' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'rclfh_settings_group' );
                do_settings_sections( 'form-harbor-settings' );
                submit_button();
                ?>
            </form>

        </div>
        <?php
    }

    private function get_setting( $key ) {
        $settings = rclfh_get_settings();
        return isset( $settings[ $key ] ) ? $settings[ $key ] : '';
    }

    public function field_default_notification_email() {
        printf(
            '<input type="email" class="regular-text" name="qfrm_settings[default_notification_email]" value="%s" />',
            esc_attr( $this->get_setting( 'default_notification_email' ) )
        );
    }

    public function field_rate_limit_window() {
        printf(
            '<input type="number" min="5" class="small-text" name="qfrm_settings[rate_limit_window]" value="%d" />',
            absint( $this->get_setting( 'rate_limit_window' ) )
        );
    }

    public function field_rate_limit_max_submits() {
        printf(
            '<input type="number" min="1" class="small-text" name="qfrm_settings[rate_limit_max_submits]" value="%d" />',
            absint( $this->get_setting( 'rate_limit_max_submits' ) )
        );
    }

    public function field_allowed_upload_mimes() {
        printf(
            '<input type="text" class="regular-text" name="qfrm_settings[allowed_upload_mimes]" value="%s" />',
            esc_attr( $this->get_setting( 'allowed_upload_mimes' ) )
        );
        echo '<p class="description">' . esc_html__( 'Comma-separated extensions, e.g. jpg,png,pdf', 'form-harbor' ) . '</p>';
    }

    public function field_max_upload_size_mb() {
        printf(
            '<input type="number" min="1" max="5" class="small-text" name="qfrm_settings[max_upload_size_mb]" value="%d" />',
            absint( $this->get_setting( 'max_upload_size_mb' ) )
        );
    }

    public function field_store_user_agent() {
        printf(
            '<label><input type="checkbox" name="qfrm_settings[store_user_agent]" value="1" %s /> %s</label>',
            checked( 1, absint( $this->get_setting( 'store_user_agent' ) ), false ),
            esc_html__( 'Store user agent string with submissions.', 'form-harbor' )
        );
    }

    public function field_retention_days() {
        printf(
            '<input type="number" min="1" class="small-text" name="qfrm_settings[retention_days]" value="%d" />',
            absint( $this->get_setting( 'retention_days' ) )
        );
    }

}
