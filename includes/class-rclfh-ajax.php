<?php
// The plugin stores form definitions and inbox data in its own database tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Ajax {

    public function hooks() {
        add_action( 'wp_ajax_rclfh_submit', array( $this, 'submit' ) );
        add_action( 'wp_ajax_nopriv_rclfh_submit', array( $this, 'submit' ) );
    }

    public function submit() {
        check_ajax_referer( 'rclfh_submit', 'rclfh_nonce' );

        $form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
        if ( ! $form_id ) {
            wp_send_json_error( array( 'message' => __( 'Invalid form.', 'form-harbor' ) ), 400 );
        }

        $builder = new RCLFH_Builder();
        $form    = $builder->get_form( $form_id );

        if ( ! $form || 'active' !== $form['status'] ) {
            wp_send_json_error( array( 'message' => __( 'Form not available.', 'form-harbor' ) ), 404 );
        }

        $fields   = rclfh_decode_json_array( $form['fields_json'] );
        $settings = rclfh_decode_json_array( $form['settings_json'] );

        $spam_enabled = isset( $settings['spam_protection'] ) ? (bool) $settings['spam_protection'] : true;

        if ( $spam_enabled && ! empty( $_POST['rclfh_hp'] ) ) {
            wp_send_json_success(
                array(
                    'message'  => __( 'Thank you! Your submission has been received.', 'form-harbor' ),
                    'redirect' => '',
                )
            );
        }

        $ip_hash = rclfh_hash_ip();

        if ( $spam_enabled && $this->is_rate_limited( $ip_hash ) ) {
            wp_send_json_error( array( 'message' => __( 'Please wait before submitting again.', 'form-harbor' ) ), 429 );
        }

        // Each value and uploaded file is validated against the stored form schema.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        $validation = $this->validate_and_sanitize_submission( $fields, $_POST, $_FILES );
        if ( is_wp_error( $validation ) ) {
            wp_send_json_error( array( 'message' => $validation->get_error_message() ), 422 );
        }

        $submitted_data = $validation['data'];
        $files_data     = $validation['files'];
        $save_to_db = isset( $settings['save_to_db'] ) ? (bool) $settings['save_to_db'] : true;

        if ( ! $save_to_db && $files_data ) {
            wp_send_json_error( array( 'message' => __( 'This form must save submissions to accept file uploads.', 'form-harbor' ) ), 422 );
        }


        $submission_id = 0;
        if ( $save_to_db ) {
            $inserted = $this->store_submission( $form_id, $submitted_data, $files_data, $ip_hash );
            if ( is_wp_error( $inserted ) ) {
                wp_send_json_error( array( 'message' => $inserted->get_error_message() ), 500 );
            }

            $submission_id = (int) $inserted;
            rclfh_increment_new_submission_count();
        }
        $this->record_rate_hit( $ip_hash );

        if ( ! empty( $settings['admin_notification'] ) ) {
            $this->send_notification_email( $form, $submitted_data, $files_data, $settings );
        }

        $success_message = ! empty( $settings['success_message'] ) ? $settings['success_message'] : __( 'Thank you! Your submission has been received.', 'form-harbor' );
        $redirect_url    = ! empty( $settings['redirect_url'] ) ? esc_url_raw( $settings['redirect_url'] ) : '';
        if ( $submission_id ) {
            $estimate_url = apply_filters( 'rclfh_submission_redirect', '', $form, $submission_id, $submitted_data );
            if ( is_string( $estimate_url ) && '' !== $estimate_url ) {
                $redirect_url = wp_validate_redirect( $estimate_url, $redirect_url );
            }
        }

        wp_send_json_success(
            array(
                'message'  => $success_message,
                'redirect' => $redirect_url,
            )
        );
    }

    private function is_rate_limited( $ip_hash ) {
        $settings = rclfh_get_settings();
        $window   = absint( $settings['rate_limit_window'] );
        $max      = absint( $settings['rate_limit_max_submits'] );

        $window = max( 5, $window );
        $max    = max( 1, $max );

        $bucket = get_transient( 'rclfh_rate_' . $ip_hash );
        if ( ! is_array( $bucket ) || empty( $bucket['count'] ) ) {
            return false;
        }

        $count = absint( $bucket['count'] );
        return $count >= $max;
    }

    private function record_rate_hit( $ip_hash ) {
        $settings = rclfh_get_settings();
        $window   = max( 5, absint( $settings['rate_limit_window'] ) );

        $key    = 'rclfh_rate_' . $ip_hash;
        $bucket = get_transient( $key );
        if ( ! is_array( $bucket ) ) {
            $bucket = array( 'count' => 0 );
        }

        $bucket['count'] = absint( $bucket['count'] ) + 1;
        set_transient( $key, $bucket, $window );
    }

    private function validate_and_sanitize_submission( $fields, $raw_post, $raw_files ) {
        $data       = array();
        $files_data = array();
        $total_bytes = 0;

        foreach ( $fields as $field ) {
            $type     = isset( $field['type'] ) ? $field['type'] : 'text';
            $name     = isset( $field['name'] ) ? $field['name'] : '';
            $label    = isset( $field['label'] ) ? $field['label'] : $name;
            $required = ! empty( $field['required'] );

            if ( '' === $name ) {
                continue;
            }

            if ( ! $this->is_field_visible_for_submission( $field, $raw_post ) ) {
                continue;
            }

            if ( 'file' === $type ) {
                $file_result = $this->handle_file_field( $field, $raw_files, $required );
                if ( is_wp_error( $file_result ) ) {
                    return $file_result;
                }

                if ( ! empty( $file_result ) ) {
                    $total_bytes += $file_result['size'];
                    if ( $total_bytes > 5 * MB_IN_BYTES ) {
                        return new WP_Error( 'rclfh_total_file_size', __( 'Attachments must total 5 MB or less per submission.', 'form-harbor' ) );
                    }
                    $files_data[ $name ] = $file_result;
                }
                continue;
            }

            $value = isset( $raw_post[ $name ] ) ? wp_unslash( $raw_post[ $name ] ) : '';
            $checkbox_options = ( 'checkbox' === $type && isset( $field['options'] ) && is_array( $field['options'] ) && ! empty( $field['options'] ) );

            if ( is_array( $value ) && ! $checkbox_options ) {
                $value = implode( ',', array_map( 'sanitize_text_field', $value ) );
            }

            switch ( $type ) {
                case 'email':
                    $value = sanitize_email( $value );
                    if ( $required && '' === $value ) {
                        return new WP_Error( 'rclfh_required_email', sprintf(
                            /* translators: %s: Field label. */
                            __( '%s is required.', 'form-harbor' ), $label ) );
                    }
                    if ( '' !== $value && ! is_email( $value ) ) {
                        return new WP_Error( 'rclfh_invalid_email', sprintf(
                            /* translators: %s: Field label. */
                            __( '%s must be a valid email.', 'form-harbor' ), $label ) );
                    }
                    break;

                case 'textarea':
                    $value = sanitize_textarea_field( $value );
                    break;

                case 'phone':
                    $value = preg_replace( '/[^0-9\+\-\(\)\s]/', '', (string) $value );
                    $value = sanitize_text_field( $value );
                    break;

                case 'checkbox':
                    if ( $checkbox_options ) {
                        $raw_values = isset( $raw_post[ $name ] ) ? wp_unslash( $raw_post[ $name ] ) : array();
                        if ( ! is_array( $raw_values ) ) {
                            $raw_values = array( $raw_values );
                        }

                        $allowed_options = array();
                        foreach ( $field['options'] as $opt ) {
                            $opt = sanitize_text_field( (string) $opt );
                            if ( '' !== $opt ) {
                                $allowed_options[] = $opt;
                            }
                        }

                        $selected_values = array();
                        foreach ( $raw_values as $raw_value ) {
                            $raw_value = is_scalar( $raw_value ) ? sanitize_text_field( (string) $raw_value ) : '';
                            if ( '' === $raw_value ) {
                                continue;
                            }
                            if ( ! in_array( $raw_value, $allowed_options, true ) ) {
                                return new WP_Error( 'rclfh_invalid_option', sprintf(
                                    /* translators: %s: Field label. */
                                    __( '%s has an invalid value.', 'form-harbor' ), $label ) );
                            }
                            $selected_values[] = $raw_value;
                        }

                        if ( $required && empty( $selected_values ) ) {
                            return new WP_Error( 'rclfh_required_field', sprintf(
                                /* translators: %s: Field label. */
                                __( '%s is required.', 'form-harbor' ), $label ) );
                        }

                        $value = implode( ', ', array_values( array_unique( $selected_values ) ) );
                    } else {
                        $value = empty( $value ) ? '0' : '1';
                        if ( $required && '1' !== $value ) {
                            return new WP_Error( 'rclfh_required_consent', sprintf(
                                /* translators: %s: Field label. */
                                __( '%s is required.', 'form-harbor' ), $label ) );
                        }
                    }
                    break;

                case 'consent':
                    $value = empty( $value ) ? '0' : '1';
                    if ( $required && '1' !== $value ) {
                        return new WP_Error( 'rclfh_required_consent', sprintf(
                            /* translators: %s: Field label. */
                            __( '%s is required.', 'form-harbor' ), $label ) );
                    }
                    break;

                case 'dropdown':
                case 'radio':
                    $value   = sanitize_text_field( $value );
                    $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
                    if ( '' !== $value && ! in_array( $value, $options, true ) ) {
                        return new WP_Error( 'rclfh_invalid_option', sprintf(
                            /* translators: %s: Field label. */
                            __( '%s has an invalid value.', 'form-harbor' ), $label ) );
                    }
                    break;

                case 'hidden':
                case 'text':
                default:
                    $value = sanitize_text_field( $value );
                    break;
            }

            if ( $required && in_array( $type, array( 'text', 'email', 'phone', 'textarea', 'dropdown', 'radio' ), true ) && '' === $value ) {
                return new WP_Error( 'rclfh_required_field', sprintf(
                    /* translators: %s: Field label. */
                    __( '%s is required.', 'form-harbor' ), $label ) );
            }

            $min = isset( $field['min_length'] ) ? absint( $field['min_length'] ) : 0;
            $max = isset( $field['max_length'] ) ? absint( $field['max_length'] ) : 0;

            $length = mb_strlen( (string) $value );
            if ( $min > 0 && '' !== $value && $length < $min ) {
                return new WP_Error( 'rclfh_min_length', sprintf(
                    /* translators: 1: Field label. 2: Character limit. */
                    __( '%1$s must be at least %2$d characters.', 'form-harbor' ), $label, $min ) );
            }

            if ( $max > 0 && $length > $max ) {
                return new WP_Error( 'rclfh_max_length', sprintf(
                    /* translators: 1: Field label. 2: Character limit. */
                    __( '%1$s must be %2$d characters or fewer.', 'form-harbor' ), $label, $max ) );
            }

            $regex = isset( $field['regex'] ) ? trim( (string) $field['regex'] ) : '';
            if ( '' !== $regex && '' !== $value ) {
                $pattern = '/' . str_replace( '/', '\/', $regex ) . '/';
                $result  = @preg_match( $pattern, (string) $value );
                if ( false === $result || 0 === $result ) {
                    return new WP_Error( 'rclfh_regex_failed', sprintf(
                        /* translators: %s: Field label. */
                        __( '%s format is invalid.', 'form-harbor' ), $label ) );
                }
            }

            $data[ $name ] = $value;
        }

        return array(
            'data'  => $data,
            'files' => $files_data,
        );
    }

    private function is_field_visible_for_submission( $field, $raw_post ) {
        $conditional_field = isset( $field['conditional_field'] ) ? sanitize_key( (string) $field['conditional_field'] ) : '';
        $conditional_values = isset( $field['conditional_values'] ) && is_array( $field['conditional_values'] ) ? $field['conditional_values'] : array();

        if ( '' === $conditional_field || empty( $conditional_values ) ) {
            return true;
        }

        $configured = array();
        foreach ( $conditional_values as $value ) {
            $value = strtolower( sanitize_text_field( trim( (string) $value ) ) );
            if ( '' !== $value ) {
                $configured[] = $value;
            }
        }

        if ( empty( $configured ) ) {
            return true;
        }

        $current_values = $this->get_raw_post_values( $raw_post, $conditional_field );
        if ( empty( $current_values ) ) {
            return false;
        }

        foreach ( $current_values as $submitted_value ) {
            if ( in_array( strtolower( $submitted_value ), $configured, true ) ) {
                return true;
            }
        }

        return false;
    }

    private function get_raw_post_values( $raw_post, $field_name ) {
        if ( ! is_array( $raw_post ) ) {
            return array();
        }

        $resolved_key = $this->resolve_post_field_key( $raw_post, $field_name );
        if ( '' === $resolved_key || ! isset( $raw_post[ $resolved_key ] ) ) {
            return array();
        }

        $raw_value = wp_unslash( $raw_post[ $resolved_key ] );
        $values    = array();

        if ( is_array( $raw_value ) ) {
            foreach ( $raw_value as $item ) {
                $item = sanitize_text_field( trim( (string) $item ) );
                if ( '' !== $item ) {
                    $values[] = $item;
                }
            }
            return $values;
        }

        $clean_value = sanitize_text_field( trim( (string) $raw_value ) );
        if ( '' === $clean_value ) {
            return array();
        }

        if ( false !== strpos( $clean_value, ',' ) ) {
            $parts = explode( ',', $clean_value );
            foreach ( $parts as $part ) {
                $part = sanitize_text_field( trim( (string) $part ) );
                if ( '' !== $part ) {
                    $values[] = $part;
                }
            }
            return $values;
        }

        return array( $clean_value );
    }

    private function resolve_post_field_key( $raw_post, $wanted_field_name ) {
        $wanted_variants = $this->build_equivalent_field_keys( $wanted_field_name );
        foreach ( $wanted_variants as $variant ) {
            if ( isset( $raw_post[ $variant ] ) ) {
                return $variant;
            }
        }

        foreach ( $raw_post as $existing_key => $value ) {
            $existing_variants = $this->build_equivalent_field_keys( $existing_key );
            foreach ( $existing_variants as $existing_variant ) {
                if ( in_array( $existing_variant, $wanted_variants, true ) && isset( $raw_post[ $existing_key ] ) ) {
                    return (string) $existing_key;
                }
            }
        }

        return '';
    }

    private function build_equivalent_field_keys( $raw_key ) {
        $key = sanitize_key( (string) $raw_key );
        if ( '' === $key ) {
            return array();
        }

        $variants = array( $key );
        if ( 's' === substr( $key, -1 ) ) {
            $variants[] = substr( $key, 0, -1 );
        } else {
            $variants[] = $key . 's';
        }

        return array_values( array_unique( array_filter( $variants ) ) );
    }

    private function handle_file_field( $field, $raw_files, $required ) {
        $name = isset( $field['name'] ) ? $field['name'] : '';
        if ( '' === $name ) {
            return array();
        }

        if ( empty( $raw_files[ $name ] ) || ! isset( $raw_files[ $name ]['error'] ) || UPLOAD_ERR_NO_FILE === (int) $raw_files[ $name ]['error'] ) {
            if ( $required ) {
                return new WP_Error( 'rclfh_required_file', __( 'A required file is missing.', 'form-harbor' ) );
            }
            return array();
        }

        if ( UPLOAD_ERR_OK !== (int) $raw_files[ $name ]['error'] ) {
            return new WP_Error( 'rclfh_upload_error', __( 'File upload failed.', 'form-harbor' ) );
        }

        $settings = rclfh_get_settings();
        $max_mb = min( 5, max( 1, absint( $settings['max_upload_size_mb'] ) ) );
        if ( ! empty( $field['max_size_mb'] ) ) {
            $max_mb = min( $max_mb, absint( $field['max_size_mb'] ) );
        }

        $file = $raw_files[ $name ];
        $path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
        if ( ! is_uploaded_file( $path ) ) {
            return new WP_Error( 'rclfh_invalid_upload', __( 'File upload could not be verified.', 'form-harbor' ) );
        }

        $size = filesize( $path );
        if ( ! $size || $size > $max_mb * MB_IN_BYTES ) {
            return new WP_Error( 'rclfh_file_size', __( 'The attachment is empty or exceeds the permitted size.', 'form-harbor' ) );
        }

        $mimes = rclfh_allowed_upload_mimes();
        if ( ! empty( $field['allowed_mime'] ) ) {
            $extensions = array_map( 'trim', explode( ',', strtolower( $field['allowed_mime'] ) ) );
            $mimes = array_intersect_key( $mimes, array_flip( $extensions ) );
        }

        $filename = is_string( $file['name'] ?? null ) ? sanitize_file_name( $file['name'] ) : '';
        $type = wp_check_filetype_and_ext( $path, $filename, $mimes );
        if ( ! $mimes || empty( $type['ext'] ) || empty( $type['type'] ) ) {
            return new WP_Error( 'rclfh_invalid_file_type', __( 'File type is not allowed.', 'form-harbor' ) );
        }

        // PHP owns this verified temporary file. It never moves into public uploads.
        $contents = file_get_contents( $path );
        if ( false === $contents || strlen( $contents ) !== $size ) {
            return new WP_Error( 'rclfh_read_upload', __( 'Could not read the uploaded attachment.', 'form-harbor' ) );
        }

        return array(
            'name'    => $type['proper_filename'] ?: $filename,
            'type'    => $type['type'],
            'size'    => $size,
            'content' => base64_encode( $contents ),
        );
    }

    private function store_submission( $form_id, $submitted_data, $files_data, $ip_hash ) {
        global $wpdb;

        $settings   = rclfh_get_settings();
        $user_agent = null;

        if ( ! empty( $settings['store_user_agent'] ) && isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
            $user_agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
        }

        $table = rclfh_table_submissions();

        $result = $wpdb->query( $wpdb->prepare(
            "INSERT INTO %i
            (form_id, submitted_data_json, files_json, ip_hash, user_agent, status, created_at)
            VALUES (%d, %s, %s, %s, %s, %s, %s)",
            $table,
            absint( $form_id ),
            wp_json_encode( $submitted_data ),
            ! empty( $files_data ) ? wp_json_encode( $files_data ) : null,
            $ip_hash,
            $user_agent,
            'new',
            rclfh_now_mysql()
        ) );

        if ( false === $result ) {
            return new WP_Error( 'rclfh_db_error', __( 'Could not save submission.', 'form-harbor' ) );
        }

        return absint( $wpdb->insert_id );
    }

    private function send_notification_email( $form, $submitted_data, $files_data, $settings ) {
        $global = rclfh_get_settings();

        $recipients_raw = ! empty( $settings['notification_recipients'] ) ? $settings['notification_recipients'] : $global['default_notification_email'];
        $recipients     = array_filter( array_map( 'trim', explode( ',', $recipients_raw ) ) );
        $recipients     = array_filter( $recipients, 'is_email' );

        if ( empty( $recipients ) ) {
            return;
        }

        $subject = ! empty( $settings['email_subject'] ) ? $settings['email_subject'] : 'New submission for {{form_name}}';
        $subject = sanitize_text_field( str_replace( '{{form_name}}', $form['name'], $subject ) );

        $body = "New Form Harbor submission\n\n";
        $body .= 'Form: ' . $form['name'] . "\n";
        $body .= 'Time: ' . rclfh_now_mysql() . "\n\n";

        foreach ( $submitted_data as $key => $value ) {
            $body .= $key . ': ' . $value . "\n";
        }

        if ( ! empty( $files_data ) ) {
            $body .= "\n" . __( 'Attachments are available in the admin submissions inbox.', 'form-harbor' ) . "\n";
            foreach ( $files_data as $key => $file ) {
                $body .= $key . ': ' . $file['name'] . "\n";
            }
        }

        wp_mail( $recipients, $subject, $body );
    }
}
