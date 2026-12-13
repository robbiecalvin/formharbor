<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Notifications {

    public function hooks() {
        add_action( 'admin_notices', array( $this, 'render_admin_notice' ) );
        add_action( 'admin_post_rclfh_dismiss_notice', array( $this, 'dismiss_notice' ) );
        add_action( 'admin_post_rclfh_dismiss_notice', array( $this, 'dismiss_notice' ) );
    }

    public function render_admin_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $count = rclfh_new_submissions_count();
        if ( $count < 1 ) {
            return;
        }

        $dismiss_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=rclfh_dismiss_notice' ),
            'rclfh_dismiss_notice',
            'rclfh_notice_nonce'
        );

        $submissions_url = admin_url( 'admin.php?page=form-harbor-submissions' );

        ?>
        <div class="notice notice-info is-dismissible rclfh-admin-notice">
            <p>
                <?php
                printf(
                    /* translators: %d: Number of new submissions. */
                    esc_html__( 'Form Harbor: You have %d new submissions.', 'form-harbor' ),
                    absint( $count )
                );
                ?>
                <a href="<?php echo esc_url( $submissions_url ); ?>"><?php esc_html_e( 'View submissions', 'form-harbor' ); ?></a>
            </p>
            <p>
                <a class="button button-secondary" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'form-harbor' ); ?></a>
            </p>
        </div>
        <?php
    }

    public function dismiss_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        check_admin_referer( 'rclfh_dismiss_notice', 'rclfh_notice_nonce' );
        rclfh_reset_new_submission_count();

        wp_safe_redirect( admin_url( 'admin.php?page=form-harbor-submissions' ) );
        exit;
    }
}
