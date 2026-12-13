<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Shortcode {

    public function hooks() {
        add_shortcode( 'form_harbor', array( $this, 'render_shortcode' ) );
        add_shortcode( 'field_inbox', array( $this, 'render_shortcode' ) );
        add_shortcode( 'quick_form', array( $this, 'render_shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
    }

    public function register_assets() {
        wp_register_style( 'form-harbor-frontend', RCLFH_URL . 'assets/css/frontend.css', array(), RCLFH_VERSION );
        wp_register_script( 'form-harbor-frontend', RCLFH_URL . 'assets/js/frontend.js', array( 'jquery' ), RCLFH_VERSION, true );

        wp_add_inline_script(
            'form-harbor-frontend',
            'window.rclfhFrontend = ' . wp_json_encode(
                array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ),
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            ) . ';',
            'before'
        );
    }

    public function render_shortcode( $atts ) {
        $atts = shortcode_atts(
            array(
                'id'         => 0,
                'quote_type' => '',
            ),
            $atts,
            'quick_form'
        );

        $builder = new RCLFH_Builder();
        $form    = null;

        $form_id = absint( $atts['id'] );
        if ( $form_id ) {
            $form = $builder->get_form( $form_id );
        } elseif ( ! empty( $atts['quote_type'] ) ) {
            $form = $builder->get_active_form_by_quote_type( $atts['quote_type'] );
        }

        if ( ! $form || 'active' !== $form['status'] ) {
            return '';
        }

        $fields   = rclfh_decode_json_array( $form['fields_json'] );
        $settings = rclfh_decode_json_array( $form['settings_json'] );

        wp_enqueue_style( 'form-harbor-frontend' );
        wp_enqueue_script( 'form-harbor-frontend' );
        $global_settings = rclfh_get_settings();
        $custom_css = isset( $global_settings['custom_form_css'] ) ? (string) $global_settings['custom_form_css'] : '';
        // Translate stored selectors from Quick Forms and the earlier Field Inbox package.
        $custom_css = str_replace( array( '.qf-', '#qf-', '[data-qf-', '#qfrm_', '#rclfib_' ), array( '.rclfh-', '#rclfh-', '[data-rclfh-', '#rclfh_', '#rclfh_' ), $custom_css );
        if ( '' !== trim( $custom_css ) && ! wp_style_is( 'form-harbor-frontend', 'done' ) && ! wp_styles()->get_data( 'form-harbor-frontend', 'after' ) ) {
            wp_add_inline_style( 'form-harbor-frontend', $custom_css );
        }

        ob_start();
        ?>
        <form class="rclfh-form" method="post" enctype="multipart/form-data" data-form-id="<?php echo absint( $form['id'] ); ?>">
            <div class="rclfh-form-message" aria-live="polite"></div>
            <?php foreach ( $fields as $field ) : ?>
                <?php $this->render_field( $field ); ?>
            <?php endforeach; ?>

            <div class="rclfh-honeypot-wrap" aria-hidden="true">
                <label for="rclfh_hp_<?php echo absint( $form['id'] ); ?>">Website</label>
                <input type="text" id="rclfh_hp_<?php echo absint( $form['id'] ); ?>" name="rclfh_hp" value="" tabindex="-1" autocomplete="off" />
            </div>

            <input type="hidden" name="action" value="rclfh_submit" />
            <input type="hidden" name="rclfh_nonce" value="<?php echo esc_attr( wp_create_nonce( 'rclfh_submit' ) ); ?>" />
            <input type="hidden" name="form_id" value="<?php echo absint( $form['id'] ); ?>" />

            <button type="submit" class="rclfh-submit-button"><?php esc_html_e( 'Submit', 'form-harbor' ); ?></button>
        </form>
        <?php
        return ob_get_clean();
    }

    private function render_field( $field ) {
        $type        = isset( $field['type'] ) ? $field['type'] : 'text';
        $name        = isset( $field['name'] ) ? $field['name'] : '';
        $label       = isset( $field['label'] ) ? $field['label'] : $name;
        $required    = ! empty( $field['required'] );
        $placeholder = isset( $field['placeholder'] ) ? $field['placeholder'] : '';
        $default     = isset( $field['default'] ) ? $field['default'] : '';
        $conditional_field  = isset( $field['conditional_field'] ) ? sanitize_key( (string) $field['conditional_field'] ) : '';
        $conditional_values = isset( $field['conditional_values'] ) && is_array( $field['conditional_values'] ) ? $field['conditional_values'] : array();

        if ( '' === $name ) {
            return;
        }

        $required_attr = $required ? 'required aria-required="true"' : '';

        if ( 'hidden' === $type ) {
            printf(
                '<input type="hidden" name="%s" value="%s" />',
                esc_attr( $name ),
                esc_attr( $default )
            );
            return;
        }

        $wrapper_attributes = ' class="rclfh-field rclfh-field-' . esc_attr( $type ) . '"';
        if ( '' !== $conditional_field && ! empty( $conditional_values ) ) {
            $encoded_values = wp_json_encode( array_values( array_map( 'sanitize_text_field', $conditional_values ) ) );
            $wrapper_attributes .= ' data-condition-field="' . esc_attr( $conditional_field ) . '"';
            $wrapper_attributes .= ' data-condition-values="' . esc_attr( $encoded_values ) . '"';
        }

        echo '<div' . $wrapper_attributes . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        if ( 'checkbox' !== $type && 'radio' !== $type ) {
            echo '<label for="rclfh_' . esc_attr( $name ) . '">' . esc_html( $label );
            if ( $required ) {
                echo ' <span class="rclfh-required">*</span>';
            }
            echo '</label>';
        }

        switch ( $type ) {
            case 'textarea':
                printf(
                    '<textarea id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" placeholder="%2$s" %3$s>%4$s</textarea>',
                    esc_attr( $name ),
                    esc_attr( $placeholder ),
                    $required_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    esc_textarea( $default )
                );
                break;

            case 'dropdown':
                $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
                printf(
                    '<select id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" %2$s>',
                    esc_attr( $name ),
                    $required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                );
                echo '<option value="">' . esc_html__( 'Select', 'form-harbor' ) . '</option>';
                foreach ( $options as $opt ) {
                    printf( '<option value="%1$s">%2$s</option>', esc_attr( $opt ), esc_html( $opt ) );
                }
                echo '</select>';
                break;

            case 'radio':
                $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
                foreach ( $options as $idx => $opt ) {
                    $id = 'rclfh_' . $name . '_' . $idx;
                    printf(
                        '<label for="%1$s"><input type="radio" id="%1$s" name="%2$s" value="%3$s" %4$s /> %5$s</label>',
                        esc_attr( $id ),
                        esc_attr( $name ),
                        esc_attr( $opt ),
                        $required_attr . ' data-rclfh-field-name="' . esc_attr( $name ) . '"', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        esc_html( $opt )
                    );
                }
                break;

            case 'checkbox':
                $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
                if ( ! empty( $options ) ) {
                    echo '<fieldset class="rclfh-checkbox-group">';
                    echo '<legend>' . esc_html( $label );
                    if ( $required ) {
                        echo ' <span class="rclfh-required">*</span>';
                    }
                    echo '</legend>';

                    foreach ( $options as $idx => $opt ) {
                        $id = 'rclfh_' . $name . '_' . $idx;
                        $required_checkbox_attr = $required && 0 === (int) $idx ? 'required aria-required="true"' : '';
                        printf(
                            '<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s[]" data-rclfh-field-name="%2$s" value="%3$s" %4$s /> %5$s</label>',
                            esc_attr( $id ),
                            esc_attr( $name ),
                            esc_attr( $opt ),
                            $required_checkbox_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            esc_html( $opt )
                        );
                    }
                    echo '</fieldset>';
                    break;
                }

                printf(
                    '<label for="rclfh_%1$s"><input type="checkbox" id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" value="1" %2$s /> %3$s%4$s</label>',
                    esc_attr( $name ),
                    $required_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    esc_html( $label ),
                    $required ? ' <span class="rclfh-required">*</span>' : ''
                );
                break;

            case 'consent':
                printf(
                    '<label for="rclfh_%1$s"><input type="checkbox" id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" value="1" %2$s /> %3$s%4$s</label>',
                    esc_attr( $name ),
                    $required_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    esc_html( $label ),
                    $required ? ' <span class="rclfh-required">*</span>' : ''
                );
                break;

            case 'file':
                printf(
                    '<input type="file" id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" %2$s />',
                    esc_attr( $name ),
                    $required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                );
                break;

            case 'email':
                printf(
                    '<input type="email" id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" placeholder="%2$s" value="%3$s" %4$s />',
                    esc_attr( $name ),
                    esc_attr( $placeholder ),
                    esc_attr( $default ),
                    $required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                );
                break;

            case 'phone':
                printf(
                    '<input type="tel" id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" placeholder="%2$s" value="%3$s" %4$s />',
                    esc_attr( $name ),
                    esc_attr( $placeholder ),
                    esc_attr( $default ),
                    $required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                );
                break;

            default:
                printf(
                    '<input type="text" id="rclfh_%1$s" name="%1$s" data-rclfh-field-name="%1$s" placeholder="%2$s" value="%3$s" %4$s />',
                    esc_attr( $name ),
                    esc_attr( $placeholder ),
                    esc_attr( $default ),
                    $required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                );
                break;
        }

        echo '</div>';
    }
}
