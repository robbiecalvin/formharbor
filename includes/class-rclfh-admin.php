<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Admin {

    private $builder;
    private $submissions;
    private $settings;
    private $page_hooks = array();

    public function __construct() {
        $this->builder     = new RCLFH_Builder();
        $this->submissions = new RCLFH_Submissions();
        $this->settings    = new RCLFH_Settings();
    }

    public function hooks() {
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_action( 'admin_init', array( $this, 'admin_init' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_post_rclfh_save_form', array( $this, 'handle_save_form' ) );
        add_action( 'admin_post_rclfh_form_action', array( $this, 'handle_form_action' ) );
        add_action( 'admin_post_rclfh_save_style', array( $this, 'handle_save_style' ) );

        $this->submissions->hooks();
    }

    public function admin_init() {
        $this->settings->register();
    }

    public function enqueue_assets( $hook ) {
        if ( ! in_array( $hook, $this->page_hooks, true ) ) {
            return;
        }

        wp_enqueue_style( 'form-harbor-admin', RCLFH_URL . 'assets/css/admin.css', array(), RCLFH_VERSION );
        wp_enqueue_style( 'form-harbor-admin-ui', RCLFH_URL . 'assets/css/admin-ui.css', array( 'form-harbor-admin' ), RCLFH_VERSION );
        wp_enqueue_script( 'form-harbor-admin', RCLFH_URL . 'assets/js/admin.js', array( 'jquery' ), RCLFH_VERSION, true );
        wp_enqueue_script( 'form-harbor-admin-ui', RCLFH_URL . 'assets/js/admin-ui.js', array( 'form-harbor-admin' ), RCLFH_VERSION, true );
    }

    public function admin_menu() {
        $this->page_hooks[] = add_menu_page(
            __( 'Form Harbor', 'form-harbor' ),
            __( 'Form Harbor', 'form-harbor' ),
            'manage_options',
            'form-harbor',
            array( $this, 'render_forms_page' ),
            'dashicons-feedback',
            56
        );

        $this->page_hooks[] = add_submenu_page(
            'form-harbor',
            __( 'Forms', 'form-harbor' ),
            __( 'Forms', 'form-harbor' ),
            'manage_options',
            'form-harbor',
            array( $this, 'render_forms_page' )
        );

        $this->page_hooks[] = add_submenu_page(
            'form-harbor',
            __( 'Add New', 'form-harbor' ),
            __( 'Add New', 'form-harbor' ),
            'manage_options',
            'form-harbor-add-new',
            array( $this, 'render_add_edit_page' )
        );

        $this->page_hooks[] = add_submenu_page(
            'form-harbor',
            __( 'Submissions', 'form-harbor' ),
            __( 'Submissions', 'form-harbor' ),
            'manage_options',
            'form-harbor-submissions',
            array( $this, 'render_submissions_page' )
        );

        $this->page_hooks[] = add_submenu_page(
            'form-harbor',
            __( 'Settings', 'form-harbor' ),
            __( 'Settings', 'form-harbor' ),
            'manage_options',
            'form-harbor-settings',
            array( $this, 'render_settings_page' )
        );

        $this->page_hooks[] = add_submenu_page(
            'form-harbor',
            __( 'Style', 'form-harbor' ),
            __( 'Style', 'form-harbor' ),
            'manage_options',
            'form-harbor-style',
            array( $this, 'render_style_page' )
        );
    }

    public function render_forms_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        $forms  = $this->builder->get_forms();
        $counts = $this->submissions->get_counts_by_form();
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Form Harbor', 'form-harbor' ); ?></h1>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=form-harbor-add-new' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'form-harbor' ); ?></a>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'ID', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Name', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Quote Type', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Slug', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Submissions', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Shortcode', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'form-harbor' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $forms ) ) : ?>
                        <tr><td colspan="8"><?php esc_html_e( 'No forms found.', 'form-harbor' ); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ( $forms as $form ) : ?>
                            <?php
                            $form_id   = absint( $form['id'] );
                            $form_stat = isset( $counts[ $form_id ] ) ? $counts[ $form_id ] : array( 'total' => 0, 'new' => 0 );
                            $form_settings = rclfh_decode_json_array( $form['settings_json'] );
                            $quote_type    = isset( $form_settings['quote_type'] ) ? sanitize_title( $form_settings['quote_type'] ) : '';

                            $edit_url = admin_url( 'admin.php?page=form-harbor-add-new&form_id=' . $form_id );
                            $dup_url  = wp_nonce_url( admin_url( 'admin-post.php?action=rclfh_form_action&do=duplicate&id=' . $form_id ), 'rclfh_form_action_' . $form_id, 'rclfh_nonce' );
                            $del_url  = wp_nonce_url( admin_url( 'admin-post.php?action=rclfh_form_action&do=delete&id=' . $form_id ), 'rclfh_form_action_' . $form_id, 'rclfh_nonce' );
                            $toggle   = ( 'active' === $form['status'] ) ? 'inactive' : 'active';
                            $tog_url  = wp_nonce_url( admin_url( 'admin-post.php?action=rclfh_form_action&do=toggle&id=' . $form_id . '&status=' . $toggle ), 'rclfh_form_action_' . $form_id, 'rclfh_nonce' );
                            ?>
                            <tr>
                                <td><?php echo absint( $form_id ); ?></td>
                                <td><?php echo esc_html( $form['name'] ); ?></td>
                                <td><code><?php echo esc_html( $quote_type ? $quote_type : '-' ); ?></code></td>
                                <td><?php echo esc_html( $form['slug'] ); ?></td>
                                <td><?php echo esc_html( ucfirst( $form['status'] ) ); ?></td>
                                <td>
                                    <?php
                                    printf(
                                        /* translators: 1: Total submissions. 2: New submissions. */
                                        esc_html__( '%1$d total (%2$d new)', 'form-harbor' ),
                                        absint( $form_stat['total'] ),
                                        absint( $form_stat['new'] )
                                    );
                                    ?>
                                </td>
                                <td>
                                    <code>[form_harbor id="<?php echo absint( $form_id ); ?>"]</code>
                                    <?php if ( $quote_type ) : ?>
                                        <br /><code>[quick_form quote_type="<?php echo esc_attr( $quote_type ); ?>"]</code>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'form-harbor' ); ?></a> |
                                    <a href="<?php echo esc_url( $dup_url ); ?>"><?php esc_html_e( 'Duplicate', 'form-harbor' ); ?></a> |
                                    <a href="<?php echo esc_url( $tog_url ); ?>"><?php echo esc_html( 'active' === $form['status'] ? __( 'Deactivate', 'form-harbor' ) : __( 'Activate', 'form-harbor' ) ); ?></a> |
                                    <a href="<?php echo esc_url( $del_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this form and all submissions?', 'form-harbor' ) ); ?>')"><?php esc_html_e( 'Delete', 'form-harbor' ); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function render_add_edit_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        // The ID only selects the editor view for a privileged user.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $form_id = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0;
        $form    = $form_id ? $this->builder->get_form( $form_id ) : null;

        $fields = array();
        $form_settings = array();

        if ( $form ) {
            $fields        = rclfh_decode_json_array( $form['fields_json'] );
            $form_settings = rclfh_decode_json_array( $form['settings_json'] );
        }

        include RCLFH_PATH . 'templates/admin-form-editor.php';
    }

    public function render_submissions_page() {
        $this->submissions->render_page();
    }

    public function render_settings_page() {
        $this->settings->render_page();
    }

    public function render_style_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        $settings = rclfh_get_settings();
        $custom_css = isset( $settings['custom_form_css'] ) ? (string) $settings['custom_form_css'] : '';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Form Harbor Style', 'form-harbor' ); ?></h1>
            <p><?php esc_html_e( 'Add custom CSS for Form Harbor frontend forms.', 'form-harbor' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="rclfh_save_style" />
                <?php wp_nonce_field( 'rclfh_save_style', 'rclfh_save_style_nonce' ); ?>
                <textarea name="custom_form_css" rows="18" class="large-text code"><?php echo esc_textarea( $custom_css ); ?></textarea>
                <?php submit_button( __( 'Save Style', 'form-harbor' ) ); ?>
            </form>
        </div>
        <?php
    }

    public function handle_save_form() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        check_admin_referer( 'rclfh_save_form', 'rclfh_nonce' );

        $form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

        $raw = array(
            'name'     => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
            'slug'     => isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '',
            // Builder methods sanitize each submitted field definition.
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            'fields'   => isset( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array(),
            // Builder methods sanitize each submitted form setting.
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            'settings' => isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(),
        );

        $result = $this->builder->save_form( $form_id, $raw );

        if ( is_wp_error( $result ) ) {
            $target = admin_url( 'admin.php?page=form-harbor-add-new' );
            if ( $form_id ) {
                $target = add_query_arg( 'form_id', $form_id, $target );
            }
            $target = add_query_arg( 'rclfh_error', rawurlencode( $result->get_error_message() ), $target );
            wp_safe_redirect( $target );
            exit;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=form-harbor' ) );
        exit;
    }

    public function handle_form_action() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        $form_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $action  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';

        check_admin_referer( 'rclfh_form_action_' . $form_id, 'rclfh_nonce' );

        if ( 'delete' === $action ) {
            $this->builder->delete_form( $form_id );
        } elseif ( 'duplicate' === $action ) {
            $this->builder->duplicate_form( $form_id );
        } elseif ( 'toggle' === $action ) {
            $status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'inactive';
            $this->builder->set_status( $form_id, $status );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=form-harbor' ) );
        exit;
    }

    public function handle_save_style() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        check_admin_referer( 'rclfh_save_style', 'rclfh_save_style_nonce' );

        $settings = rclfh_get_settings();
        $settings['custom_form_css'] = isset( $_POST['custom_form_css'] ) ? wp_kses_post( (string) wp_unslash( $_POST['custom_form_css'] ) ) : '';
        update_option( 'qfrm_settings', rclfh_sanitize_settings( $settings ) );
        wp_safe_redirect( admin_url( 'admin.php?page=form-harbor-style' ) );
        exit;
    }
}
