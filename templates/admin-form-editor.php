<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$rclfh_form_id      = isset( $form['id'] ) ? absint( $form['id'] ) : 0;
$rclfh_form_name    = isset( $form['name'] ) ? $form['name'] : '';
$rclfh_form_slug    = isset( $form['slug'] ) ? $form['slug'] : '';
$rclfh_global_email = rclfh_get_settings()['default_notification_email'];

$rclfh_defaults = array(
    'quote_type'              => '',
    'success_message'         => 'Thank you! Your submission has been received.',
    'admin_notification'      => 0,
    'notification_recipients' => $rclfh_global_email,
    'email_subject'           => 'New submission for {{form_name}}',
    'redirect_url'            => '',
    'save_to_db'              => 1,
    'spam_protection'         => 1,
);

$rclfh_form_settings = wp_parse_args( $form_settings, $rclfh_defaults );

// Display-only status after a form-save redirect.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
if ( isset( $_GET['rclfh_error'] ) ) {
    echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['rclfh_error'] ) ) ) . '</p></div>';
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap">
    <h1><?php echo $rclfh_form_id ? esc_html__( 'Edit Form', 'form-harbor' ) : esc_html__( 'Add New Form', 'form-harbor' ); ?></h1>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="rclfh-form-editor">
        <input type="hidden" name="action" value="rclfh_save_form" />
        <input type="hidden" name="form_id" value="<?php echo absint( $rclfh_form_id ); ?>" />
        <?php wp_nonce_field( 'rclfh_save_form', 'rclfh_nonce' ); ?>

        <table class="form-table">
            <tr>
                <th><label for="rclfh_name"><?php esc_html_e( 'Form Name', 'form-harbor' ); ?></label></th>
                <td><input id="rclfh_name" name="name" type="text" class="regular-text" value="<?php echo esc_attr( $rclfh_form_name ); ?>" required /></td>
            </tr>
            <tr>
                <th><label for="rclfh_slug"><?php esc_html_e( 'Slug', 'form-harbor' ); ?></label></th>
                <td><input id="rclfh_slug" name="slug" type="text" class="regular-text" value="<?php echo esc_attr( $rclfh_form_slug ); ?>" /></td>
            </tr>
            <tr>
                <th><label for="rclfh_quote_type"><?php esc_html_e( 'Quote Type Key', 'form-harbor' ); ?></label></th>
                <td>
                    <input id="rclfh_quote_type" name="settings[quote_type]" type="text" class="regular-text" value="<?php echo esc_attr( $rclfh_form_settings['quote_type'] ); ?>" />
                    <p class="description"><?php esc_html_e( 'Use a machine key like web-design or seo. Then render via [quick_form quote_type="web-design"].', 'form-harbor' ); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Fields', 'form-harbor' ); ?></h2>

        <table class="widefat striped" id="rclfh-fields-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Type', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Label', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Name Key', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Required', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Placeholder', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Default', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Options (one per line)', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Show If Field', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Show If Value(s)', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Min', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Max', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Regex', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'File Types', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'File Max MB', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Order', 'form-harbor' ); ?></th>
                    <th><?php esc_html_e( 'Delete', 'form-harbor' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! empty( $fields ) ) : ?>
                    <?php foreach ( $fields as $rclfh_i => $rclfh_field ) : ?>
                        <tr class="rclfh-field-row">
                            <td>
                                <select name="fields[<?php echo absint( $rclfh_i ); ?>][type]" class="rclfh-type">
                                    <?php foreach ( array( 'text', 'email', 'phone', 'textarea', 'dropdown', 'checkbox', 'radio', 'consent', 'hidden', 'file' ) as $type ) : ?>
                                        <option value="<?php echo esc_attr( $type ); ?>" <?php selected( $rclfh_field['type'], $type ); ?>><?php echo esc_html( ucfirst( $type ) ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][label]" value="<?php echo esc_attr( isset( $rclfh_field['label'] ) ? $rclfh_field['label'] : '' ); ?>" /></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][name]" value="<?php echo esc_attr( isset( $rclfh_field['name'] ) ? $rclfh_field['name'] : '' ); ?>" /></td>
                            <td><input type="checkbox" name="fields[<?php echo absint( $rclfh_i ); ?>][required]" value="1" <?php checked( ! empty( $rclfh_field['required'] ) ); ?> /></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][placeholder]" value="<?php echo esc_attr( isset( $rclfh_field['placeholder'] ) ? $rclfh_field['placeholder'] : '' ); ?>" /></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][default]" value="<?php echo esc_attr( isset( $rclfh_field['default'] ) ? $rclfh_field['default'] : '' ); ?>" /></td>
                            <td><textarea name="fields[<?php echo absint( $rclfh_i ); ?>][options]"><?php echo esc_textarea( isset( $rclfh_field['options'] ) ? ( is_array( $rclfh_field['options'] ) ? implode( "\n", $rclfh_field['options'] ) : $rclfh_field['options'] ) : '' ); ?></textarea></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][conditional_field]" value="<?php echo esc_attr( isset( $rclfh_field['conditional_field'] ) ? $rclfh_field['conditional_field'] : '' ); ?>" placeholder="service_type" /></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][conditional_values]" value="<?php echo esc_attr( isset( $rclfh_field['conditional_values'] ) && is_array( $rclfh_field['conditional_values'] ) ? implode( ',', $rclfh_field['conditional_values'] ) : ( isset( $rclfh_field['conditional_values'] ) ? $rclfh_field['conditional_values'] : '' ) ); ?>" placeholder="basic,standard" /></td>
                            <td><input type="number" min="0" name="fields[<?php echo absint( $rclfh_i ); ?>][min_length]" value="<?php echo esc_attr( isset( $rclfh_field['min_length'] ) ? absint( $rclfh_field['min_length'] ) : 0 ); ?>" /></td>
                            <td><input type="number" min="0" name="fields[<?php echo absint( $rclfh_i ); ?>][max_length]" value="<?php echo esc_attr( isset( $rclfh_field['max_length'] ) ? absint( $rclfh_field['max_length'] ) : 0 ); ?>" /></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][regex]" value="<?php echo esc_attr( isset( $rclfh_field['regex'] ) ? $rclfh_field['regex'] : '' ); ?>" /></td>
                            <td><input type="text" name="fields[<?php echo absint( $rclfh_i ); ?>][allowed_mime]" value="<?php echo esc_attr( isset( $rclfh_field['allowed_mime'] ) ? $rclfh_field['allowed_mime'] : '' ); ?>" /></td>
                            <td><input type="number" min="0" name="fields[<?php echo absint( $rclfh_i ); ?>][max_size_mb]" value="<?php echo esc_attr( isset( $rclfh_field['max_size_mb'] ) ? absint( $rclfh_field['max_size_mb'] ) : 0 ); ?>" /></td>
                            <td>
                                <button class="button rclfh-move-up" type="button">↑</button>
                                <button class="button rclfh-move-down" type="button">↓</button>
                            </td>
                            <td><button type="button" class="button rclfh-remove-row"><?php esc_html_e( 'Remove', 'form-harbor' ); ?></button></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <p><button type="button" class="button button-secondary" id="rclfh-add-field"><?php esc_html_e( 'Add Field', 'form-harbor' ); ?></button></p>

        <h2><?php esc_html_e( 'Form Settings', 'form-harbor' ); ?></h2>
        <table class="form-table">
            <tr>
                <th><label for="rclfh_success_message"><?php esc_html_e( 'Success Message', 'form-harbor' ); ?></label></th>
                <td><textarea id="rclfh_success_message" name="settings[success_message]" class="large-text"><?php echo esc_textarea( $rclfh_form_settings['success_message'] ); ?></textarea></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Admin Email Notification', 'form-harbor' ); ?></th>
                <td><label><input type="checkbox" name="settings[admin_notification]" value="1" <?php checked( ! empty( $rclfh_form_settings['admin_notification'] ) ); ?> /> <?php esc_html_e( 'Enable', 'form-harbor' ); ?></label></td>
            </tr>
            <tr>
                <th><label for="rclfh_recipients"><?php esc_html_e( 'Notification Recipients', 'form-harbor' ); ?></label></th>
                <td><input id="rclfh_recipients" type="text" class="regular-text" name="settings[notification_recipients]" value="<?php echo esc_attr( $rclfh_form_settings['notification_recipients'] ); ?>" /><p class="description"><?php esc_html_e( 'Comma-separated emails.', 'form-harbor' ); ?></p></td>
            </tr>
            <tr>
                <th><label for="rclfh_email_subject"><?php esc_html_e( 'Email Subject Template', 'form-harbor' ); ?></label></th>
                <td><input id="rclfh_email_subject" type="text" class="regular-text" name="settings[email_subject]" value="<?php echo esc_attr( $rclfh_form_settings['email_subject'] ); ?>" /><p class="description"><?php esc_html_e( 'Supports {{form_name}}.', 'form-harbor' ); ?></p></td>
            </tr>
            <tr>
                <th><label for="rclfh_redirect_url"><?php esc_html_e( 'Redirect URL', 'form-harbor' ); ?></label></th>
                <td><input id="rclfh_redirect_url" type="url" class="regular-text" name="settings[redirect_url]" value="<?php echo esc_attr( $rclfh_form_settings['redirect_url'] ); ?>" /></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Save to Database', 'form-harbor' ); ?></th>
                <td><label><input type="checkbox" name="settings[save_to_db]" value="1" <?php checked( ! empty( $rclfh_form_settings['save_to_db'] ) ); ?> /> <?php esc_html_e( 'Enable', 'form-harbor' ); ?></label></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Spam Protection', 'form-harbor' ); ?></th>
                <td><label><input type="checkbox" name="settings[spam_protection]" value="1" <?php checked( ! empty( $rclfh_form_settings['spam_protection'] ) ); ?> /> <?php esc_html_e( 'Enable honeypot + rate limit', 'form-harbor' ); ?></label></td>
            </tr>
        </table>

        <?php submit_button( $rclfh_form_id ? __( 'Update Form', 'form-harbor' ) : __( 'Create Form', 'form-harbor' ) ); ?>
    </form>
</div>
