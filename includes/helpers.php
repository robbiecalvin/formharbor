<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function rclfh_table_forms() {
    global $wpdb;
    return $wpdb->prefix . 'quick_forms';
}

function rclfh_table_submissions() {
    global $wpdb;
    return $wpdb->prefix . 'quick_form_submissions';
}

function rclfh_now_mysql() {
    return current_time( 'mysql' );
}

function rclfh_default_settings() {
    return array(
        'default_notification_email' => get_option( 'admin_email' ),
        'rate_limit_window'          => 60,
        'rate_limit_max_submits'     => 3,
        'allowed_upload_mimes'       => 'jpg,jpeg,png,pdf,doc,docx',
        'max_upload_size_mb'         => 5,
        'store_user_agent'           => 0,
        'retention_days'             => 365,
        'custom_form_css'            => '',
    );
}

function rclfh_get_settings() {
    $saved = get_option( 'qfrm_settings', array() );
    if ( ! is_array( $saved ) ) {
        $saved = array();
    }

    return wp_parse_args( array_intersect_key( $saved, rclfh_default_settings() ), rclfh_default_settings() );
}

function rclfh_sanitize_settings( $settings ) {
    $defaults = rclfh_default_settings();

    return array(
        'default_notification_email' => sanitize_email( isset( $settings['default_notification_email'] ) ? $settings['default_notification_email'] : $defaults['default_notification_email'] ),
        'rate_limit_window'          => max( 5, absint( isset( $settings['rate_limit_window'] ) ? $settings['rate_limit_window'] : $defaults['rate_limit_window'] ) ),
        'rate_limit_max_submits'     => max( 1, absint( isset( $settings['rate_limit_max_submits'] ) ? $settings['rate_limit_max_submits'] : $defaults['rate_limit_max_submits'] ) ),
        'allowed_upload_mimes'       => sanitize_text_field( isset( $settings['allowed_upload_mimes'] ) ? $settings['allowed_upload_mimes'] : $defaults['allowed_upload_mimes'] ),
        'max_upload_size_mb'         => min( 5, max( 1, absint( $settings['max_upload_size_mb'] ?? $defaults['max_upload_size_mb'] ) ) ),
        'store_user_agent'           => empty( $settings['store_user_agent'] ) ? 0 : 1,
        'retention_days'             => max( 1, absint( isset( $settings['retention_days'] ) ? $settings['retention_days'] : $defaults['retention_days'] ) ),
        'custom_form_css'            => isset( $settings['custom_form_css'] ) ? wp_kses_post( (string) $settings['custom_form_css'] ) : '',
    );
}

function rclfh_update_settings( $settings ) {
    $clean = rclfh_sanitize_settings( is_array( $settings ) ? $settings : array() );
    update_option( 'qfrm_settings', $clean );
}

function rclfh_decode_json_array( $json ) {
    if ( empty( $json ) || ! is_string( $json ) ) {
        return array();
    }

    $decoded = json_decode( $json, true );
    return is_array( $decoded ) ? $decoded : array();
}

function rclfh_hash_ip() {
    $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
    return hash( 'sha256', $ip . wp_salt( 'nonce' ) );
}

function rclfh_new_submissions_count() {
    return absint( get_option( 'qfrm_new_submissions_count', 0 ) );
}

function rclfh_increment_new_submission_count() {
    $count = rclfh_new_submissions_count();
    update_option( 'qfrm_new_submissions_count', $count + 1 );
}

function rclfh_reset_new_submission_count() {
    update_option( 'qfrm_new_submissions_count', 0 );
}

function rclfh_allowed_upload_mimes() {
    $settings = rclfh_get_settings();
    $raw      = isset( $settings['allowed_upload_mimes'] ) ? $settings['allowed_upload_mimes'] : '';

    $exts = array_filter( array_map( 'trim', explode( ',', strtolower( $raw ) ) ) );

    $all_mimes = get_allowed_mime_types();
    $safe_extensions = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx' );
    $exts = array_intersect( $exts, $safe_extensions );
    $allowed   = array();

    foreach ( $all_mimes as $ext_key => $mime ) {
        $possible = explode( '|', $ext_key );
        foreach ( $possible as $ext ) {
            if ( in_array( strtolower( $ext ), $exts, true ) ) {
                if ( strpos( strtolower( $mime ), 'php' ) !== false ) {
                    continue;
                }
                $allowed[ $ext ] = $mime;
            }
        }
    }

    return $allowed;
}

