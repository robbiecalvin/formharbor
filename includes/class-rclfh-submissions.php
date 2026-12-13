<?php
// The plugin stores form definitions and inbox data in its own database tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Submissions {

    public function hooks() {
        add_action( 'admin_post_rclfh_mark_submission', array( $this, 'handle_mark_status' ) );
        add_action( 'admin_post_rclfh_delete_submission', array( $this, 'handle_delete_submission' ) );
        add_action( 'admin_post_rclfh_download_file', array( $this, 'handle_download_file' ) );
        add_action( 'admin_post_rclfh_export_csv', array( $this, 'handle_export_csv' ) );
    }

    public function get_counts_by_form() {
        global $wpdb;

        $table = rclfh_table_submissions();
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, COUNT(*) as total, SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) as new_count FROM %i GROUP BY form_id", $table ), ARRAY_A );

        $mapped = array();
        foreach ( $rows as $row ) {
            $mapped[ absint( $row['form_id'] ) ] = array(
                'total' => absint( $row['total'] ),
                'new'   => absint( $row['new_count'] ),
            );
        }

        return $mapped;
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        // This parameter selects a record for display to an administrator.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $submission_id = isset( $_GET['submission_id'] ) ? absint( wp_unslash( $_GET['submission_id'] ) ) : 0;

        if ( $submission_id ) {
            $submission = $this->get_submission( $submission_id );
            include RCLFH_PATH . 'templates/admin-submission-view.php';
            return;
        }

        $forms = ( new RCLFH_Builder() )->get_forms();

        // The read-only inbox filters have no side effects.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $filters = array(
            'form_id'    => isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0,
            'status'     => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
            'date_start' => isset( $_GET['date_start'] ) ? sanitize_text_field( wp_unslash( $_GET['date_start'] ) ) : '',
            'date_end'   => isset( $_GET['date_end'] ) ? sanitize_text_field( wp_unslash( $_GET['date_end'] ) ) : '',
            'paged'      => isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1,
        );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $per_page    = 20;
        $query_data  = $this->query_submissions( $filters, $per_page );
        $submissions = $query_data['rows'];
        $total       = $query_data['total'];
        $total_pages = (int) ceil( $total / $per_page );

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Form Harbor Submissions', 'form-harbor' ); ?></h1>

            <form method="get" class="rclfh-filters">
                <input type="hidden" name="page" value="form-harbor-submissions" />
                <select name="form_id">
                    <option value="0"><?php esc_html_e( 'All forms', 'form-harbor' ); ?></option>
                    <?php foreach ( $forms as $form ) : ?>
                        <option value="<?php echo absint( $form['id'] ); ?>" <?php selected( $filters['form_id'], absint( $form['id'] ) ); ?>>
                            <?php echo esc_html( $form['name'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="status">
                    <option value=""><?php esc_html_e( 'All statuses', 'form-harbor' ); ?></option>
                    <option value="new" <?php selected( $filters['status'], 'new' ); ?>><?php esc_html_e( 'New', 'form-harbor' ); ?></option>
                    <option value="read" <?php selected( $filters['status'], 'read' ); ?>><?php esc_html_e( 'Read', 'form-harbor' ); ?></option>
                </select>

                <input type="date" name="date_start" value="<?php echo esc_attr( $filters['date_start'] ); ?>" />
                <input type="date" name="date_end" value="<?php echo esc_attr( $filters['date_end'] ); ?>" />
                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'form-harbor' ); ?></button>
            </form>

            <p>
                <?php if ( $filters['form_id'] ) : ?>
                    <?php $export_url = wp_nonce_url( admin_url( 'admin-post.php?action=rclfh_export_csv&form_id=' . absint( $filters['form_id'] ) ), 'rclfh_export_csv', 'rclfh_nonce' ); ?>
                    <a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary"><?php esc_html_e( 'Export CSV for Selected Form', 'form-harbor' ); ?></a>
                <?php endif; ?>
            </p>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'ID', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Form', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Date', 'form-harbor' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'form-harbor' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $submissions ) ) : ?>
                        <tr><td colspan="5"><?php esc_html_e( 'No submissions found.', 'form-harbor' ); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ( $submissions as $submission ) : ?>
                            <?php $view_url = admin_url( 'admin.php?page=form-harbor-submissions&submission_id=' . absint( $submission['id'] ) ); ?>
                            <?php $toggle_to = ( 'new' === $submission['status'] ) ? 'read' : 'new'; ?>
                            <?php
                            $mark_url = wp_nonce_url(
                                admin_url( 'admin-post.php?action=rclfh_mark_submission&id=' . absint( $submission['id'] ) . '&status=' . $toggle_to ),
                                'rclfh_mark_submission_' . absint( $submission['id'] ),
                                'rclfh_nonce'
                            );
                            $delete_url = wp_nonce_url(
                                admin_url( 'admin-post.php?action=rclfh_delete_submission&id=' . absint( $submission['id'] ) ),
                                'rclfh_delete_submission_' . absint( $submission['id'] ),
                                'rclfh_nonce'
                            );
                            ?>
                            <tr>
                                <td><?php echo absint( $submission['id'] ); ?></td>
                                <td><?php echo esc_html( $submission['form_name'] ); ?></td>
                                <td><?php echo esc_html( ucfirst( $submission['status'] ) ); ?></td>
                                <td><?php echo esc_html( $submission['created_at'] ); ?></td>
                                <td>
                                    <a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'form-harbor' ); ?></a> |
                                    <a href="<?php echo esc_url( $mark_url ); ?>"><?php echo esc_html( 'new' === $submission['status'] ? __( 'Mark Read', 'form-harbor' ) : __( 'Mark New', 'form-harbor' ) ); ?></a> |
                                    <a href="<?php echo esc_url( $delete_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this submission?', 'form-harbor' ) ); ?>')"><?php esc_html_e( 'Delete', 'form-harbor' ); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ( $total_pages > 1 ) : ?>
                <div class="tablenav"><div class="tablenav-pages">
                    <?php
                    echo wp_kses_post(
                        paginate_links(
                            array(
                                'base'      => add_query_arg( 'paged', '%#%' ),
                                'format'    => '',
                                'current'   => $filters['paged'],
                                'total'     => $total_pages,
                                'prev_text' => '&laquo;',
                                'next_text' => '&raquo;',
                            )
                        )
                    );
                    ?>
                </div></div>
            <?php endif; ?>
        </div>
        <?php
    }

    public function query_submissions( $filters, $per_page = 20 ) {
        global $wpdb;

        $sub_table  = rclfh_table_submissions();
        $form_table = rclfh_table_forms();

        $form_id = absint( $filters['form_id'] ?? 0 );
        $status = in_array( $filters['status'] ?? '', array( 'new', 'read' ), true ) ? $filters['status'] : '';
        $from = empty( $filters['date_start'] ) ? '1000-01-01' : $filters['date_start'];
        $to = empty( $filters['date_end'] ) ? '9999-12-31' : $filters['date_end'];
        $from .= ' 00:00:00';
        $to .= ' 23:59:59';

        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE (%d = 0 OR form_id = %d)
                 AND (%s = '' OR status = %s) AND created_at BETWEEN %s AND %s",
                $sub_table, $form_id, $form_id, $status, $status, $from, $to
            )
        );
        $offset = ( max( 1, absint( $filters['paged'] ?? 1 ) ) - 1 ) * $per_page;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT s.id, s.status, s.created_at, f.name AS form_name
                 FROM %i s LEFT JOIN %i f ON f.id = s.form_id
                 WHERE (%d = 0 OR s.form_id = %d) AND (%s = '' OR s.status = %s)
                 AND s.created_at BETWEEN %s AND %s ORDER BY s.id DESC LIMIT %d OFFSET %d",
                $sub_table, $form_table, $form_id, $form_id, $status, $status, $from, $to, $per_page, $offset
            ),
            ARRAY_A
        );

        return array(
            'rows'  => $rows,
            'total' => $total,
        );
    }

    public function get_submission( $submission_id ) {
        global $wpdb;

        $sub_table  = rclfh_table_submissions();
        $form_table = rclfh_table_forms();

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT s.*, f.name AS form_name
            FROM %i s
            LEFT JOIN %i f ON f.id = s.form_id
            WHERE s.id = %d
            LIMIT 1",
            $sub_table, $form_table,
            absint( $submission_id )
        ), ARRAY_A );
    }

    public function handle_mark_status() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        $submission_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $status        = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'read';

        check_admin_referer( 'rclfh_mark_submission_' . $submission_id, 'rclfh_nonce' );

        if ( ! in_array( $status, array( 'new', 'read' ), true ) ) {
            $status = 'read';
        }

        global $wpdb;
        $table = rclfh_table_submissions();

        $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE id = %d", $table, $status, $submission_id ) );

        wp_safe_redirect( admin_url( 'admin.php?page=form-harbor-submissions' ) );
        exit;
    }

    public function handle_delete_submission() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        $submission_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        check_admin_referer( 'rclfh_delete_submission_' . $submission_id, 'rclfh_nonce' );

        global $wpdb;
        $table = rclfh_table_submissions();

        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id = %d", $table, $submission_id ) );

        wp_safe_redirect( admin_url( 'admin.php?page=form-harbor-submissions' ) );
        exit;
    }

    public function handle_download_file() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ), '', array( 'response' => 403 ) );
        }

        check_admin_referer( 'rclfh_download_file', 'rclfh_nonce' );
        $id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $key = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';
        $row = $this->get_submission( $id );
        $files = rclfh_decode_json_array( $row['files_json'] ?? '' );
        $file = $files[ $key ] ?? array();
        $content = empty( $file['content'] ) ? false : base64_decode( $file['content'], true );

        if ( false === $content ) {
            wp_die( esc_html__( 'Attachment not found.', 'form-harbor' ), '', array( 'response' => 404 ) );
        }

        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/octet-stream' );
        header( 'Content-Disposition: attachment; filename="' . rawurlencode( sanitize_file_name( $file['name'] ) ) . '"' );
        // Send the original bytes as a download, never as rendered HTML.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $content;
        exit;
    }

    public function handle_export_csv() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'form-harbor' ) );
        }

        check_admin_referer( 'rclfh_export_csv', 'rclfh_nonce' );

        $form_id = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0;
        if ( ! $form_id ) {
            wp_die( esc_html__( 'Form ID is required.', 'form-harbor' ) );
        }

        global $wpdb;
        $table = rclfh_table_submissions();

        $filename = 'form-harbor-submissions-' . $form_id . '-' . gmdate( 'Ymd-His' ) . '.csv';

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $filename );

        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'Submission ID', 'Form ID', 'Status', 'Created At', 'Data JSON', 'Files JSON' ) );

        // Fetch one record at a time because each submission can include private file data.
        $last_id = PHP_INT_MAX;
        while ( $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, form_id, status, created_at, submitted_data_json, files_json FROM %i WHERE form_id = %d AND id < %d ORDER BY id DESC LIMIT 1',
                $table, $form_id, $last_id
            ),
            ARRAY_A
        ) ) {
            $last_id = (int) $row['id'];
            $files = rclfh_decode_json_array( $row['files_json'] );
            foreach ( $files as &$file ) {
                unset( $file['content'], $file['path'] );
            }
            unset( $file );
            fputcsv(
                $out,
                array(
                    $row['id'],
                    $row['form_id'],
                    $row['status'],
                    $row['created_at'],
                    $row['submitted_data_json'],
                    wp_json_encode( $files ),
                )
            );
        }

        // php://output is the current HTTP response stream.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $out );
        exit;
    }
}
