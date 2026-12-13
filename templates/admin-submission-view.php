<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Submission Details', 'form-harbor' ); ?></h1>
    <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=form-harbor-submissions' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Back to Submissions', 'form-harbor' ); ?></a></p>

    <?php if ( empty( $submission ) ) : ?>
        <div class="notice notice-error"><p><?php esc_html_e( 'Submission not found.', 'form-harbor' ); ?></p></div>
    <?php else : ?>
        <?php $rclfh_data = rclfh_decode_json_array( $submission['submitted_data_json'] ); ?>
        <?php $rclfh_files = rclfh_decode_json_array( $submission['files_json'] ); ?>

        <table class="widefat striped">
            <tbody>
                <tr>
                    <th><?php esc_html_e( 'Submission ID', 'form-harbor' ); ?></th>
                    <td><?php echo absint( $submission['id'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Form', 'form-harbor' ); ?></th>
                    <td><?php echo esc_html( $submission['form_name'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Status', 'form-harbor' ); ?></th>
                    <td><?php echo esc_html( ucfirst( $submission['status'] ) ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Created', 'form-harbor' ); ?></th>
                    <td><?php echo esc_html( $submission['created_at'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'IP Hash', 'form-harbor' ); ?></th>
                    <td><code><?php echo esc_html( $submission['ip_hash'] ); ?></code></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'User Agent', 'form-harbor' ); ?></th>
                    <td><?php echo esc_html( isset( $submission['user_agent'] ) ? $submission['user_agent'] : '' ); ?></td>
                </tr>
            </tbody>
        </table>

        <h2><?php esc_html_e( 'Field Data', 'form-harbor' ); ?></h2>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Field', 'form-harbor' ); ?></th><th><?php esc_html_e( 'Value', 'form-harbor' ); ?></th></tr></thead>
            <tbody>
                <?php if ( empty( $rclfh_data ) ) : ?>
                    <tr><td colspan="2"><?php esc_html_e( 'No field data found.', 'form-harbor' ); ?></td></tr>
                <?php else : ?>
                    <?php foreach ( $rclfh_data as $rclfh_key => $rclfh_value ) : ?>
                        <tr>
                            <td><?php echo esc_html( $rclfh_key ); ?></td>
                            <td><?php echo esc_html( is_scalar( $rclfh_value ) ? (string) $rclfh_value : wp_json_encode( $rclfh_value ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <h2><?php esc_html_e( 'Files', 'form-harbor' ); ?></h2>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Field', 'form-harbor' ); ?></th><th><?php esc_html_e( 'File', 'form-harbor' ); ?></th></tr></thead>
            <tbody>
                <?php if ( empty( $rclfh_files ) ) : ?>
                    <tr><td colspan="2"><?php esc_html_e( 'No uploaded files.', 'form-harbor' ); ?></td></tr>
                <?php else : ?>
                    <?php foreach ( $rclfh_files as $rclfh_key => $rclfh_file ) : ?>
                        <tr>
                            <td><?php echo esc_html( $rclfh_key ); ?></td>
                            <td>
                                <?php if ( ! empty( $rclfh_file['content'] ) ) : ?>
                                    <?php
                                    $rclfh_download = wp_nonce_url(
                                        add_query_arg( array( 'action' => 'rclfh_download_file', 'id' => absint( $submission['id'] ), 'field' => $rclfh_key ), admin_url( 'admin-post.php' ) ),
                                        'rclfh_download_file',
                                        'rclfh_nonce'
                                    );
                                    ?>
                                    <a href="<?php echo esc_url( $rclfh_download ); ?>"><?php echo esc_html( $rclfh_file['name'] ); ?></a>
                                <?php elseif ( ! empty( $rclfh_file['url'] ) ) : ?>
                                    <a href="<?php echo esc_url( $rclfh_file['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( isset( $rclfh_file['name'] ) ? $rclfh_file['name'] : __( 'Download', 'form-harbor' ) ); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html( isset( $rclfh_file['name'] ) ? $rclfh_file['name'] : '' ); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
