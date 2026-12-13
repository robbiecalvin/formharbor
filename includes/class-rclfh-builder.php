<?php
// The plugin stores form definitions and inbox data in its own database tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Builder {

    public function get_forms() {
        global $wpdb;
        $table = rclfh_table_forms();

        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY id DESC", $table ), ARRAY_A );
    }

    public function get_form( $form_id ) {
        global $wpdb;
        $table = rclfh_table_forms();

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table, absint( $form_id ) ), ARRAY_A );
    }

    public function get_form_by_slug( $slug ) {
        global $wpdb;
        $table = rclfh_table_forms();

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE slug = %s LIMIT 1", $table, sanitize_title( $slug ) ), ARRAY_A );
    }

    public function get_active_form_by_quote_type( $quote_type ) {
        $quote_type = sanitize_title( $quote_type );
        if ( '' === $quote_type ) {
            return null;
        }

        $forms = $this->get_forms();
        foreach ( $forms as $form ) {
            if ( 'active' !== $form['status'] ) {
                continue;
            }

            $settings = rclfh_decode_json_array( $form['settings_json'] );
            $current  = isset( $settings['quote_type'] ) ? sanitize_title( $settings['quote_type'] ) : '';

            if ( $quote_type === $current ) {
                return $form;
            }
        }

        return null;
    }

    public function save_form( $form_id, $raw ) {
        global $wpdb;

        $table = rclfh_table_forms();

        $name = isset( $raw['name'] ) ? sanitize_text_field( $raw['name'] ) : '';
        if ( '' === $name ) {
            return new WP_Error( 'rclfh_invalid_name', __( 'Form name is required.', 'form-harbor' ) );
        }

        $slug = isset( $raw['slug'] ) ? sanitize_title( $raw['slug'] ) : '';
        if ( '' === $slug ) {
            $slug = sanitize_title( $name );
        }

        $fields   = $this->sanitize_fields( isset( $raw['fields'] ) ? $raw['fields'] : array() );
        $settings = $this->sanitize_form_settings( isset( $raw['settings'] ) ? $raw['settings'] : array() );

        if ( empty( $fields ) ) {
            return new WP_Error( 'rclfh_invalid_fields', __( 'At least one field is required.', 'form-harbor' ) );
        }

        if ( $form_id ) {
            $existing = $this->get_form( $form_id );
            if ( ! $existing ) {
                return new WP_Error( 'rclfh_not_found', __( 'Form not found.', 'form-harbor' ) );
            }

            $maybe_conflict = $this->get_form_by_slug( $slug );
            if ( $maybe_conflict && absint( $maybe_conflict['id'] ) !== absint( $form_id ) ) {
                $slug .= '-' . absint( $form_id );
            }

            $wpdb->query( $wpdb->prepare(
                "UPDATE %i
                SET name = %s,
                    slug = %s,
                    fields_json = %s,
                    settings_json = %s,
                    updated_at = %s
                WHERE id = %d",
                $table,
            $name,
                $slug,
                wp_json_encode( $fields ),
                wp_json_encode( $settings ),
                rclfh_now_mysql(),
                absint( $form_id )
            ) );
            return absint( $form_id );
        }

        $maybe_conflict = $this->get_form_by_slug( $slug );
        if ( $maybe_conflict ) {
            $slug .= '-' . time();
        }

        $wpdb->query( $wpdb->prepare(
            "INSERT INTO %i
            (name, slug, fields_json, settings_json, status, created_at, updated_at)
            VALUES (%s, %s, %s, %s, %s, %s, %s)",
            $table,
            $name,
            $slug,
            wp_json_encode( $fields ),
            wp_json_encode( $settings ),
            'active',
            rclfh_now_mysql(),
            rclfh_now_mysql()
        ) );
        return absint( $wpdb->insert_id );
    }

    public function delete_form( $form_id ) {
        global $wpdb;

        $forms_table       = rclfh_table_forms();
        $submissions_table = rclfh_table_submissions();

        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE form_id = %d", $submissions_table, absint( $form_id ) ) );

        return (bool) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id = %d", $forms_table, absint( $form_id ) ) );
    }

    public function duplicate_form( $form_id ) {
        $form = $this->get_form( $form_id );
        if ( ! $form ) {
            return new WP_Error( 'rclfh_not_found', __( 'Form not found.', 'form-harbor' ) );
        }

        $settings = rclfh_decode_json_array( $form['settings_json'] );
        if ( ! empty( $settings['quote_type'] ) ) {
            $settings['quote_type'] = sanitize_title( $settings['quote_type'] ) . '-copy-' . time();
        }

        $payload = array(
            'name'     => $form['name'] . ' (Copy)',
            'slug'     => $form['slug'] . '-copy-' . time(),
            'fields'   => rclfh_decode_json_array( $form['fields_json'] ),
            'settings' => $settings,
        );

        return $this->save_form( 0, $payload );
    }

    public function set_status( $form_id, $status ) {
        global $wpdb;

        $table  = rclfh_table_forms();
        $status = ( 'inactive' === $status ) ? 'inactive' : 'active';

        return (bool) $wpdb->query( $wpdb->prepare(
            "UPDATE %i SET status = %s, updated_at = %s WHERE id = %d",
            $table,
            $status,
            rclfh_now_mysql(),
            absint( $form_id )
        ) );
    }

    public function sanitize_fields( $fields ) {
        if ( ! is_array( $fields ) ) {
            return array();
        }

        $allowed_types = array( 'text', 'email', 'phone', 'textarea', 'dropdown', 'checkbox', 'radio', 'consent', 'hidden', 'file' );
        $output        = array();
        $used_names    = array( 'action', 'form_id', 'rclfh_nonce', 'rclfh_hp', '_wp_http_referer' );

        foreach ( $fields as $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }

            $type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : '';
            if ( ! in_array( $type, $allowed_types, true ) ) {
                continue;
            }

            $name = isset( $field['name'] ) ? sanitize_key( $field['name'] ) : '';
            if ( '' === $name || in_array( $name, $used_names, true ) ) {
                continue;
            }
            $used_names[] = $name;

            $clean = array(
                'type'         => $type,
                'label'        => isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : ucfirst( $name ),
                'name'         => $name,
                'required'     => empty( $field['required'] ) ? 0 : 1,
                'placeholder'  => isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '',
                'default'      => isset( $field['default'] ) ? sanitize_text_field( $field['default'] ) : '',
                'options'      => array(),
                'conditional_field' => '',
                'conditional_values' => array(),
                'min_length'   => isset( $field['min_length'] ) ? absint( $field['min_length'] ) : 0,
                'max_length'   => isset( $field['max_length'] ) ? absint( $field['max_length'] ) : 0,
                'regex'        => isset( $field['regex'] ) ? sanitize_text_field( $field['regex'] ) : '',
                'allowed_mime' => isset( $field['allowed_mime'] ) ? sanitize_text_field( $field['allowed_mime'] ) : '',
                'max_size_mb'  => isset( $field['max_size_mb'] ) ? absint( $field['max_size_mb'] ) : 0,
            );

            if ( in_array( $type, array( 'dropdown', 'radio', 'checkbox' ), true ) ) {
                $opts = array();
                if ( isset( $field['options'] ) ) {
                    if ( is_array( $field['options'] ) ) {
                        $opts = $field['options'];
                    } else {
                        $opts = explode( "\n", (string) $field['options'] );
                    }
                }

                $clean_opts = array();
                foreach ( $opts as $opt ) {
                    $opt = sanitize_text_field( $opt );
                    if ( '' !== $opt ) {
                        $clean_opts[] = $opt;
                    }
                }
                $clean['options'] = array_values( $clean_opts );
            }

            if ( 'consent' === $type ) {
                $clean['required'] = 1;
            }

            $conditional_field = isset( $field['conditional_field'] ) ? sanitize_key( $field['conditional_field'] ) : '';
            if ( $conditional_field === $name ) {
                $conditional_field = '';
            }

            $conditional_values = array();
            if ( isset( $field['conditional_values'] ) ) {
                if ( is_array( $field['conditional_values'] ) ) {
                    $raw_values = $field['conditional_values'];
                } else {
                    $raw_values = explode( ',', (string) $field['conditional_values'] );
                }

                foreach ( $raw_values as $raw_value ) {
                    $value = sanitize_text_field( trim( (string) $raw_value ) );
                    if ( '' !== $value ) {
                        $conditional_values[] = $value;
                    }
                }
            }

            if ( '' !== $conditional_field && ! empty( $conditional_values ) ) {
                $clean['conditional_field']  = $conditional_field;
                $clean['conditional_values'] = array_values( array_unique( $conditional_values ) );
            }

            $output[] = $clean;
        }

        return $output;
    }

    public function sanitize_form_settings( $settings ) {
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $global = rclfh_get_settings();
        return array(
            'quote_type'              => isset( $settings['quote_type'] ) ? sanitize_title( $settings['quote_type'] ) : '',
            'success_message'         => isset( $settings['success_message'] ) ? sanitize_textarea_field( $settings['success_message'] ) : 'Thank you! Your submission has been received.',
            'admin_notification'      => ! empty( $settings['admin_notification'] ) ? 1 : 0,
            'notification_recipients' => isset( $settings['notification_recipients'] ) ? sanitize_text_field( $settings['notification_recipients'] ) : $global['default_notification_email'],
            'email_subject'           => isset( $settings['email_subject'] ) ? sanitize_text_field( $settings['email_subject'] ) : 'New submission for {{form_name}}',
            'redirect_url'            => isset( $settings['redirect_url'] ) ? esc_url_raw( $settings['redirect_url'] ) : '',
            'save_to_db'              => isset( $settings['save_to_db'] ) ? ( empty( $settings['save_to_db'] ) ? 0 : 1 ) : 1,
            'spam_protection'         => isset( $settings['spam_protection'] ) ? ( empty( $settings['spam_protection'] ) ? 0 : 1 ) : 1,
        );
    }
}
