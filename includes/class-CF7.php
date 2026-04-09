<?php
defined( 'ABSPATH' ) || exit;

class VFF_CF7 {

    public static function enqueue_assets() {
        // Only load if CF7 is active
        if ( ! function_exists( 'wpcf7' ) ) return;

        $opts = VFF_Settings::get();

        wp_enqueue_style(
            'vff-style',
            VFF_URL . 'assets/voice-form.css',
            [],
            VFF_VERSION
        );

        wp_enqueue_script(
            'vff-script',
            VFF_URL . 'assets/voice-form.js',
            [],
            VFF_VERSION,
            true
        );

        wp_localize_script( 'vff-script', 'VFF', [
            'ajax_url'        => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'vff_nonce' ),
            'language'        => $opts['language'],
            'primary_color'   => $opts['primary_color'],
            'button_label'    => $opts['button_label'],
            'show_transcript' => $opts['show_transcript'],
            'has_api_key'     => ! empty( $opts['claude_api_key'] ),
            'i18n'            => [
                'listening'     => 'Listening... speak now',
                'processing'    => 'Processing your speech...',
                'filling'       => 'Filling form fields...',
                'done'          => 'Form filled! Please review.',
                'error_speech'  => 'Could not hear you. Please try again.',
                'error_parse'   => 'Could not understand. Please try again.',
                'error_browser' => 'Your browser does not support voice input. Please use Chrome.',
                'no_api_key'    => 'Claude API key not configured. Please set it in Settings → Voice Form Filler.',
            ],
        ] );
    }

    /**
     * Hook into CF7's rendered form HTML and inject the voice button.
     * wpcf7_form_elements fires after all shortcodes are processed,
     * giving us the full rendered HTML to parse.
     */
    public static function inject_voice_button( $html ) {
        $opts = VFF_Settings::get();

        // Extract all CF7 field names from the rendered HTML
        // CF7 uses name="field-name" on inputs/textareas/selects
        $fields = self::extract_fields( $html );

        if ( empty( $fields ) ) return $html;

        // Build the voice UI block
        $button_html = self::render_voice_ui( $fields, $opts );

        if ( $opts['button_position'] === 'after' ) {
            // Inject before the closing </form> or at the end
            return $html . $button_html;
        } else {
            // Inject at the very beginning of the form content
            return $button_html . $html;
        }
    }

    /**
     * Parse the form HTML and extract field names + types + labels.
     * Returns array of [ name, type, label, required ]
     */
    public static function extract_fields( $html ) {
        $fields = [];
        $dom    = new DOMDocument();

        // Suppress malformed HTML warnings
        libxml_use_internal_errors( true );
        $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();

        $xpath = new DOMXPath( $dom );

        // Find all input, textarea, select elements with a name attribute
        $nodes = $xpath->query( '//input[@name] | //textarea[@name] | //select[@name]' );

        foreach ( $nodes as $node ) {
            $name  = $node->getAttribute( 'name' );
            $type  = $node->nodeName === 'input' ? ( $node->getAttribute('type') ?: 'text' ) : $node->nodeName;
            $class = $node->getAttribute( 'class' );

            // Skip submit buttons, hidden fields, CF7 internal fields
            if ( in_array( $type, [ 'submit', 'button', 'hidden', 'file' ] ) ) continue;
            if ( strpos( $name, '_wpcf7' ) === 0 ) continue;

            // Try to find an associated label
            $label    = self::find_label( $dom, $xpath, $node, $name );
            $required = strpos( $class, 'wpcf7-validates-as-required' ) !== false
                     || $node->getAttribute( 'aria-required' ) === 'true';

            $fields[] = [
                'name'     => $name,
                'type'     => $type,
                'label'    => $label ?: self::humanize( $name ),
                'required' => $required,
            ];
        }

        return $fields;
    }

    private static function find_label( $dom, $xpath, $node, $name ) {
        // Try by for="name" attribute
        $id = $node->getAttribute( 'id' );
        if ( $id ) {
            $labels = $xpath->query( "//label[@for='{$id}']" );
            if ( $labels->length > 0 ) {
                return trim( $labels->item(0)->textContent );
            }
        }

        // Try wrapping label
        $parent = $node->parentNode;
        while ( $parent ) {
            if ( $parent->nodeName === 'label' ) {
                return trim( $parent->textContent );
            }
            $parent = $parent->parentNode ?? null;
        }

        // Try preceding label sibling
        $labels = $xpath->query( "//label[contains(@class,'wpcf7')]" );
        if ( $labels->length > 0 ) {
            foreach ( $labels as $label ) {
                if ( strpos( $label->textContent, self::humanize( $name ) ) !== false ) {
                    return trim( $label->textContent );
                }
            }
        }

        return '';
    }

    /**
     * Convert CF7 field names to human-readable labels.
     * e.g. "your-name" → "Your Name", "phone_number" → "Phone Number"
     */
    private static function humanize( $name ) {
        return ucwords( str_replace( [ '-', '_', 'your-', 'your_' ], [ ' ', ' ', '', '' ], $name ) );
    }

    /**
     * Render the full voice UI HTML block.
     * The field list is embedded as a data attribute (JSON) so JS can send it to the parser.
     */
    private static function render_voice_ui( $fields, $opts ) {
        $fields_json = esc_attr( json_encode( $fields ) );
        $label       = esc_html( $opts['button_label'] );
        $color       = esc_attr( $opts['primary_color'] );

        ob_start();
        include VFF_PATH . 'templates/voice-ui.php';
        return ob_get_clean();
    }
}
